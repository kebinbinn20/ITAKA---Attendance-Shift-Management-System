<?php

namespace App\Http\Controllers;

use App\Support\AttendanceCalculator;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class HrController extends Controller
{
    private const MAX_LOCATION_RADIUS_METERS = 50;

    /**
     * Menampilkan dasbor HR dan modul pengelolaan yang dipilih.
     */
    public function index(Request $request, ?string $section = null): View
    {
        $section = $section ?: 'dashboard';
        abort_unless(in_array($section, [
            'dashboard', 'employees', 'shifts', 'locations', 'schedules', 'corrections',
            'lateness', 'attendance-recap', 'employee-recap', 'incomplete', 'reports',
        ], true), 404);

        $employees = DB::table('users')
            ->where('role', 'employee')
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'employee_code', 'job_title', 'is_active', 'face_enrolled_at']);
        $shifts = DB::table('shifts')->orderBy('start_time')->get();
        $quickScheduleShifts = collect([
            'pagi' => 'Pagi',
            'siang' => 'Siang',
            'malam' => 'Malam',
        ])->map(function ($label, $keyword) use ($shifts) {
            $shift = $shifts->first(fn ($candidate) => $candidate->is_active
                && stripos($candidate->name, $keyword) !== false);

            return (object) ['label' => $label, 'shift' => $shift];
        });
        $locations = DB::table('work_locations')->whereNull('deleted_at')->orderBy('name')->get();
        $scheduleLocations = DB::table('work_locations')
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->orderBy('name')
            ->get();
        $defaultScheduleLocation = $scheduleLocations->firstWhere('name', 'Ethes Tech') ?? $scheduleLocations->first();
        $defaultScheduleLocationId = $defaultScheduleLocation ? (int) $defaultScheduleLocation->id : null;
        $hariIni = Carbon::today(config('app.timezone'));
        $scheduleWeekInput = $request->validate(['schedule_week' => ['nullable', 'date']])['schedule_week']
            ?? $hariIni->toDateString();
        $scheduleWeekStart = Carbon::parse($scheduleWeekInput, config('app.timezone'))->startOfWeek(Carbon::MONDAY);
        $scheduleWeekEnd = $scheduleWeekStart->copy()->addDays(6);
        $namaHari = ['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'];
        $weekDays = collect(range(0, 6))->map(function ($offset) use ($scheduleWeekStart, $namaHari) {
            $date = $scheduleWeekStart->copy()->addDays($offset);

            return (object) [
                'date' => $date,
                'label' => $namaHari[$offset],
            ];
        });
        $shiftScheduleCounts = DB::table('schedules')
            ->select('shift_id')
            ->selectRaw('COUNT(*) as schedule_count')
            ->groupBy('shift_id')
            ->pluck('schedule_count', 'shift_id');
        $locationScheduleCounts = DB::table('schedules')
            ->select('work_location_id')
            ->selectRaw('COUNT(*) as schedule_count')
            ->groupBy('work_location_id')
            ->pluck('schedule_count', 'work_location_id');
        $shifts->each(function ($shift) use ($shiftScheduleCounts) {
            $shift->schedule_count = (int) ($shiftScheduleCounts[$shift->id] ?? 0);
        });
        $locations->each(function ($location) use ($locationScheduleCounts) {
            $location->schedule_count = (int) ($locationScheduleCounts[$location->id] ?? 0);
        });
        $schedules = DB::table('schedules')
            ->join('users', 'users.id', '=', 'schedules.user_id')
            ->leftJoin('attendances', 'attendances.schedule_id', '=', 'schedules.id')
            ->whereBetween('schedules.work_date', [
                $scheduleWeekStart->toDateString(),
                $scheduleWeekEnd->toDateString(),
            ])
            ->orderBy('users.name')
            ->orderBy('schedules.work_date')
            ->select('schedules.*', 'users.name as employee_name', 'users.is_active as employee_is_active',
                'attendances.id as attendance_id',
                'schedules.shift_name_snapshot as shift_name', 'schedules.location_name_snapshot as location_name')
            ->get();
        $weeklyScheduleMap = $schedules->keyBy(fn ($schedule) => $schedule->user_id.'|'.$schedule->work_date);
        $corrections = DB::table('attendance_corrections')
            ->join('attendances', 'attendances.id', '=', 'attendance_corrections.attendance_id')
            ->join('schedules', 'schedules.id', '=', 'attendances.schedule_id')
            ->join('users', 'users.id', '=', 'schedules.user_id')
            ->leftJoin('users as reviewers', 'reviewers.id', '=', 'attendance_corrections.reviewed_by')
            ->orderByRaw("CASE WHEN attendance_corrections.status = 'pending' THEN 0 ELSE 1 END")
            ->orderByDesc('attendance_corrections.created_at')
            ->select('attendance_corrections.*', 'users.name as employee_name', 'reviewers.name as reviewer_name', 'schedules.work_date')
            ->limit(100)
            ->get();

        $weekInput = $request->validate(['week' => ['nullable', 'date']])['week'] ?? null;
        $sectionLaporan = in_array($section, ['lateness', 'attendance-recap', 'employee-recap', 'incomplete', 'reports'], true);
        if ($sectionLaporan && $weekInput) {
            $tanggalMinggu = Carbon::parse($weekInput, config('app.timezone'));
            $dari = $tanggalMinggu->copy()->startOfWeek(Carbon::MONDAY)->toDateString();
            $sampai = $tanggalMinggu->copy()->startOfWeek(Carbon::MONDAY)->addDays(5)->toDateString();
        } else {
            $defaultDari = $sectionLaporan
                ? $hariIni->copy()->startOfWeek(Carbon::MONDAY)->toDateString()
                : $hariIni->copy()->startOfMonth()->toDateString();
            $defaultSampai = $sectionLaporan
                ? $hariIni->copy()->startOfWeek(Carbon::MONDAY)->addDays(5)->toDateString()
                : $hariIni->toDateString();
            $dari = $request->query('from', $defaultDari);
            $sampai = $request->query('to', $defaultSampai);
        }
        $minggu = $weekInput ?? $dari;
        $reports = collect();
        if ($sectionLaporan || $section === 'dashboard') {
            $reports = DB::table('schedules')
                ->join('users', 'users.id', '=', 'schedules.user_id')
                ->join('shifts', 'shifts.id', '=', 'schedules.shift_id')
                ->leftJoin('attendances', 'attendances.schedule_id', '=', 'schedules.id')
                ->whereBetween('schedules.work_date', [$dari, $sampai])
                ->orderByDesc('schedules.work_date')
                ->select('schedules.*', 'users.name as employee_name', 'shifts.name as shift_name',
                    'attendances.clock_in_at', 'attendances.break_in_at', 'attendances.break_out_at', 'attendances.clock_out_at')
                ->get()
                ->map(function ($baris) {
                    $jadwalMasuk = Carbon::parse($baris->scheduled_start_at, config('app.timezone'));
                    $baris->late_minutes = $baris->clock_in_at
                        ? AttendanceCalculator::menitTerlambat(
                            $jadwalMasuk,
                            Carbon::parse($baris->clock_in_at, config('app.timezone')),
                            (int) $baris->late_grace_minutes_snapshot
                        )
                        : null;
                    $baris->net_minutes = $baris->clock_in_at && $baris->clock_out_at
                        ? AttendanceCalculator::menitKerjaBersih(
                            Carbon::parse($baris->clock_in_at, config('app.timezone')),
                            Carbon::parse($baris->clock_out_at, config('app.timezone')),
                            $baris->break_in_at ? Carbon::parse($baris->break_in_at, config('app.timezone')) : null,
                            $baris->break_out_at ? Carbon::parse($baris->break_out_at, config('app.timezone')) : null
                        )
                        : null;
                    $jadwalSelesai = Carbon::now(config('app.timezone'))->greaterThan(
                        Carbon::parse($baris->scheduled_end_at, config('app.timezone'))
                    );
                    $baris->exception = ! $jadwalSelesai ? null
                        : (! $baris->clock_in_at ? 'Belum Clock In'
                            : (! $baris->clock_out_at ? 'Clock Out belum ada'
                                : ($baris->break_in_at && ! $baris->break_out_at ? 'Istirahat belum selesai'
                                    : ($baris->break_start_time_snapshot && (! $baris->break_in_at || ! $baris->break_out_at) ? 'Istirahat tidak tercatat' : null))));

                    return $baris;
                });
        }
        $employeeReports = $section === 'employee-recap'
            ? $reports->groupBy('user_id')->map(function ($rows) {
                $first = $rows->first();
                $terlambat = $rows->filter(fn ($row) => $row->late_minutes !== null && $row->late_minutes > 0);
                $durasiTercatat = $rows->filter(fn ($row) => $row->net_minutes !== null);

                return (object) [
                    'employee_name' => $first->employee_name,
                    'scheduled_days' => $rows->count(),
                    'clocked_in_days' => $rows->filter(fn ($row) => $row->clock_in_at !== null)->count(),
                    'completed_days' => $rows->filter(fn ($row) => $row->clock_in_at !== null && $row->clock_out_at !== null)->count(),
                    'late_days' => $terlambat->count(),
                    'late_minutes' => $terlambat->sum('late_minutes'),
                    'net_minutes' => $durasiTercatat->sum('net_minutes'),
                ];
            })->sortBy('employee_name')->values()
            : collect();

        $stats = [
            'employees' => $employees->count(),
            'today_schedules' => DB::table('schedules')->whereDate('work_date', Carbon::today(config('app.timezone'))->toDateString())->count(),
            'pending_corrections' => DB::table('attendance_corrections')->where('status', 'pending')->count(),
            'exceptions' => $reports->filter(fn ($row) => $row->exception !== null)->count(),
        ];

        return view('hr.index', compact(
            'section', 'employees', 'shifts', 'quickScheduleShifts', 'locations', 'scheduleLocations', 'defaultScheduleLocationId',
            'scheduleWeekStart', 'scheduleWeekEnd', 'weekDays', 'weeklyScheduleMap', 'schedules', 'corrections',
            'reports', 'employeeReports', 'stats', 'dari', 'sampai', 'minggu'
        ));
    }

    /**
     * Membuat akun karyawan dengan peran terbatas.
     */
    public function storeEmployee(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'employee_code' => ['required', 'string', 'max:50', 'unique:users,employee_code'],
            'job_title' => ['required', 'in:Magang,PKL,Karyawan'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        DB::table('users')->insert([
            'name' => $data['name'],
            'email' => $data['email'],
            'employee_code' => $data['employee_code'],
            'job_title' => $data['job_title'],
            'role' => 'employee',
            'is_active' => true,
            'password' => bcrypt($data['password']),
            'face_descriptor' => null,
            'face_enrolled_at' => null,
            'face_consent_at' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Akun berhasil dibuat. Langkah berikutnya: atur jadwal dan lokasi kerja di menu Jadwal Shift.');
    }

    /**
     * Menghapus template wajah karyawan setelah persetujuan ditarik.
     */
    public function removeEmployeeFace(int $user): RedirectResponse
    {
        $pegawai = DB::table('users')->where('id', $user)->where('role', 'employee')->first();
        abort_unless($pegawai, 404);

        DB::table('users')->where('id', $pegawai->id)->update([
            'face_descriptor' => null,
            'face_enrolled_at' => null,
            'face_consent_at' => null,
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Template wajah dihapus. Karyawan perlu mendaftar ulang sebelum melakukan absensi.');
    }

    /**
     * Menghapus akun karyawan beserta seluruh jadwal, absensi, dan koreksinya.
     */
    public function destroyEmployee(int $user): RedirectResponse
    {
        $pegawai = DB::table('users')->where('id', $user)->where('role', 'employee')->first();
        abort_unless($pegawai, 404);

        DB::transaction(function () use ($pegawai) {
            $scheduleIds = DB::table('schedules')->where('user_id', $pegawai->id)->pluck('id');
            DB::table('attendance_corrections')->where('requested_by', $pegawai->id)->delete();

            if ($scheduleIds->isNotEmpty()) {
                $attendanceIds = DB::table('attendances')->whereIn('schedule_id', $scheduleIds)->pluck('id');
                if ($attendanceIds->isNotEmpty()) {
                    DB::table('attendance_corrections')->whereIn('attendance_id', $attendanceIds)->delete();
                }
                DB::table('schedules')->whereIn('id', $scheduleIds)->delete();
            }

            DB::table('personal_access_tokens')
                ->where('tokenable_type', \App\Models\User::class)
                ->where('tokenable_id', $pegawai->id)
                ->delete();
            DB::table('password_reset_tokens')->where('email', $pegawai->email)->delete();
            DB::table('users')->where('id', $pegawai->id)->delete();
        });
        if (! Storage::disk('local')->deleteDirectory('attendance/'.$pegawai->id)) {
            logger()->warning('Unable to remove private attendance photos for a deleted employee.', [
                'employee_id' => $pegawai->id,
            ]);
        }

        return back()->with('success', 'Karyawan dan seluruh jadwal, absensi, koreksi, serta data wajah terkait berhasil dihapus permanen.');
    }

    /**
     * Mengubah status aktif karyawan tanpa menghapus histori absensinya.
     */
    public function toggleEmployee(Request $request, int $user): RedirectResponse
    {
        $pegawai = DB::table('users')->where('id', $user)->where('role', 'employee')->first();
        abort_unless($pegawai, 404);
        DB::table('users')->where('id', $user)->update(['is_active' => ! $pegawai->is_active, 'updated_at' => now()]);

        return back()->with('success', 'Status karyawan berhasil diperbarui.');
    }

    /**
     * Menghapus lokasi dari pengaturan tanpa menghilangkan snapshot jadwal historis.
     */
    public function destroyLocation(int $location): RedirectResponse
    {
        $result = DB::transaction(function () use ($location) {
            $lokasi = DB::table('work_locations')->where('id', $location)->whereNull('deleted_at')->lockForUpdate()->first();
            abort_unless($lokasi, 404);

            if (DB::table('schedules')->where('work_location_id', $location)->exists()) {
                DB::table('work_locations')->where('id', $location)->update([
                    'is_active' => false,
                    'deleted_at' => now(),
                    'updated_at' => now(),
                ]);

                return 'Lokasi dihapus dari pengaturan. Data jadwal dan riwayat lama tetap dipertahankan.';
            }

            DB::table('work_locations')->where('id', $location)->delete();

            return 'Lokasi kantor berhasil dihapus permanen.';
        });

        return back()->with('success', $result);
    }

    /**
     * Mengaktifkan kembali lokasi kantor yang diarsipkan.
     */
    public function toggleLocation(int $location): RedirectResponse
    {
        $lokasi = DB::table('work_locations')->where('id', $location)->whereNull('deleted_at')->first();
        abort_unless($lokasi, 404);

        if (! $lokasi->is_active && $lokasi->radius_meters > self::MAX_LOCATION_RADIUS_METERS) {
            return back()->withErrors(['location' => 'Ubah radius lokasi menjadi maksimal 50 meter sebelum mengaktifkannya kembali.']);
        }

        DB::table('work_locations')->where('id', $location)->update([
            'is_active' => ! $lokasi->is_active,
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Status lokasi kantor berhasil diperbarui.');
    }

    /**
     * Menghapus shift yang belum dipakai atau mengarsipkan shift yang masih memiliki jadwal.
     */
    public function destroyShift(int $shift): RedirectResponse
    {
        $dataShift = DB::table('shifts')->where('id', $shift)->first();
        abort_unless($dataShift, 404);

        $dipakai = DB::table('schedules')->where('shift_id', $shift)->exists();
        if ($dipakai) {
            DB::table('shifts')->where('id', $shift)->update(['is_active' => false, 'updated_at' => now()]);

            return back()->with('success', 'Shift diarsipkan karena masih digunakan jadwal. Histori tetap dipertahankan.');
        }

        DB::table('shifts')->where('id', $shift)->delete();

        return back()->with('success', 'Shift berhasil dihapus permanen.');
    }

    /**
     * Mengaktifkan kembali shift yang diarsipkan.
     */
    public function toggleShift(int $shift): RedirectResponse
    {
        $dataShift = DB::table('shifts')->where('id', $shift)->first();
        abort_unless($dataShift, 404);
        DB::table('shifts')->where('id', $shift)->update([
            'is_active' => ! $dataShift->is_active,
            'updated_at' => now(),
        ]);

        return back()->with('success', 'Status shift berhasil diperbarui.');
    }

    /**
     * Menyimpan shift; konfigurasi shift memengaruhi jadwal baru, bukan histori.
     */
    public function storeShift(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', 'unique:shifts,name'],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'break_start_time' => ['nullable', 'date_format:H:i'],
            'break_end_time' => ['nullable', 'date_format:H:i'],
            'break_minutes' => ['required', 'integer', 'min:0', 'max:300'],
            'late_grace_minutes' => ['required', 'integer', 'min:0', 'max:240'],
        ]);
        if (($data['break_start_time'] ?? null) && ! ($data['break_end_time'] ?? null)) {
            return back()->withErrors(['break_end_time' => 'Jam selesai istirahat wajib diisi jika jam mulai diisi.']);
        }

        DB::table('shifts')->insert($data + ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Shift baru berhasil ditambahkan.');
    }

    /**
     * Memperbarui shift untuk pengaturan jadwal berikutnya.
     */
    public function updateShift(Request $request, int $shift): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('shifts', 'name')->ignore($shift)],
            'start_time' => ['required', 'date_format:H:i'],
            'end_time' => ['required', 'date_format:H:i'],
            'break_start_time' => ['nullable', 'date_format:H:i'],
            'break_end_time' => ['nullable', 'date_format:H:i'],
            'break_minutes' => ['required', 'integer', 'min:0', 'max:300'],
            'late_grace_minutes' => ['required', 'integer', 'min:0', 'max:240'],
        ]);
        abort_unless(DB::table('shifts')->where('id', $shift)->exists(), 404);
        DB::table('shifts')->where('id', $shift)->update($data + ['updated_at' => now()]);

        return back()->with('success', 'Pengaturan shift berhasil disimpan.');
    }

    /**
     * Menambah lokasi dengan titik koordinat dan radius geofence.
     */
    public function storeLocation(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required', 'integer', 'min:10', 'max:'.self::MAX_LOCATION_RADIUS_METERS],
        ]);
        DB::table('work_locations')->insert($data + ['is_active' => true, 'created_at' => now(), 'updated_at' => now()]);

        return back()->with('success', 'Lokasi kerja berhasil ditambahkan.');
    }

    /**
     * Memperbarui koordinat, alamat, dan radius lokasi.
     */
    public function updateLocation(Request $request, int $location): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'address' => ['nullable', 'string', 'max:500'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'radius_meters' => ['required', 'integer', 'min:10', 'max:'.self::MAX_LOCATION_RADIUS_METERS],
        ]);
        abort_unless(DB::table('work_locations')->where('id', $location)->whereNull('deleted_at')->exists(), 404);
        DB::table('work_locations')->where('id', $location)->update($data + ['updated_at' => now()]);

        return back()->with('success', 'Pengaturan lokasi berhasil disimpan.');
    }

    /**
     * Menjadwalkan seorang karyawan; waktu jadwal disimpan sebagai snapshot.
     */
    public function storeSchedule(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'work_location_id' => ['required', 'integer', 'exists:work_locations,id'],
            'work_date' => ['required', 'date'],
            'schedule_week' => ['nullable', 'date'],
        ]);

        if (! empty($data['schedule_week'])) {
            $weekStart = Carbon::parse($data['schedule_week'], config('app.timezone'))->startOfWeek(Carbon::MONDAY);
            $workDate = Carbon::parse($data['work_date'], config('app.timezone'));
            $weekEnd = $weekStart->copy()->addDays(5)->endOfDay();
            if ($workDate->isSunday() || $workDate->lessThan($weekStart) || $workDate->greaterThan($weekEnd)) {
                throw ValidationException::withMessages([
                    'work_date' => 'Tanggal kerja harus Senin sampai Sabtu dalam minggu yang sedang dipilih.',
                ]);
            }
        } elseif (Carbon::parse($data['work_date'], config('app.timezone'))->isSunday()) {
            throw ValidationException::withMessages([
                'work_date' => 'Jadwal kerja hanya dapat diatur Senin sampai Sabtu.',
            ]);
        }

        if (! DB::table('users')->where('id', $data['user_id'])->where('role', 'employee')->where('is_active', true)->exists()) {
            return back()->withErrors(['user_id' => 'Pilih akun karyawan yang aktif.']);
        }

        $shift = DB::table('shifts')->where('id', $data['shift_id'])->where('is_active', true)->first();
        $lokasi = DB::table('work_locations')->where('id', $data['work_location_id'])
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->first();
        if (! $shift) {
            return back()->withErrors(['shift_id' => 'Pilih shift yang aktif.']);
        }
        if (! $lokasi) {
            return back()->withErrors(['work_location_id' => 'Pilih lokasi kerja yang aktif.']);
        }

        if ($lokasi->radius_meters > self::MAX_LOCATION_RADIUS_METERS) {
            return back()->withErrors(['work_location_id' => 'Atur radius lokasi menjadi maksimal 50 meter sebelum membuat jadwal baru.']);
        }

        [$mulai, $selesai] = AttendanceCalculator::shiftDateTimes(
            $data['work_date'], $shift->start_time, $shift->end_time, config('app.timezone')
        );

        $jadwalGanda = DB::table('schedules')
            ->where('user_id', $data['user_id'])
            ->whereDate('work_date', $data['work_date'])
            ->exists();
        if ($jadwalGanda) {
            return back()->withErrors(['work_date' => 'Karyawan sudah memiliki jadwal pada tanggal tersebut.']);
        }

        DB::table('schedules')->insert([
            'user_id' => $data['user_id'],
            'shift_id' => $shift->id,
            'work_location_id' => $data['work_location_id'],
            'work_date' => $data['work_date'],
            'shift_name_snapshot' => $shift->name,
            'location_name_snapshot' => $lokasi->name,
            'latitude_snapshot' => $lokasi->latitude,
            'longitude_snapshot' => $lokasi->longitude,
            'radius_meters_snapshot' => $lokasi->radius_meters,
            'scheduled_start_at' => $mulai,
            'scheduled_end_at' => $selesai,
            'break_start_time_snapshot' => $shift->break_start_time,
            'break_end_time_snapshot' => $shift->break_end_time,
            'break_minutes_snapshot' => $shift->break_minutes,
            'late_grace_minutes_snapshot' => $shift->late_grace_minutes,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return redirect()->route('hr.home', ['section' => 'schedules', 'schedule_week' => $data['work_date']])
            ->with('success', 'Jadwal berhasil ditambahkan ke minggu yang dipilih.');
    }

    /**
     * Memperbarui jadwal hanya sebelum absensi dibuat agar histori tidak tertimpa.
     */
    public function updateSchedule(Request $request, int $schedule): RedirectResponse
    {
        $data = $request->validate([
            'user_id' => ['required', 'integer', 'exists:users,id'],
            'shift_id' => ['required', 'integer', 'exists:shifts,id'],
            'work_location_id' => ['required', 'integer', 'exists:work_locations,id'],
            'work_date' => ['required', 'date'],
        ]);
        if (Carbon::parse($data['work_date'], config('app.timezone'))->isSunday()) {
            throw ValidationException::withMessages([
                'work_date' => 'Jadwal kerja hanya dapat diatur Senin sampai Sabtu.',
            ]);
        }

        $pegawaiAktif = DB::table('users')
            ->where('id', $data['user_id'])
            ->where('role', 'employee')
            ->where('is_active', true)
            ->exists();
        $shift = DB::table('shifts')->where('id', $data['shift_id'])->where('is_active', true)->first();
        $lokasi = DB::table('work_locations')
            ->where('id', $data['work_location_id'])
            ->where('is_active', true)
            ->whereNull('deleted_at')
            ->first();

        if (! $pegawaiAktif || ! $shift) {
            return back()->withErrors(['schedule' => 'Pilih karyawan, shift, dan lokasi yang aktif.']);
        }
        if (! $lokasi) {
            if (DB::table('attendances')->where('schedule_id', $schedule)->exists()) {
                return back()->withErrors(['schedule' => 'Jadwal tidak dapat diubah karena rekaman absensi atau koreksi sudah ada.']);
            }

            return back()->withErrors(['work_location_id' => 'Pilih lokasi kerja yang aktif.']);
        }

        if ($lokasi->radius_meters > self::MAX_LOCATION_RADIUS_METERS) {
            return back()->withErrors(['work_location_id' => 'Atur radius lokasi menjadi maksimal 50 meter sebelum memperbarui jadwal.']);
        }

        [$mulai, $selesai] = AttendanceCalculator::shiftDateTimes(
            $data['work_date'],
            $shift->start_time,
            $shift->end_time,
            config('app.timezone')
        );

        $jadwalBerubah = DB::transaction(function () use ($data, $schedule, $shift, $lokasi, $mulai, $selesai) {
            $jadwal = DB::table('schedules')->where('id', $schedule)->lockForUpdate()->first();
            abort_unless($jadwal, 404);

            if (DB::table('attendances')->where('schedule_id', $schedule)->exists()) {
                throw ValidationException::withMessages([
                    'schedule' => 'Jadwal tidak dapat diubah karena rekaman absensi atau koreksi sudah ada.',
                ]);
            }

            $jadwalGanda = DB::table('schedules')
                ->where('user_id', $data['user_id'])
                ->whereDate('work_date', $data['work_date'])
                ->where('id', '!=', $schedule)
                ->exists();
            if ($jadwalGanda) {
                throw ValidationException::withMessages([
                    'work_date' => 'Karyawan sudah memiliki jadwal lain pada tanggal tersebut.',
                ]);
            }

            $jadwalBerubah = (int) $jadwal->user_id !== (int) $data['user_id']
                || (int) $jadwal->shift_id !== (int) $shift->id
                || (int) $jadwal->work_location_id !== (int) $lokasi->id
                || Carbon::parse($jadwal->work_date)->toDateString() !== $data['work_date'];
            $pembaruan = [
                'user_id' => $data['user_id'],
                'shift_id' => $shift->id,
                'work_location_id' => $lokasi->id,
                'work_date' => $data['work_date'],
                'shift_name_snapshot' => $shift->name,
                'location_name_snapshot' => $lokasi->name,
                'latitude_snapshot' => $lokasi->latitude,
                'longitude_snapshot' => $lokasi->longitude,
                'radius_meters_snapshot' => $lokasi->radius_meters,
                'scheduled_start_at' => $mulai,
                'scheduled_end_at' => $selesai,
                'break_start_time_snapshot' => $shift->break_start_time,
                'break_end_time_snapshot' => $shift->break_end_time,
                'break_minutes_snapshot' => $shift->break_minutes,
                'late_grace_minutes_snapshot' => $shift->late_grace_minutes,
                'updated_at' => now(),
            ];
            if ($jadwalBerubah) {
                $pembaruan['schedule_change_notice_at'] = now();
            }
            DB::table('schedules')->where('id', $schedule)->update($pembaruan);

            return $jadwalBerubah;
        });

        return redirect()->route('hr.home', ['section' => 'schedules', 'schedule_week' => $data['work_date']])
            ->with('success', $jadwalBerubah
                ? 'Ada pembaruan jadwal. Jadwal karyawan untuk tanggal tersebut berhasil diperbarui.'
                : 'Tidak ada perubahan pada jadwal karyawan tersebut.');
    }

    /**
     * Menghapus jadwal beserta absensi dan koreksi yang terkait.
     */
    public function destroySchedule(int $schedule): RedirectResponse
    {
        $jadwal = DB::table('schedules')->where('id', $schedule)->first(['id', 'user_id']);
        abort_unless($jadwal, 404);

        DB::transaction(function () use ($schedule) {
            $attendanceId = DB::table('attendances')->where('schedule_id', $schedule)->value('id');
            if ($attendanceId) {
                DB::table('attendance_corrections')->where('attendance_id', $attendanceId)->delete();
            }
            DB::table('schedules')->where('id', $schedule)->delete();
        });
        if (! Storage::disk('local')->deleteDirectory('attendance/'.$jadwal->user_id.'/'.$schedule)) {
            logger()->warning('Unable to remove private attendance photos for a deleted schedule.', [
                'schedule_id' => $schedule,
            ]);
        }

        return back()->with('success', 'Jadwal beserta absensi dan koreksi terkait berhasil dihapus permanen.');
    }

    /**
     * Menghapus satu pengajuan koreksi tanpa mengubah waktu absensi yang sudah tersimpan.
     */
    public function destroyCorrection(int $correction): RedirectResponse
    {
        $pengajuan = DB::table('attendance_corrections')->where('id', $correction)->first();
        abort_unless($pengajuan, 404);

        DB::table('attendance_corrections')->where('id', $correction)->delete();

        return back()->with('success', 'Pengajuan koreksi dihapus. Waktu absensi yang sudah disetujui tidak berubah.');
    }

    /**
     * Menyetujui atau menolak koreksi dan menyimpan jejak pemeriksaannya.
     */
    public function decideCorrection(Request $request, int $correction): RedirectResponse
    {
        $data = $request->validate([
            'decision' => ['required', 'in:approved,rejected'],
            'review_note' => ['nullable', 'string', 'max:1000'],
        ]);

        DB::transaction(function () use ($data, $correction) {
            $pengajuan = DB::table('attendance_corrections')->where('id', $correction)->lockForUpdate()->first();
            abort_unless($pengajuan && $pengajuan->status === 'pending', 404, 'Pengajuan tidak ditemukan atau sudah diproses.');
            $absensi = DB::table('attendances')->where('id', $pengajuan->attendance_id)->lockForUpdate()->first();
            abort_unless($absensi, 404);

            if ($data['decision'] === 'approved') {
                $waktuBaru = Carbon::parse($pengajuan->requested_value, config('app.timezone'));
                $urutan = ['clock_in_at', 'break_in_at', 'break_out_at', 'clock_out_at'];
                $waktuAktual = [];
                foreach ($urutan as $field) {
                    $waktuAktual[$field] = $absensi->{$field}
                    ? Carbon::parse($absensi->{$field}, config('app.timezone'))
                    : null;
                }
                $waktuAktual[$pengajuan->field] = $waktuBaru;

                if ($pengajuan->field === 'clock_out_at' && ! $waktuAktual['clock_in_at']) {
                    throw ValidationException::withMessages([
                        'decision' => 'Clock Out tidak dapat disetujui sebelum Clock In tercatat.',
                    ]);
                }
                if ($pengajuan->field === 'break_out_at' && ! $waktuAktual['break_in_at']) {
                    throw ValidationException::withMessages([
                        'decision' => 'Break Out tidak dapat disetujui sebelum Break In tercatat.',
                    ]);
                }
                if ($pengajuan->field === 'break_in_at' && ! $waktuAktual['clock_in_at']) {
                    throw ValidationException::withMessages([
                        'decision' => 'Setujui koreksi Clock In terlebih dahulu sebelum menyetujui Break In.',
                    ]);
                }
                $waktuSebelumnya = null;
                foreach ($urutan as $field) {
                    if ($waktuAktual[$field]) {
                        if ($waktuSebelumnya && $waktuSebelumnya->greaterThan($waktuAktual[$field])) {
                            throw ValidationException::withMessages([
                                'decision' => 'Waktu koreksi membuat urutan absensi tidak valid.',
                            ]);
                        }
                        $waktuSebelumnya = $waktuAktual[$field];
                    }
                }
                DB::table('attendances')->where('id', $absensi->id)->update([
                    $pengajuan->field => $waktuBaru,
                    'updated_at' => now(),
                ]);
            }

            DB::table('attendance_corrections')->where('id', $pengajuan->id)->update([
                'status' => $data['decision'],
                'reviewed_by' => auth()->id(),
                'reviewed_at' => now(),
                'review_note' => $data['review_note'] ?? null,
                'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Keputusan koreksi berhasil disimpan pada audit trail.');
    }

    /**
     * Mengunduh rekap yang sama dengan filter laporan yang sedang dipilih.
     */
    public function exportReport(Request $request)
    {
        $data = $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after_or_equal:from'],
        ]);
        $rows = DB::table('schedules')
            ->join('users', 'users.id', '=', 'schedules.user_id')
            ->leftJoin('attendances', 'attendances.schedule_id', '=', 'schedules.id')
            ->whereBetween('schedules.work_date', [$data['from'], $data['to']])
            ->orderBy('schedules.work_date')
            ->select('schedules.work_date', 'schedules.scheduled_start_at', 'schedules.scheduled_end_at', 'schedules.late_grace_minutes_snapshot',
                'schedules.break_start_time_snapshot', 'users.name', 'schedules.shift_name_snapshot',
                'attendances.clock_in_at', 'attendances.break_in_at', 'attendances.break_out_at', 'attendances.clock_out_at')
            ->get();

        return response()->streamDownload(function () use ($rows) {
            $output = fopen('php://output', 'w');
            fputcsv($output, ['Tanggal', 'Karyawan', 'Shift', 'Clock In', 'Break In', 'Break Out', 'Clock Out', 'Terlambat (menit)', 'Kerja Bersih (menit)', 'Exception']);
            foreach ($rows as $row) {
                $masukJadwal = Carbon::parse($row->scheduled_start_at, config('app.timezone'));
                $terlambat = $row->clock_in_at
                    ? AttendanceCalculator::menitTerlambat(
                        $masukJadwal,
                        Carbon::parse($row->clock_in_at, config('app.timezone')),
                        (int) $row->late_grace_minutes_snapshot
                    )
                    : '';
                $durasi = $row->clock_in_at && $row->clock_out_at
                    ? AttendanceCalculator::menitKerjaBersih(
                        Carbon::parse($row->clock_in_at, config('app.timezone')),
                        Carbon::parse($row->clock_out_at, config('app.timezone')),
                        $row->break_in_at ? Carbon::parse($row->break_in_at, config('app.timezone')) : null,
                        $row->break_out_at ? Carbon::parse($row->break_out_at, config('app.timezone')) : null
                    )
                    : '';
                $jadwalSelesai = Carbon::now(config('app.timezone'))->greaterThan(
                    Carbon::parse($row->scheduled_end_at, config('app.timezone'))
                );
                $exception = ! $jadwalSelesai ? ''
                    : (! $row->clock_in_at ? 'Belum Clock In'
                        : (! $row->clock_out_at ? 'Clock Out belum ada'
                            : ($row->break_in_at && ! $row->break_out_at ? 'Istirahat belum selesai'
                                : ($row->break_start_time_snapshot && (! $row->break_in_at || ! $row->break_out_at) ? 'Istirahat tidak tercatat' : ''))));
                fputcsv($output, [
                    $row->work_date, $row->name, $row->shift_name_snapshot,
                    $row->clock_in_at, $row->break_in_at, $row->break_out_at, $row->clock_out_at,
                    $terlambat, $durasi, $exception,
                ]);
            }
            fclose($output);
        }, 'rekap-absensi.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
