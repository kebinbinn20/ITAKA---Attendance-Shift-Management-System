<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\AttendanceCalculator;
use App\Support\AttendanceWindow;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AttendanceFlowTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    /** State machine menolak aksi yang tidak sesuai urutan dan menerima urutan yang benar. */
    public function test_absensi_mengikuti_urutan_state_machine(): void
    {
        [$pegawai, $jadwal, $lat, $lon] = $this->buatJadwalUntukHariIni();
        $this->setAttendanceTime($jadwal, '12:00:00');
        $this->actingAs($pegawai);

        $this->post(route('employee.attendance.action', 'clock-out'), $this->dataAbsensi($lat, $lon))->assertStatus(422);
        $this->post(route('employee.attendance.action', 'clock-in'), $this->dataAbsensi($lat, $lon))->assertRedirect();
        $this->post(route('employee.attendance.action', 'clock-in'), $this->dataAbsensi($lat, $lon))
            ->assertRedirect()
            ->assertSessionHasErrors('attendance');
        $this->post(route('employee.attendance.action', 'break-out'), $this->dataAbsensi($lat, $lon))->assertStatus(422);
        $this->post(route('employee.attendance.action', 'break-in'), $this->dataAbsensi($lat, $lon))->assertRedirect();
        $this->post(route('employee.attendance.action', 'clock-out'), $this->dataAbsensi($lat, $lon))->assertStatus(422);
        $this->post(route('employee.attendance.action', 'break-in'), $this->dataAbsensi($lat, $lon))->assertStatus(422);
        $this->setAttendanceTime($jadwal, '13:00:00');
        $this->post(route('employee.attendance.action', 'break-out'), $this->dataAbsensi($lat, $lon))->assertRedirect();
        $this->setAttendanceTime($jadwal, '17:00:00');
        $this->post(route('employee.attendance.action', 'clock-out'), $this->dataAbsensi($lat, $lon))->assertRedirect();

        $this->get(route('employee.home'))
            ->assertOk()
            ->assertSee('Absensi shift ini sudah selesai')
            ->assertSee('data-attendance-action="clock-in" disabled', false)
            ->assertSee('data-attendance-action="break-in" disabled', false)
            ->assertSee('data-attendance-action="break-out" disabled', false)
            ->assertSee('data-attendance-action="clock-out" disabled', false);

        $jamPulang = DB::table('attendances')->where('schedule_id', $jadwal)->value('clock_out_at');
        $this->assertNotNull($jamPulang);
        $this->assertDatabaseHas('attendances', [
            'schedule_id' => $jadwal,
            'clock_out_at' => $jamPulang,
            'clock_in_latitude' => $lat,
            'clock_in_longitude' => $lon,
            'break_in_latitude' => $lat,
            'break_in_longitude' => $lon,
            'break_out_latitude' => $lat,
            'break_out_longitude' => $lon,
            'clock_out_latitude' => $lat,
            'clock_out_longitude' => $lon,
        ]);
        $attendance = DB::table('attendances')->where('schedule_id', $jadwal)->first();
        foreach (['clock_in_photo_path', 'break_in_photo_path', 'break_out_photo_path', 'clock_out_photo_path'] as $photoColumn) {
            $this->assertNotEmpty($attendance->{$photoColumn});
            Storage::disk('local')->assertExists($attendance->{$photoColumn});
        }

        $shiftLain = DB::table('shifts')->insertGetId([
            'name' => 'Shift Lain', 'start_time' => '14:00', 'end_time' => '23:00',
            'break_minutes' => 60, 'late_grace_minutes' => 0, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $shiftJadwal = DB::table('schedules')->where('id', $jadwal)->value('shift_id');
        $hr = User::create([
            'name' => 'HR ITAKA', 'email' => 'hr-locked@itaka.co.id', 'password' => bcrypt('password'), 'role' => 'hr',
            'employee_code' => 'HR-LOCKED', 'is_active' => true,
        ]);
        $this->actingAs($hr)->put(route('hr.schedules.update', $jadwal), [
            'user_id' => $pegawai->id,
            'shift_id' => $shiftLain,
            'work_location_id' => DB::table('schedules')->where('id', $jadwal)->value('work_location_id'),
            'work_date' => Carbon::today(config('app.timezone'))->next(Carbon::MONDAY)->toDateString(),
        ])->assertSessionHasErrors('schedule');
        $this->assertDatabaseHas('schedules', ['id' => $jadwal, 'shift_id' => $shiftJadwal]);
    }

    /** Clock In di luar radius lokasi kantor harus ditolak server. */
    public function test_clock_in_di_luar_radius_geofence_ditolak(): void
    {
        [$pegawai] = $this->buatJadwalUntukHariIni();
        $this->actingAs($pegawai)
            ->post(route('employee.attendance.action', 'clock-in'), $this->dataAbsensi(-6.3, 106.9))
            ->assertStatus(422);

        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_break_in_memeriksa_lokasi_geofence_yang_sama(): void
    {
        [$pegawai, $jadwal, $lat, $lon] = $this->buatJadwalUntukHariIni();
        $this->setAttendanceTime($jadwal, '12:00:00');
        $this->actingAs($pegawai)
            ->post(route('employee.attendance.action', 'clock-in'), $this->dataAbsensi($lat, $lon))
            ->assertRedirect();

        $this->post(route('employee.attendance.action', 'break-in'), $this->dataAbsensi(-6.3, 106.9))
            ->assertStatus(422);
        $this->assertDatabaseHas('attendances', ['schedule_id' => $jadwal, 'break_in_at' => null]);
    }

    public function test_clock_in_ditolak_sebelum_jendela_tiga_puluh_menit(): void
    {
        [$pegawai, $jadwal, $lat, $lon] = $this->buatJadwalUntukHariIni();
        $this->setAttendanceTime($jadwal, '07:29:00');

        $this->actingAs($pegawai)
            ->post(route('employee.attendance.action', 'clock-in'), $this->dataAbsensi($lat, $lon))
            ->assertStatus(422);

        $this->get(route('employee.home'))
            ->assertSee('SESI ABSENSI BELUM DIBUKA')
            ->assertSee('Sesi absensi belum dibuka. Mulai pukul 07:30.');
        $this->assertDatabaseCount('attendances', 0);
    }

    public function test_break_steps_are_limited_to_the_scheduled_fifteen_minute_windows(): void
    {
        [$pegawai, $jadwal, $lat, $lon] = $this->buatJadwalUntukHariIni();
        $this->setAttendanceTime($jadwal, '07:30:00');
        $this->actingAs($pegawai)
            ->post(route('employee.attendance.action', 'clock-in'), $this->dataAbsensi($lat, $lon))
            ->assertRedirect();

        $this->setAttendanceTime($jadwal, '11:44:00');
        $this->post(route('employee.attendance.action', 'break-in'), $this->dataAbsensi($lat, $lon))
            ->assertStatus(422);

        $this->setAttendanceTime($jadwal, '11:45:00');
        $this->post(route('employee.attendance.action', 'break-in'), $this->dataAbsensi($lat, $lon))
            ->assertRedirect();

        $this->setAttendanceTime($jadwal, '12:44:00');
        $this->post(route('employee.attendance.action', 'break-out'), $this->dataAbsensi($lat, $lon))
            ->assertStatus(422);

        $this->setAttendanceTime($jadwal, '12:45:00');
        $this->post(route('employee.attendance.action', 'break-out'), $this->dataAbsensi($lat, $lon))
            ->assertRedirect();
    }

    public function test_clock_out_is_locked_until_scheduled_shift_end(): void
    {
        [$pegawai, $jadwal, $lat, $lon] = $this->buatJadwalUntukHariIni();
        $this->setAttendanceTime($jadwal, '16:00:00');
        $this->actingAs($pegawai)
            ->post(route('employee.attendance.action', 'clock-in'), $this->dataAbsensi($lat, $lon))
            ->assertRedirect();

        $this->setAttendanceTime($jadwal, '16:59:00');
        $this->post(route('employee.attendance.action', 'clock-out'), $this->dataAbsensi($lat, $lon))
            ->assertStatus(422);

        $this->setAttendanceTime($jadwal, '17:00:00');
        $this->post(route('employee.attendance.action', 'clock-out'), $this->dataAbsensi($lat, $lon))
            ->assertRedirect();
    }

    public function test_break_time_on_overnight_shift_is_resolved_on_the_next_day(): void
    {
        $scheduledBreak = AttendanceWindow::scheduledBreakAt((object) [
            'scheduled_start_at' => '2026-12-04 22:00:00',
            'break_start_time_snapshot' => '02:00:00',
        ], 'break_start_time_snapshot', config('app.timezone'));

        $this->assertSame('2026-12-05 02:00:00', $scheduledBreak->format('Y-m-d H:i:s'));
    }

    public function test_absensi_tidak_memerlukan_pencocokan_wajah(): void
    {
        [$pegawai, $jadwal, $lat, $lon] = $this->buatJadwalUntukHariIni();
        $this->setAttendanceTime($jadwal, '08:00:00');

        $this->actingAs($pegawai)
            ->post(route('employee.attendance.action', 'clock-in'), $this->dataAbsensi($lat, $lon))
            ->assertRedirect()
            ->assertSessionHas('success', 'Aksi absensi berhasil dicatat.');

        $this->assertDatabaseHas('attendances', [
            'schedule_id' => $jadwal,
            'clock_in_latitude' => $lat,
            'clock_in_longitude' => $lon,
        ]);
    }

    public function test_clock_in_menggunakan_kembali_absensi_kosong_yang_dibuat_oleh_koreksi(): void
    {
        [$pegawai, $jadwal, $lat, $lon] = $this->buatJadwalUntukHariIni();
        $this->actingAs($pegawai)->post(route('employee.corrections.store'), [
            'schedule_id' => $jadwal,
            'field' => 'clock_in_at',
            'requested_value' => Carbon::today(config('app.timezone'))->setTime(8, 0)->format('Y-m-d\TH:i'),
            'reason' => 'Clock In perlu koreksi',
        ])->assertRedirect();

        $attendanceId = DB::table('attendances')->where('schedule_id', $jadwal)->value('id');
        $this->assertDatabaseHas('attendances', ['id' => $attendanceId, 'clock_in_at' => null]);
        $this->setAttendanceTime($jadwal, '08:00:00');

        $this->post(route('employee.attendance.action', 'clock-in'), $this->dataAbsensi($lat, $lon))
            ->assertRedirect()
            ->assertSessionHas('success', 'Aksi absensi berhasil dicatat.');

        $this->assertDatabaseHas('attendances', ['id' => $attendanceId, 'clock_in_latitude' => $lat]);
        $this->assertDatabaseHas('attendance_corrections', ['attendance_id' => $attendanceId, 'status' => 'pending']);
        $this->assertDatabaseCount('attendances', 1);
    }

    public function test_hr_dapat_membuat_akun_yang_tidak_memerlukan_pendaftaran_wajah(): void
    {
        $hr = User::create([
            'name' => 'HR Uji', 'email' => 'hr-face@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'hr', 'employee_code' => 'HR-FACE', 'is_active' => true,
        ]);

        $this->actingAs($hr)->post(route('hr.employees.store'), [
            'name' => 'Pegawai Wajah',
            'email' => 'pegawai-wajah@itaka.co.id',
            'employee_code' => 'EMP-FACE',
            'job_title' => 'Karyawan',
            'password' => 'password123',
        ])->assertRedirect()->assertSessionHas('success');

        $pegawai = DB::table('users')->where('email', 'pegawai-wajah@itaka.co.id')->first();
        $this->assertNull($pegawai->face_enrolled_at);
        $this->assertNull($pegawai->face_descriptor);
        $this->assertNull($pegawai->face_consent_at);

        $this->actingAs(User::findOrFail($pegawai->id))
            ->get(route('employee.home'))
            ->assertOk()
            ->assertSee('tanggal kerja, shift, dan lokasi kantor')
            ->assertDontSee('name="biometric_consent"', false)
            ->assertDontSee('Absensi Hari Ini');
    }

    public function test_karyawan_dapat_login_dengan_email_tanpa_mendaftarkan_wajah(): void
    {
        $pegawai = User::create([
            'name' => 'Pegawai Login', 'email' => 'pegawai-login@itaka.co.id',
            'password' => bcrypt('password123'), 'role' => 'employee',
            'employee_code' => 'EMP-LOGIN', 'is_active' => true,
        ]);

        $this->get(route('login'))
            ->assertOk()
            ->assertSee('Masuk menggunakan email dan kata sandi perusahaan.')
            ->assertDontSee('face_image');

        $response = $this->post(route('login.submit'), [
            'email' => $pegawai->email,
            'password' => 'password123',
        ]);

        $response->assertRedirect(route('employee.home'));
        $this->assertAuthenticatedAs($pegawai);
    }

    public function test_karyawan_tanpa_template_wajah_dapat_melakukan_absensi(): void
    {
        [$pegawai, $jadwal, $lat, $lon] = $this->buatJadwalUntukHariIni();
        DB::table('users')->where('id', $pegawai->id)->update([
            'face_descriptor' => null,
            'face_enrolled_at' => null,
            'face_consent_at' => null,
        ]);
        $pegawai->refresh();
        $this->setAttendanceTime($jadwal, '08:00:00');

        $this->actingAs($pegawai)
            ->post(route('employee.attendance.action', 'clock-in'), $this->dataAbsensi($lat, $lon))
            ->assertRedirect()
            ->assertSessionHas('success', 'Aksi absensi berhasil dicatat.');

        $this->assertDatabaseHas('attendances', [
            'schedule_id' => $jadwal,
            'clock_in_at' => Carbon::now(config('app.timezone')),
        ]);
    }

    public function test_karyawan_dapat_melihat_foto_absensi_miliknya_saja(): void
    {
        [$pegawai, $jadwal, $lat, $lon] = $this->buatJadwalUntukHariIni();
        $this->setAttendanceTime($jadwal, '08:00:00');
        $attendancePhotoBytes = $this->jpegBytes(200, 30, 30);
        $attendancePhoto = 'data:image/jpeg;base64,'.base64_encode($attendancePhotoBytes);
        $data = $this->dataAbsensi($lat, $lon);
        $data['attendance_photo'] = $attendancePhoto;
        $this->actingAs($pegawai)
            ->post(route('employee.attendance.action', 'clock-in'), $data)
            ->assertRedirect();

        $attendance = DB::table('attendances')->where('schedule_id', $jadwal)->first();
        $photoUrl = route('employee.attendance.photo', [
            'attendance' => $attendance->id,
            'step' => 'clock-in',
        ]);
        $this->get($photoUrl)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertSame($attendancePhotoBytes, Storage::disk('local')->get($attendance->clock_in_photo_path));
        $this->get(route('employee.history'))
            ->assertOk()
            ->assertSee('Lihat Clock In')
            ->assertSee('-6.208800, 106.845600')
            ->assertSee('data-photo-close', false)
            ->assertSee($photoUrl, false);

        $pegawaiLain = User::create([
            'name' => 'Pegawai Lain', 'email' => 'pegawai-lain@itaka.co.id',
            'password' => bcrypt('password'), 'role' => 'employee',
            'employee_code' => 'EMP-OTHER', 'is_active' => true,
        ]);
        $this->actingAs($pegawaiLain)->get($photoUrl)->assertNotFound();
    }

    public function test_karyawan_dengan_jadwal_aktif_mendapatkan_tombol_clock_in(): void
    {
        [$pegawai, $jadwal] = $this->buatJadwalUntukHariIni();
        $this->setAttendanceTime($jadwal, '08:00:00');

        $this->actingAs($pegawai)->get(route('employee.home'))
            ->assertOk()
            ->assertSee('SESI ABSENSI DIBUKA')
            ->assertSee('data-attendance-action="clock-in"', false)
            ->assertDontSee('data-attendance-action="clock-in" disabled', false)
            ->assertSee('data-location-name="Kantor Uji"', false)
            ->assertSee('STATUS LOKASI');
    }

    public function test_karyawan_tanpa_pendaftaran_wajah_melihat_tombol_absensi_aktif(): void
    {
        [$pegawai, $jadwal] = $this->buatJadwalUntukHariIni();
        DB::table('users')->where('id', $pegawai->id)->update([
            'face_descriptor' => null,
            'face_enrolled_at' => null,
            'face_consent_at' => null,
        ]);
        $pegawai->refresh();
        $this->setAttendanceTime($jadwal, '08:00:00');

        $this->actingAs($pegawai)->get(route('employee.home'))
            ->assertOk()
            ->assertSee('data-attendance-action="clock-in"', false)
            ->assertDontSee('data-attendance-action="clock-in" disabled', false)
            ->assertSee('bukan untuk pencocokan identitas');
    }

    public function test_akun_hr_mendapat_petunjuk_saat_membuka_absensi_karyawan(): void
    {
        $hr = User::create([
            'name' => 'HR Akses', 'email' => 'hr-employee-access@itaka.co.id',
            'password' => bcrypt('password'), 'role' => 'hr',
            'employee_code' => 'HR-EMPLOYEE-ACCESS', 'is_active' => true,
        ]);

        $this->actingAs($hr)->get(route('employee.home'))
            ->assertForbidden()
            ->assertSeeText('Keluar dari akun HR, lalu masuk dengan email dan kata sandi karyawan.');
    }

    public function test_karyawan_tanpa_jadwal_mendapatkan_status_yang_jelas(): void
    {
        $pegawai = User::create([
            'name' => 'Pegawai Tanpa Jadwal', 'email' => 'pegawai-tanpa-jadwal@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'employee', 'employee_code' => 'EMP-NO-SCHEDULE', 'is_active' => true,
        ]);
        $this->actingAs($pegawai)->get(route('employee.home'))
            ->assertOk()
            ->assertSee('Absensi Saya')
            ->assertSee('PORTAL KARYAWAN · ITAKA')
            ->assertSee('SESI ABSENSI BELUM DIBUKA')
            ->assertSee('Jadwal kerja belum dibuat')
            ->assertSee('Belum dijadwalkan bukan otomatis libur resmi')
            ->assertDontSee('CLOCK IN');
    }

    public function test_jabatan_karyawan_baru_hanya_menerima_pilihan_yang_disediakan(): void
    {
        $hr = User::create([
            'name' => 'HR Uji', 'email' => 'hr-job-title@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'hr', 'employee_code' => 'HR-JOB-TITLE', 'is_active' => true,
        ]);

        $this->actingAs($hr)->post(route('hr.employees.store'), [
            'name' => 'Pegawai Uji',
            'email' => 'pegawai-job-title@itaka.co.id',
            'employee_code' => 'EMP-JOB-TITLE',
            'job_title' => 'Manager',
            'password' => 'password123',
        ])->assertSessionHasErrors('job_title');

        $this->assertDatabaseMissing('users', ['email' => 'pegawai-job-title@itaka.co.id']);
    }

    /** Halaman karyawan dan HR memakai layout dan data peran yang benar. */
    public function test_portal_karyawan_dan_hr_dapat_dibuka(): void
    {
        [$pegawai] = $this->buatJadwalUntukHariIni();
        $this->actingAs($pegawai)->get(route('employee.home'))
            ->assertOk()
            ->assertSee('Absensi Hari Ini')
            ->assertSee('Simpan Gambar')
            ->assertSee('Mulai Ulang Gambar')
            ->assertDontSee('Batalkan Sesi')
            ->assertSee('data-face-retake hidden', false)
            ->assertSee('data-face-preview', false)
            ->assertSee('data-face-close', false)
            ->assertSee('aria-label="Tutup kamera"', false);

        $hr = User::create([
            'name' => 'HR ITAKA', 'email' => 'hr-portal@itaka.co.id', 'password' => bcrypt('password'), 'role' => 'hr',
            'employee_code' => 'HR-PORTAL', 'is_active' => true,
        ]);
        foreach (['dashboard', 'employees', 'schedules', 'shifts', 'locations', 'corrections', 'lateness', 'attendance-recap', 'employee-recap', 'incomplete', 'reports'] as $section) {
            $this->actingAs($hr)
                ->get(route('hr.home', ['section' => $section]))
                ->assertOk();
        }
        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'employees']))
            ->assertSee('Master Karyawan')
            ->assertDontSee('name="biometric_consent"', false)
            ->assertSee('Karyawan dapat langsung login')
            ->assertSee('Akun belum otomatis memiliki jadwal')
            ->assertSee(route('hr.home', ['section' => 'schedules']), false)
            ->assertSee(route('hr.home', ['section' => 'schedules', 'user_id' => $pegawai->id]), false);
        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'shifts']))
            ->assertSee('06.00 keesokan hari');
        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'incomplete']))
            ->assertSee('Absensi Tidak Lengkap')
            ->assertSee('Catatan yang belum lengkap setelah shift selesai')
            ->assertSee('Buka Koreksi Absensi')
            ->assertSee(route('hr.home', ['section' => 'corrections']), false);
        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'attendance-recap']))
            ->assertSee('Rekap Absensi')
            ->assertSee('Kerja bersih');
        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'employee-recap']))
            ->assertSee('Rekap per Karyawan')
            ->assertSee('Total Terlambat')
            ->assertSee('Absensi Lengkap');
        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'lateness']))
            ->assertSee('Perhitungan Keterlambatan')
            ->assertSee('Jadwal Masuk')
            ->assertSee('Toleransi')
            ->assertSee(route('hr.home', ['section' => 'attendance-recap']), false)
            ->assertSee(route('hr.home', ['section' => 'incomplete']), false);
        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'schedules', 'user_id' => $pegawai->id]))
            ->assertOk()
            ->assertSee('value="'.$pegawai->id.'" selected', false)
            ->assertSee('LIBUR MINGGU')
            ->assertSee('bukan otomatis libur resmi.');
        $tanggal = Carbon::today(config('app.timezone'))->toDateString();
        $this->actingAs($hr)
            ->get(route('hr.reports.export', ['from' => $tanggal, 'to' => $tanggal]))
            ->assertOk()
            ->assertHeader('content-type', 'text/csv; charset=UTF-8');

        $this->actingAs($pegawai)->get(route('hr.home'))->assertForbidden();
    }

    public function test_hr_memisahkan_keterlambatan_rekap_dan_absensi_tidak_lengkap(): void
    {
        [$pegawai, $jadwal] = $this->buatJadwalUntukHariIni();
        $tanggal = Carbon::today(config('app.timezone'))->toDateString();
        DB::table('attendances')->insert([
            'schedule_id' => $jadwal,
            'clock_in_at' => $tanggal.' 08:10:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Carbon::setTestNow(Carbon::parse($tanggal.' 18:00:00', config('app.timezone')));

        $hr = User::create([
            'name' => 'HR Pemisahan Laporan', 'email' => 'hr-report-separation@itaka.co.id',
            'password' => bcrypt('password'), 'role' => 'hr', 'employee_code' => 'HR-REPORT-SEPARATION',
            'is_active' => true,
        ]);

        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'lateness', 'from' => $tanggal, 'to' => $tanggal]))
            ->assertOk()
            ->assertSee('Perhitungan Keterlambatan')
            ->assertSee('Pegawai Uji')
            ->assertSee('08:00')
            ->assertSee('08:10')
            ->assertSee('10 menit')
            ->assertDontSee('Clock Out belum ada');

        $this->get(route('hr.home', ['section' => 'attendance-recap', 'from' => $tanggal, 'to' => $tanggal]))
            ->assertOk()
            ->assertSee('Rekap Absensi')
            ->assertSee('Pegawai Uji')
            ->assertSee('08:10')
            ->assertDontSee('Terlambat')
            ->assertDontSee('Clock Out belum ada');

        $this->get(route('hr.home', ['section' => 'incomplete', 'from' => $tanggal, 'to' => $tanggal]))
            ->assertOk()
            ->assertSee('Absensi Tidak Lengkap')
            ->assertSee('Pegawai Uji')
            ->assertSee('Clock Out belum ada');
    }

    public function test_hr_dapat_melihat_rekap_kehadiran_dan_keterlambatan_per_karyawan(): void
    {
        [$pegawai, $jadwal] = $this->buatJadwalUntukHariIni();
        $tanggal = Carbon::today(config('app.timezone'))->toDateString();
        DB::table('attendances')->insert([
            'schedule_id' => $jadwal,
            'clock_in_at' => $tanggal.' 08:10:00',
            'break_in_at' => $tanggal.' 12:00:00',
            'break_out_at' => $tanggal.' 13:00:00',
            'clock_out_at' => $tanggal.' 17:00:00',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        Carbon::setTestNow(Carbon::parse($tanggal.' 18:00:00', config('app.timezone')));
        $hr = User::create([
            'name' => 'HR Rekap Karyawan', 'email' => 'hr-employee-recap@itaka.co.id',
            'password' => bcrypt('password'), 'role' => 'hr', 'employee_code' => 'HR-EMPLOYEE-RECAP',
            'is_active' => true,
        ]);

        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'employee-recap', 'from' => $tanggal, 'to' => $tanggal]))
            ->assertOk()
            ->assertSee('Rekap per Karyawan')
            ->assertSee($pegawai->name)
            ->assertSee('<td>1</td>', false)
            ->assertSee('10 menit')
            ->assertSee('7j 50m');
    }

    public function test_get_ke_url_keputusan_koreksi_hr_mengembalikan_ke_daftar_koreksi(): void
    {
        $hr = User::create([
            'name' => 'HR Navigasi', 'email' => 'hr-navigation@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'hr', 'employee_code' => 'HR-NAVIGATION', 'is_active' => true,
        ]);

        $this->actingAs($hr)
            ->get(route('hr.corrections.decide', 2))
            ->assertRedirect(route('hr.home', ['section' => 'corrections']));
    }

    public function test_menu_karyawan_membuka_halaman_absensi_riwayat_dan_koreksi_terpisah(): void
    {
        [$pegawai] = $this->buatJadwalUntukHariIni();
        $this->actingAs($pegawai)
            ->get('/employee/attendance/')
            ->assertRedirect(route('employee.home'));

        $this->actingAs($pegawai)
            ->get(route('employee.home'))
            ->assertOk()
            ->assertSee('Absensi Hari Ini')
            ->assertSee('class="active" href="'.route('employee.home').'"', false)
            ->assertSee('href="'.route('employee.history').'"', false)
            ->assertSee('href="'.route('employee.corrections.index').'"', false);

        $this->get(route('employee.history'))
            ->assertOk()
            ->assertSee('Riwayat Kehadiran')
            ->assertSee('Jadwal malam ditampilkan')
            ->assertSee('class="active" href="'.route('employee.history').'"', false);

        $this->get(route('employee.corrections.index'))
            ->assertOk()
            ->assertSee('Ajukan Koreksi Absensi')
            ->assertSee('Kirim Pengajuan')
            ->assertSee('class="active" href="'.route('employee.corrections.index').'"', false);
    }

    /** Koreksi dapat dibuat untuk jadwal yang sama sekali belum memiliki Clock In dan harus disetujui HR. */
    public function test_koreksi_absensi_mencatat_nilai_lama_dan_audit_persetujuan(): void
    {
        [$pegawai, $jadwal] = $this->buatJadwalUntukHariIni();
        $tanggal = Carbon::today(config('app.timezone'))->toDateString();
        $this->actingAs($pegawai)->from(route('employee.corrections.index'))->post(route('employee.corrections.store'), [
            'schedule_id' => $jadwal,
            'field' => 'clock_in_at',
            'requested_value' => $tanggal.'T08:10',
            'reason' => 'Lupa melakukan Clock In pada saat tiba.',
        ])->assertRedirect(route('employee.corrections.index'));

        $pengajuan = DB::table('attendance_corrections')->first();
        $this->assertNotNull($pengajuan);
        $this->assertNull($pengajuan->old_value);

        $hr = User::create([
            'name' => 'HR ITAKA', 'email' => 'hr-approval@itaka.co.id', 'password' => bcrypt('password'), 'role' => 'hr',
            'employee_code' => 'HR-APPROVAL', 'is_active' => true,
        ]);
        $this->actingAs($hr)->post(route('hr.corrections.decide', $pengajuan->id), [
            'decision' => 'approved',
            'review_note' => 'Disetujui berdasarkan konfirmasi atasan.',
        ])->assertRedirect();

        $this->assertDatabaseHas('attendance_corrections', [
            'id' => $pengajuan->id,
            'status' => 'approved',
            'reviewed_by' => $hr->id,
            'review_note' => 'Disetujui berdasarkan konfirmasi atasan.',
        ]);
        $this->assertDatabaseHas('attendances', [
            'schedule_id' => $jadwal,
            'clock_in_at' => $tanggal.' 08:10:00',
        ]);
    }

    public function test_persetujuan_koreksi_break_in_meminta_clock_in_dan_kembali_dengan_pesan(): void
    {
        [$pegawai, $jadwal] = $this->buatJadwalUntukHariIni();
        $tanggal = Carbon::today(config('app.timezone'))->toDateString();
        $this->actingAs($pegawai)->from(route('employee.corrections.index'))->post(route('employee.corrections.store'), [
            'schedule_id' => $jadwal,
            'field' => 'break_in_at',
            'requested_value' => $tanggal.'T12:10',
            'reason' => 'Lupa melakukan Break In saat mulai istirahat.',
        ])->assertRedirect(route('employee.corrections.index'));
        $breakInCorrection = DB::table('attendance_corrections')->where('field', 'break_in_at')->first();

        $this->post(route('employee.corrections.store'), [
            'schedule_id' => $jadwal,
            'field' => 'clock_in_at',
            'requested_value' => $tanggal.'T08:10',
            'reason' => 'Lupa melakukan Clock In saat mulai bekerja.',
        ])->assertRedirect(route('employee.corrections.index'));
        $clockInCorrection = DB::table('attendance_corrections')->where('field', 'clock_in_at')->first();
        $hr = User::create([
            'name' => 'HR Koreksi', 'email' => 'hr-correction-order@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'hr', 'employee_code' => 'HR-CORRECTION-ORDER', 'is_active' => true,
        ]);
        $this->actingAs($hr)->from(route('hr.home', ['section' => 'corrections']))
            ->post(route('hr.corrections.decide', $breakInCorrection->id), [
                'decision' => 'approved',
            ])
            ->assertRedirect(route('hr.home', ['section' => 'corrections']))
            ->assertSessionHasErrors('decision');

        $this->assertDatabaseHas('attendance_corrections', [
            'id' => $breakInCorrection->id,
            'status' => 'pending',
        ]);
        $this->assertDatabaseHas('attendances', [
            'schedule_id' => $jadwal,
            'clock_in_at' => null,
            'break_in_at' => null,
        ]);

        $this->post(route('hr.corrections.decide', $clockInCorrection->id), [
            'decision' => 'approved',
        ])->assertRedirect();
        $this->post(route('hr.corrections.decide', $breakInCorrection->id), [
            'decision' => 'approved',
        ])->assertRedirect();

        $this->assertDatabaseHas('attendance_corrections', [
            'id' => $breakInCorrection->id,
            'status' => 'approved',
        ]);
        $this->assertDatabaseHas('attendances', [
            'schedule_id' => $jadwal,
            'clock_in_at' => $tanggal.' 08:10:00',
            'break_in_at' => $tanggal.' 12:10:00',
        ]);
    }

    public function test_hapus_karyawan_menghapus_seluruh_histori_dan_melepas_email_serta_kode(): void
    {
        [$pegawai, $jadwal] = $this->buatJadwalUntukHariIni();
        $tanggal = Carbon::today(config('app.timezone'))->toDateString();
        $this->actingAs($pegawai)->post(route('employee.corrections.store'), [
            'schedule_id' => $jadwal,
            'field' => 'clock_in_at',
            'requested_value' => $tanggal.'T08:10',
            'reason' => 'Lupa melakukan Clock In saat mulai bekerja.',
        ])->assertRedirect();
        $photoPath = 'attendance/'.$pegawai->id.'/'.$jadwal.'/clock-in-test.jpg';
        Storage::disk('local')->put($photoPath, 'private-photo');
        DB::table('attendances')->where('schedule_id', $jadwal)->update([
            'clock_in_photo_path' => $photoPath,
        ]);
        $dataPegawai = DB::table('users')->where('id', $pegawai->id)->first(['name', 'email', 'employee_code']);
        DB::table('personal_access_tokens')->insert([
            'tokenable_type' => User::class,
            'tokenable_id' => $pegawai->id,
            'name' => 'test-token',
            'token' => str_repeat('a', 64),
            'abilities' => '["*"]',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $hr = User::create([
            'name' => 'HR Hapus Karyawan', 'email' => 'hr-delete-employee@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'hr', 'employee_code' => 'HR-DELETE-EMPLOYEE', 'is_active' => true,
        ]);

        $this->actingAs($hr)->delete(route('hr.employees.destroy', $pegawai->id))->assertRedirect();

        $this->assertDatabaseMissing('users', ['id' => $pegawai->id]);
        $this->assertDatabaseMissing('schedules', ['id' => $jadwal]);
        $this->assertDatabaseCount('attendances', 0);
        $this->assertDatabaseCount('attendance_corrections', 0);
        $this->assertDatabaseMissing('personal_access_tokens', ['tokenable_id' => $pegawai->id]);
        Storage::disk('local')->assertMissing($photoPath);

        $this->post(route('hr.employees.store'), [
            'name' => $dataPegawai->name,
            'email' => $dataPegawai->email,
            'employee_code' => $dataPegawai->employee_code,
            'job_title' => 'Karyawan',
            'password' => 'password-baru',
        ])->assertRedirect();
        $this->assertDatabaseHas('users', [
            'name' => $dataPegawai->name,
            'email' => $dataPegawai->email,
            'employee_code' => $dataPegawai->employee_code,
            'role' => 'employee',
        ]);
    }

    public function test_hapus_lokasi_menyembunyikan_master_tetapi_mempertahankan_histori_dan_shift_diarsipkan(): void
    {
        [, $jadwal] = $this->buatJadwalUntukHariIni();
        $schedule = DB::table('schedules')->where('id', $jadwal)->first();
        $hr = User::create([
            'name' => 'HR Hapus Master', 'email' => 'hr-delete-master@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'hr', 'employee_code' => 'HR-DELETE-MASTER', 'is_active' => true,
        ]);
        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'employees']))
            ->assertOk()
            ->assertSee('Hapus karyawan');
        $this->get(route('hr.home', ['section' => 'shifts']))
            ->assertOk()
            ->assertSee('Arsipkan Shift');
        $this->get(route('hr.home', ['section' => 'locations']))
            ->assertOk()
            ->assertSee('Hapus Lokasi');
        $this->get(route('hr.home', ['section' => 'schedules']))
            ->assertOk()
            ->assertSee('Hapus Jadwal');

        $this->delete(route('hr.locations.destroy', $schedule->work_location_id))
            ->assertRedirect();
        $this->delete(route('hr.shifts.destroy', $schedule->shift_id))->assertRedirect();

        $this->assertNotNull(DB::table('work_locations')->where('id', $schedule->work_location_id)->value('deleted_at'));
        $this->assertDatabaseHas('shifts', ['id' => $schedule->shift_id, 'is_active' => false]);
        $scheduleAfterDelete = DB::table('schedules')->where('id', $jadwal)->first();
        $this->assertSame($schedule->work_location_id, $scheduleAfterDelete->work_location_id);
        $this->assertSame('Kantor Uji', $scheduleAfterDelete->location_name_snapshot);
        $this->get(route('hr.home', ['section' => 'locations']))->assertDontSee('Kantor Uji');

        $unusedLocation = $this->buatLokasi();
        $unusedShift = DB::table('shifts')->insertGetId([
            'name' => uniqid('Shift Tak Dipakai '), 'start_time' => '09:00', 'end_time' => '18:00',
            'break_minutes' => 60, 'late_grace_minutes' => 0, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->delete(route('hr.locations.destroy', $unusedLocation))->assertRedirect();
        $this->delete(route('hr.shifts.destroy', $unusedShift))->assertRedirect();

        $this->assertDatabaseMissing('work_locations', ['id' => $unusedLocation]);
        $this->assertDatabaseMissing('shifts', ['id' => $unusedShift]);
    }

    public function test_hapus_jadwal_menghapus_absensi_dan_koreksi_sedangkan_hapus_koreksi_membiarkan_waktu_absensi(): void
    {
        [$pegawai, $jadwal] = $this->buatJadwalUntukHariIni();
        $attendanceId = DB::table('attendances')->insertGetId([
            'schedule_id' => $jadwal,
            'clock_in_at' => Carbon::today(config('app.timezone'))->setTime(8, 10),
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $photoPath = 'attendance/'.$pegawai->id.'/'.$jadwal.'/clock-in-test.jpg';
        Storage::disk('local')->put($photoPath, 'private-photo');
        DB::table('attendances')->where('id', $attendanceId)->update([
            'clock_in_photo_path' => $photoPath,
        ]);
        $correctionId = DB::table('attendance_corrections')->insertGetId([
            'attendance_id' => $attendanceId,
            'requested_by' => $pegawai->id,
            'field' => 'clock_in_at',
            'requested_value' => Carbon::today(config('app.timezone'))->setTime(8, 10),
            'reason' => 'Koreksi disetujui.',
            'status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $hr = User::create([
            'name' => 'HR Hapus Koreksi', 'email' => 'hr-delete-correction@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'hr', 'employee_code' => 'HR-DELETE-CORRECTION', 'is_active' => true,
        ]);

        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'corrections']))
            ->assertOk()
            ->assertSee('Hapus Pengajuan');
        $this->delete(route('hr.corrections.destroy', $correctionId))->assertRedirect();
        $this->assertDatabaseMissing('attendance_corrections', ['id' => $correctionId]);
        $this->assertDatabaseHas('attendances', [
            'id' => $attendanceId,
            'clock_in_at' => Carbon::today(config('app.timezone'))->setTime(8, 10)->toDateTimeString(),
        ]);

        $pendingCorrection = DB::table('attendance_corrections')->insertGetId([
            'attendance_id' => $attendanceId,
            'requested_by' => $pegawai->id,
            'field' => 'break_in_at',
            'requested_value' => Carbon::today(config('app.timezone'))->setTime(12, 10),
            'reason' => 'Lupa melakukan Break In.',
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $this->delete(route('hr.schedules.destroy', $jadwal))->assertRedirect();

        $this->assertDatabaseMissing('schedules', ['id' => $jadwal]);
        $this->assertDatabaseMissing('attendances', ['id' => $attendanceId]);
        $this->assertDatabaseMissing('attendance_corrections', ['id' => $pendingCorrection]);
        Storage::disk('local')->assertMissing($photoPath);
    }

    public function test_tombol_atur_menampilkan_tiga_pilihan_shift_dan_membuat_jadwal_terpilih(): void
    {
        Carbon::setTestNow('2026-10-10 09:00:00');
        $hr = User::create([
            'name' => 'HR ITAKA', 'email' => 'hr-quick-schedule@itaka.co.id', 'password' => bcrypt('password'), 'role' => 'hr',
            'employee_code' => 'HR-QUICK', 'is_active' => true,
        ]);
        $pegawai = User::create([
            'name' => 'Pegawai Uji', 'email' => 'pegawai-quick-schedule@itaka.co.id', 'password' => bcrypt('password'), 'role' => 'employee',
            'employee_code' => 'EMP-QUICK', 'is_active' => true,
        ]);
        $shiftIds = [];
        foreach ([
            'Pagi' => ['08:00', '17:00', '12:00', '13:00'],
            'Siang' => ['14:00', '23:00', '18:00', '19:00'],
            'Malam' => ['22:00', '06:00', '02:00', '03:00'],
        ] as $nama => [$mulai, $selesai, $istirahatMulai, $istirahatSelesai]) {
            $shiftIds[$nama] = DB::table('shifts')->insertGetId([
                'name' => 'Shift '.$nama, 'start_time' => $mulai, 'end_time' => $selesai,
                'break_start_time' => $istirahatMulai, 'break_end_time' => $istirahatSelesai,
                'break_minutes' => 60, 'late_grace_minutes' => 0, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
        $lokasi = $this->buatLokasi('Ethes Tech');

        $response = $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'schedules', 'schedule_week' => '2026-10-10']))
            ->assertOk()
            ->assertSee('Pagi')
            ->assertSee('Siang')
            ->assertSee('Malam')
            ->assertSee('Minggu<small', false)
            ->assertSee('data-schedule-add-toggle', false)
            ->assertSee('name="shift_id" value="'.$shiftIds['Malam'].'"', false);
        $this->assertSame(6, substr_count($response->getContent(), 'class="schedule-add-options"'));

        $this->post(route('hr.schedules.store'), [
            'schedule_week' => '2026-10-10',
            'user_id' => $pegawai->id,
            'work_date' => '2026-10-10',
            'shift_id' => $shiftIds['Malam'],
            'work_location_id' => $lokasi,
        ])->assertRedirect(route('hr.home', ['section' => 'schedules', 'schedule_week' => '2026-10-10']));

        $this->assertDatabaseHas('schedules', [
            'user_id' => $pegawai->id,
            'work_date' => '2026-10-10',
            'shift_name_snapshot' => 'Shift Malam',
            'scheduled_end_at' => '2026-10-11 06:00:00',
        ]);

        $this->post(route('hr.schedules.store'), [
            'schedule_week' => '2026-10-10',
            'user_id' => $pegawai->id,
            'work_date' => '2026-10-11',
            'shift_id' => $shiftIds['Malam'],
            'work_location_id' => $lokasi,
        ])->assertSessionHasErrors('work_date');
        $this->post(route('hr.schedules.store'), [
            'user_id' => $pegawai->id,
            'work_date' => '2026-10-11',
            'shift_id' => $shiftIds['Malam'],
            'work_location_id' => $lokasi,
        ])->assertSessionHasErrors('work_date');
        $this->assertDatabaseCount('schedules', 1);
    }

    /** Pembuatan jadwal shift malam menyimpan waktu pulang pada tanggal berikutnya. */
    public function test_hr_menyimpan_jadwal_malam_dengan_snapshot_h_plus_satu(): void
    {
        Carbon::setTestNow('2026-10-10 09:00:00');
        $hr = User::create([
            'name' => 'HR ITAKA', 'email' => 'hr-test@itaka.co.id', 'password' => bcrypt('password'), 'role' => 'hr',
            'employee_code' => 'HR-TEST', 'is_active' => true,
        ]);
        $pegawai = User::create([
            'name' => 'Pegawai Uji', 'email' => 'pegawai-test@itaka.co.id', 'password' => bcrypt('password'), 'role' => 'employee',
            'employee_code' => 'EMP-TEST', 'is_active' => true,
        ]);
        $shift = DB::table('shifts')->insertGetId([
            'name' => 'Malam Uji', 'start_time' => '22:00', 'end_time' => '06:00',
            'break_start_time' => '02:00', 'break_end_time' => '03:00', 'break_minutes' => 60,
            'late_grace_minutes' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $lokasi = $this->buatLokasi('Ethes Tech');

        $this->actingAs($hr)->post(route('hr.schedules.store'), [
            'user_id' => $pegawai->id,
            'shift_id' => $shift,
            'work_location_id' => $lokasi,
            'work_date' => '2026-10-10',
        ])->assertRedirect(route('hr.home', ['section' => 'schedules', 'schedule_week' => '2026-10-10']))
            ->assertSessionHas('success', 'Jadwal berhasil ditambahkan ke minggu yang dipilih.');

        $this->assertDatabaseHas('schedules', [
            'user_id' => $pegawai->id,
            'work_date' => '2026-10-10',
            'scheduled_start_at' => '2026-10-10 22:00:00',
            'scheduled_end_at' => '2026-10-11 06:00:00',
            'shift_name_snapshot' => 'Malam Uji',
        ]);
        $scheduleId = DB::table('schedules')->value('id');
        $schedulePage = $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'schedules', 'schedule_week' => '2026-10-10']))
            ->assertOk()
            ->assertSee('Periode 05 Oct 2026 – 11 Oct 2026')
            ->assertSeeInOrder(['Atur Jadwal Mingguan', 'Rincian Jadwal Minggu Ini', 'Informasi Penjadwalan'])
            ->assertDontSee('Tambah Jadwal Manual')
            ->assertSee('data-schedule-edit-toggle', false)
            ->assertSee('Pegawai Uji')
            ->assertSee('Malam Uji');
        $this->assertStringNotContainsString('href="#schedule-'.$scheduleId.'"', $schedulePage->getContent());
        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'reports', 'week' => '2026-10-10']))
            ->assertOk()
            ->assertSee('Rekap Absensi')
            ->assertSee('Periode laporan 05 Oct 2026 – 10 Oct 2026')
            ->assertSee('Pegawai Uji')
            ->assertSee('Malam Uji');

        $pagi = DB::table('shifts')->insertGetId([
            'name' => 'Pagi Uji', 'start_time' => '08:00', 'end_time' => '17:00',
            'break_start_time' => '12:00', 'break_end_time' => '13:00', 'break_minutes' => 60,
            'late_grace_minutes' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $scheduleId = DB::table('schedules')->value('id');
        $this->actingAs($hr)->put(route('hr.schedules.update', $scheduleId), [
            'user_id' => $pegawai->id,
            'shift_id' => $pagi,
            'work_location_id' => $lokasi,
            'work_date' => '2026-10-10',
        ])->assertRedirect(route('hr.home', ['section' => 'schedules', 'schedule_week' => '2026-10-10']))
            ->assertSessionHas('success', 'Ada pembaruan jadwal. Jadwal karyawan untuk tanggal tersebut berhasil diperbarui.');
        $this->assertDatabaseHas('schedules', [
            'user_id' => $pegawai->id,
            'work_date' => '2026-10-10',
            'scheduled_start_at' => '2026-10-10 08:00:00',
            'scheduled_end_at' => '2026-10-10 17:00:00',
            'shift_name_snapshot' => 'Pagi Uji',
        ]);
        $this->put(route('hr.schedules.update', $scheduleId), [
            'user_id' => $pegawai->id,
            'shift_id' => $pagi,
            'work_location_id' => $lokasi,
            'work_date' => '2026-10-11',
        ])->assertSessionHasErrors('work_date');
        $this->assertDatabaseCount('schedules', 1);
        $this->assertNotNull(DB::table('schedules')->value('schedule_change_notice_at'));
        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'schedules', 'schedule_week' => '2026-10-10']))
            ->assertOk()
            ->assertSee('ADA PEMBARUAN JADWAL');
        $this->actingAs($pegawai)
            ->get(route('employee.home'))
            ->assertOk()
            ->assertSee('Ada pembaruan jadwal')
            ->assertSee('Pagi Uji');
        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'reports', 'week' => '2026-10-10']))
            ->assertOk()
            ->assertSee('Pegawai Uji')
            ->assertSee('Pagi Uji')
            ->assertDontSee('Malam Uji');
        $this->get(route('hr.home', ['section' => 'reports', 'week' => '2026-10-12']))
            ->assertOk()
            ->assertDontSee('Pegawai Uji');
    }

    public function test_lokasi_tunggal_otomatis_dan_pilihan_muncul_saat_ada_lokasi_tambahan(): void
    {
        $hr = User::create([
            'name' => 'HR Lokasi Tunggal', 'email' => 'hr-single-location@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'hr', 'employee_code' => 'HR-SINGLE-LOCATION', 'is_active' => true,
        ]);
        $pegawai = User::create([
            'name' => 'Pegawai Lokasi Tunggal', 'email' => 'employee-single-location@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'employee', 'employee_code' => 'EMP-SINGLE-LOCATION', 'is_active' => true,
        ]);
        $shift = DB::table('shifts')->insertGetId([
            'name' => 'Shift Lokasi Tunggal', 'start_time' => '08:00', 'end_time' => '17:00',
            'break_minutes' => 60, 'late_grace_minutes' => 0, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $lokasiEthes = $this->buatLokasi('Ethes Tech');

        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'schedules']))
            ->assertOk()
            ->assertSee('value="'.$lokasiEthes.'"', false)
            ->assertDontSee('<select name="work_location_id"', false);

        $this->post(route('hr.locations.store'), [
            'name' => 'Cabang Lain',
            'address' => 'Alamat Cabang',
            'latitude' => '-7.2500000',
            'longitude' => '110.1800000',
            'radius_meters' => 25,
        ])->assertRedirect();
        $lokasiLain = DB::table('work_locations')->where('name', 'Cabang Lain')->value('id');

        $this->get(route('hr.home', ['section' => 'schedules']))
            ->assertOk()
            ->assertSee('<select name="work_location_id"', false)
            ->assertSee('Ethes Tech')
            ->assertSee('Cabang Lain');

        $this->post(route('hr.schedules.store'), [
            'user_id' => $pegawai->id,
            'shift_id' => $shift,
            'work_location_id' => $lokasiLain,
            'work_date' => '2026-10-12',
        ])->assertRedirect();
        $this->assertDatabaseHas('schedules', [
            'user_id' => $pegawai->id,
            'location_name_snapshot' => 'Cabang Lain',
        ]);
    }

    public function test_hr_mengelola_dan_mengubah_koordinat_lokasi_dengan_radius_maksimal_lima_puluh_meter(): void
    {
        $hr = User::create([
            'name' => 'HR Lokasi', 'email' => 'hr-location@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'hr', 'employee_code' => 'HR-LOCATION', 'is_active' => true,
        ]);
        $this->actingAs($hr)
            ->get(route('hr.home', ['section' => 'locations']))
            ->assertOk()
            ->assertSee('Lokasi Kantor')
            ->assertSee('name="latitude"', false)
            ->assertSee('name="longitude"', false)
            ->assertSee('src="about:blank"', false)
            ->assertSee('data-map-google-link', false)
            ->assertSee('Lihat di Google Maps')
            ->assertSee('Masukkan latitude dan longitude', false)
            ->assertSee('max="50"', false)
            ->assertSee('maksimal 50 meter')
            ->assertDontSee('-6.2088000')
            ->assertDontSee('106.8456000');

        $dataLokasi = [
            'name' => 'Ethes Tech',
            'address' => '',
            'latitude' => '-7.254826',
            'longitude' => '110.185035',
            'radius_meters' => 51,
        ];
        $this->post(route('hr.locations.store'), $dataLokasi)->assertSessionHasErrors('radius_meters');

        $dataLokasi['radius_meters'] = 50;
        $this->post(route('hr.locations.store'), $dataLokasi)->assertRedirect();
        $locationId = DB::table('work_locations')->where('name', 'Ethes Tech')->value('id');
        $dataLokasi['latitude'] = '-7.254900';
        $dataLokasi['longitude'] = '110.185100';
        $this->put(route('hr.locations.update', $locationId), $dataLokasi)->assertRedirect();
        $this->assertDatabaseHas('work_locations', [
            'id' => $locationId,
            'name' => 'Ethes Tech',
            'latitude' => '-7.2549000',
            'longitude' => '110.1851000',
            'radius_meters' => 50,
        ]);
    }

    public function test_hr_tidak_dapat_menjadwalkan_lokasi_legacy_dengan_radius_di_atas_lima_puluh_meter(): void
    {
        [$pegawai, $jadwal] = $this->buatJadwalUntukHariIni();
        $schedule = DB::table('schedules')->where('id', $jadwal)->first();
        DB::table('work_locations')->where('id', $schedule->work_location_id)->update(['radius_meters' => 51]);
        $hr = User::create([
            'name' => 'HR Radius', 'email' => 'hr-radius@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'hr', 'employee_code' => 'HR-RADIUS', 'is_active' => true,
        ]);
        $this->actingAs($hr);

        $this->put(route('hr.schedules.update', $jadwal), [
            'user_id' => $pegawai->id,
            'shift_id' => $schedule->shift_id,
            'work_location_id' => $schedule->work_location_id,
            'work_date' => Carbon::today(config('app.timezone'))->next(Carbon::MONDAY)->toDateString(),
        ])->assertSessionHasErrors('work_location_id');

        $this->post(route('hr.schedules.store'), [
            'user_id' => $pegawai->id,
            'shift_id' => $schedule->shift_id,
            'work_location_id' => $schedule->work_location_id,
            'work_date' => Carbon::today(config('app.timezone'))->next(Carbon::MONDAY)->addDay()->toDateString(),
        ])->assertSessionHasErrors('work_location_id');
    }

    /** Menyiapkan akun, lokasi, shift, dan jadwal untuk pengujian tindakan karyawan. */
    private function buatJadwalUntukHariIni(): array
    {
        $pegawai = User::create([
            'name' => 'Pegawai Uji', 'email' => uniqid('pegawai-').'@itaka.co.id', 'password' => bcrypt('password'),
            'role' => 'employee', 'employee_code' => uniqid('EMP-'), 'is_active' => true,
        ]);
        $lokasi = $this->buatLokasi();
        $shift = DB::table('shifts')->insertGetId([
            'name' => uniqid('Shift Uji '), 'start_time' => '08:00', 'end_time' => '17:00',
            'break_start_time' => '12:00', 'break_end_time' => '13:00', 'break_minutes' => 60,
            'late_grace_minutes' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $tanggal = Carbon::today(config('app.timezone'))->toDateString();
        [$mulai, $selesai] = AttendanceCalculator::shiftDateTimes($tanggal, '08:00', '17:00', config('app.timezone'));
        $jadwal = DB::table('schedules')->insertGetId([
            'user_id' => $pegawai->id, 'shift_id' => $shift, 'work_location_id' => $lokasi, 'work_date' => $tanggal,
            'shift_name_snapshot' => 'Shift Uji', 'location_name_snapshot' => 'Kantor Uji',
            'latitude_snapshot' => -6.2088, 'longitude_snapshot' => 106.8456, 'radius_meters_snapshot' => 15,
            'scheduled_start_at' => $mulai, 'scheduled_end_at' => $selesai,
            'break_start_time_snapshot' => '12:00', 'break_end_time_snapshot' => '13:00',
            'break_minutes_snapshot' => 60, 'late_grace_minutes_snapshot' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$pegawai, $jadwal, -6.2088, 106.8456];
    }

    private function dataAbsensi(float $latitude, float $longitude): array
    {
        return [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'attendance_photo' => $this->jpegDataUri(),
        ];
    }

    private function jpegDataUri(int $red = 47, int $green = 110, int $blue = 89): string
    {
        return 'data:image/jpeg;base64,'.base64_encode($this->jpegBytes($red, $green, $blue));
    }

    private function jpegBytes(int $red = 47, int $green = 110, int $blue = 89): string
    {
        $image = imagecreatetruecolor(2, 2);
        $color = imagecolorallocate($image, $red, $green, $blue);
        imagefill($image, 0, 0, $color);
        ob_start();
        imagejpeg($image);
        $contents = ob_get_clean();
        imagedestroy($image);

        return $contents;
    }

    private function setAttendanceTime(int $scheduleId, string $time): void
    {
        $date = DB::table('schedules')->where('id', $scheduleId)->value('work_date');
        Carbon::setTestNow(Carbon::parse($date.' '.$time, config('app.timezone')));
    }

    /** Membuat titik lokasi kantor untuk foreign key pada pengujian. */
    private function buatLokasi(string $name = 'Kantor Uji'): int
    {
        return DB::table('work_locations')->insertGetId([
            'name' => $name, 'address' => 'Lokasi pengujian', 'latitude' => -6.2088, 'longitude' => 106.8456,
            'radius_meters' => 15, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}
