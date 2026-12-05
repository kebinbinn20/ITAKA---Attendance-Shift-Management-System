<?php

namespace App\Http\Controllers;

use App\Services\FaceRecognitionService;
use App\Support\AttendanceWindow;
use App\Support\FaceMatcher;
use Carbon\Carbon;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class AttendanceController extends Controller
{
    /**
     * Menampilkan absensi, riwayat, dan pengajuan milik karyawan aktif.
     */
    public function index(): View
    {
        $pengguna = auth()->user();
        $faceEnrolled = $pengguna->face_enrolled_at !== null;
        $zona = config('app.timezone');
        $hariIni = Carbon::today($zona)->toDateString();

        $jadwalHariIni = DB::table('schedules')
            ->where('schedules.user_id', $pengguna->id)
            ->whereDate('schedules.work_date', $hariIni)
            ->select('schedules.*', 'schedules.shift_name_snapshot as shift_name',
                'schedules.location_name_snapshot as location_name', 'schedules.latitude_snapshot as latitude',
                'schedules.longitude_snapshot as longitude', 'schedules.radius_meters_snapshot as radius_meters')
            ->first();

        $jadwalAktif = DB::table('schedules')
            ->join('attendances', 'attendances.schedule_id', '=', 'schedules.id')
            ->where('schedules.user_id', $pengguna->id)
            ->whereBetween('schedules.work_date', [Carbon::yesterday($zona)->toDateString(), $hariIni])
            ->whereNotNull('attendances.clock_in_at')
            ->whereNull('attendances.clock_out_at')
            ->select('schedules.*', 'schedules.shift_name_snapshot as shift_name',
                'schedules.location_name_snapshot as location_name', 'schedules.latitude_snapshot as latitude',
                'schedules.longitude_snapshot as longitude', 'schedules.radius_meters_snapshot as radius_meters')
            ->orderByDesc('attendances.clock_in_at')
            ->first();

        $absensiAktif = $jadwalAktif
            ? DB::table('attendances')->where('schedule_id', $jadwalAktif->id)->first()
            : ($jadwalHariIni ? DB::table('attendances')->where('schedule_id', $jadwalHariIni->id)->first() : null);

        $jadwalDiperbarui = DB::table('schedules')
            ->where('user_id', $pengguna->id)
            ->whereBetween('work_date', [$hariIni, Carbon::parse($hariIni, $zona)->addDays(7)->toDateString()])
            ->whereNotNull('schedule_change_notice_at')
            ->orderBy('work_date')
            ->get(['work_date', 'shift_name_snapshot', 'scheduled_start_at', 'schedule_change_notice_at']);

        $sekarang = Carbon::now($zona);
        $jamMasuk = $jadwalHariIni ? Carbon::parse($jadwalHariIni->scheduled_start_at, $zona) : null;
        $jamPulangHariIni = $jadwalHariIni ? Carbon::parse($jadwalHariIni->scheduled_end_at, $zona) : null;
        $jamIstirahatMasuk = $jadwalAktif
            ? AttendanceWindow::scheduledBreakAt($jadwalAktif, 'break_start_time_snapshot', $zona)
            : null;
        $jamIstirahatKeluar = $jadwalAktif
            ? AttendanceWindow::scheduledBreakAt($jadwalAktif, 'break_end_time_snapshot', $zona)
            : null;
        $jamPulangAktif = $jadwalAktif ? Carbon::parse($jadwalAktif->scheduled_end_at, $zona) : null;
        $attendanceAvailability = [
            'clock-in' => $jadwalAktif
                ? ['available' => false, 'message' => 'Selesaikan shift aktif terlebih dahulu.']
                : $this->windowAvailability(
                    $sekarang,
                    $jamMasuk?->copy()->subMinutes(AttendanceWindow::CLOCK_IN_EARLY_MINUTES),
                    $jamPulangHariIni,
                    'Sesi absensi belum dibuka. Jadwal shift belum tersedia.',
                    'Sesi absensi untuk Clock In sudah ditutup. Hubungi HR jika perlu koreksi.',
                    true
                ),
            'break-in' => $jadwalAktif
                ? $this->windowAvailability(
                    $sekarang,
                    $jamIstirahatMasuk?->copy()->subMinutes(AttendanceWindow::BREAK_TOLERANCE_MINUTES),
                    $jamIstirahatMasuk?->copy()->addMinutes(AttendanceWindow::BREAK_TOLERANCE_MINUTES),
                    'Sesi absensi belum dibuka. Jadwal istirahat belum diatur; hubungi HR.',
                    'Sesi absensi untuk Break In sudah ditutup. Ajukan koreksi jika terlewat.'
                )
                : ['available' => false, 'message' => 'Sesi absensi belum dibuka. Lakukan Clock In terlebih dahulu.'],
            'break-out' => $jadwalAktif
                ? $this->windowAvailability(
                    $sekarang,
                    $jamIstirahatKeluar?->copy()->subMinutes(AttendanceWindow::BREAK_TOLERANCE_MINUTES),
                    $jamIstirahatKeluar?->copy()->addMinutes(AttendanceWindow::BREAK_TOLERANCE_MINUTES),
                    'Sesi absensi belum dibuka. Jadwal istirahat belum diatur; hubungi HR.',
                    'Sesi absensi untuk Break Out sudah ditutup. Ajukan koreksi jika terlewat.'
                )
                : ['available' => false, 'message' => 'Sesi absensi belum dibuka. Lakukan Clock In dan Break In terlebih dahulu.'],
            'clock-out' => $jadwalAktif
                ? $this->windowAvailability(
                    $sekarang,
                    $jamPulangAktif,
                    null,
                    'Jadwal Clock Out belum tersedia.',
                    ''
                )
                : ['available' => false, 'message' => 'Sesi absensi belum dibuka. Lakukan Clock In terlebih dahulu.'],
        ];

        return view('employee.home', compact(
            'jadwalHariIni',
            'jadwalAktif',
            'absensiAktif',
            'faceEnrolled',
            'attendanceAvailability',
            'jadwalDiperbarui'
        ));
    }

    /**
     * Menampilkan riwayat absensi karyawan pada halaman tersendiri.
     */
    public function history(): View
    {
        $riwayat = $this->attendanceHistory(auth()->id());

        return view('employee.history', compact('riwayat'));
    }

    /**
     * Menampilkan formulir dan status koreksi absensi karyawan.
     */
    public function corrections(): View
    {
        $userId = auth()->id();
        $riwayat = $this->attendanceHistory($userId);
        $koreksi = DB::table('attendance_corrections')
            ->join('attendances', 'attendances.id', '=', 'attendance_corrections.attendance_id')
            ->join('schedules', 'schedules.id', '=', 'attendances.schedule_id')
            ->leftJoin('users as reviewers', 'reviewers.id', '=', 'attendance_corrections.reviewed_by')
            ->where('attendance_corrections.requested_by', $userId)
            ->orderByDesc('attendance_corrections.created_at')
            ->limit(10)
            ->select('attendance_corrections.*', 'schedules.work_date', 'reviewers.name as reviewer_name')
            ->get();

        return view('employee.corrections', compact('riwayat', 'koreksi'));
    }

    private function attendanceHistory(int $userId): Collection
    {
        return DB::table('schedules')
            ->leftJoin('attendances', 'attendances.schedule_id', '=', 'schedules.id')
            ->where('schedules.user_id', $userId)
            ->orderByDesc('schedules.work_date')
            ->limit(20)
            ->select('schedules.*', 'schedules.shift_name_snapshot as shift_name',
                'attendances.id as attendance_id',
                'attendances.clock_in_at', 'attendances.clock_in_latitude', 'attendances.clock_in_longitude',
                'attendances.clock_in_photo_path',
                'attendances.break_in_at', 'attendances.break_in_latitude', 'attendances.break_in_longitude',
                'attendances.break_in_photo_path',
                'attendances.break_out_at', 'attendances.break_out_latitude', 'attendances.break_out_longitude',
                'attendances.break_out_photo_path',
                'attendances.clock_out_at', 'attendances.clock_out_latitude', 'attendances.clock_out_longitude',
                'attendances.clock_out_photo_path')
            ->get();
    }

    /**
     * Menyajikan foto absensi hanya kepada karyawan pemilik jadwal.
     */
    public function photo(int $attendance, string $step): BinaryFileResponse
    {
        $photoColumn = [
            'clock-in' => 'clock_in_photo_path',
            'break-in' => 'break_in_photo_path',
            'break-out' => 'break_out_photo_path',
            'clock-out' => 'clock_out_photo_path',
        ][$step] ?? null;

        abort_unless($photoColumn, 404);

        $path = DB::table('attendances')
            ->join('schedules', 'schedules.id', '=', 'attendances.schedule_id')
            ->where('attendances.id', $attendance)
            ->where('schedules.user_id', auth()->id())
            ->value('attendances.'.$photoColumn);

        abort_unless(is_string($path) && str_starts_with($path, 'attendance/'), 404);
        abort_unless(Storage::disk('local')->exists($path), 404);

        return response()->file(Storage::disk('local')->path($path), [
            'Content-Type' => 'image/jpeg',
            'Cache-Control' => 'private, no-store, max-age=0',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Menyimpan template wajah yang didaftarkan karyawan dari perangkatnya sendiri.
     */
    public function enrollFace(Request $request, FaceRecognitionService $faceRecognition): RedirectResponse
    {
        $data = $request->validate([
            'face_image' => ['required', 'string', 'max:5000000', 'regex:/\Adata:image\/jpeg;base64,[A-Za-z0-9+\/=]+\z/'],
            'biometric_consent' => ['accepted'],
        ]);
        $pengguna = auth()->user();
        if ($pengguna->face_enrolled_at !== null) {
            throw ValidationException::withMessages([
                'face_image' => 'Wajah sudah terdaftar. Hubungi HR jika perlu mendaftar ulang.',
            ]);
        }

        $descriptor = $faceRecognition->descriptor($data['face_image']);
        $sekarang = Carbon::now(config('app.timezone'));
        $updated = DB::table('users')
            ->where('id', $pengguna->id)
            ->whereNull('face_enrolled_at')
            ->update([
                'face_descriptor' => Crypt::encryptString(json_encode($descriptor, JSON_THROW_ON_ERROR)),
                'face_enrolled_at' => $sekarang,
                'face_consent_at' => $sekarang,
                'updated_at' => $sekarang,
            ]);

        if (! $updated) {
            throw ValidationException::withMessages([
                'face_image' => 'Wajah sudah terdaftar. Muat ulang halaman untuk melanjutkan.',
            ]);
        }

        return back()->with('success', 'Wajah berhasil didaftarkan. Anda sekarang dapat melakukan absensi.');
    }

    /**
     * Mencatat satu langkah state machine secara atomik agar aksi ganda ditolak.
     */
    public function action(Request $request, string $action, FaceRecognitionService $faceRecognition): RedirectResponse
    {
        if (! in_array($action, ['clock-in', 'break-in', 'break-out', 'clock-out'], true)) {
            abort(404);
        }

        $zona = config('app.timezone');
        $sekarang = Carbon::now($zona);
        $hariIni = $sekarang->toDateString();

        $data = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'face_image' => ['required', 'string', 'max:5000000', 'regex:/\Adata:image\/jpeg;base64,[A-Za-z0-9+\/=]+\z/'],
            'attendance_photo' => ['nullable', 'string', 'max:5000000', 'regex:/\Adata:image\/jpeg;base64,[A-Za-z0-9+\/=]+\z/'],
        ]);
        $faceDescriptor = auth()->user()->face_descriptor;
        if (! $faceDescriptor) {
            throw ValidationException::withMessages([
                'face_image' => 'Wajah Anda belum didaftarkan. Daftarkan melalui halaman absensi sebelum melanjutkan.',
            ]);
        }

        try {
            $reference = json_decode(Crypt::decryptString($faceDescriptor), true, 512, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException $exception) {
            throw ValidationException::withMessages([
                'face_image' => 'Data wajah karyawan tidak dapat dibaca. Hubungi HR untuk mendaftarkan ulang.',
            ]);
        }
        $candidate = $faceRecognition->descriptor($data['face_image']);
        if (! FaceMatcher::matches($candidate, $reference, config('face.match_threshold'))) {
            throw ValidationException::withMessages([
                'face_image' => 'Wajah tidak cocok dengan data karyawan. Pastikan wajah terlihat jelas dan coba lagi.',
            ]);
        }
        $photoBytes = $this->decodeAttendancePhoto($data['attendance_photo'] ?? $data['face_image']);

        $storedPhotoPath = null;
        try {
            DB::transaction(function () use ($action, $sekarang, $hariIni, $zona, $data, $photoBytes, &$storedPhotoPath) {
                if ($action === 'clock-in') {
                    $jadwal = DB::table('schedules')
                        ->where('schedules.user_id', auth()->id())
                        ->whereDate('schedules.work_date', $hariIni)
                        ->select('schedules.*', 'schedules.latitude_snapshot as latitude',
                            'schedules.longitude_snapshot as longitude', 'schedules.radius_meters_snapshot as radius_meters')
                        ->lockForUpdate()
                        ->first();

                    if (! $jadwal) {
                        abort(422, 'Tidak ada jadwal kerja untuk hari ini.');
                    }

                    $sudahAda = DB::table('attendances')->where('schedule_id', $jadwal->id)->lockForUpdate()->first();
                    if ($sudahAda) {
                        abort(422, 'Clock In sudah tercatat untuk jadwal ini.');
                    }

                    $adaShiftAktif = DB::table('attendances')
                        ->join('schedules', 'schedules.id', '=', 'attendances.schedule_id')
                        ->where('schedules.user_id', auth()->id())
                        ->whereNotNull('attendances.clock_in_at')
                        ->whereNull('attendances.clock_out_at')
                        ->lockForUpdate()
                        ->exists();
                    if ($adaShiftAktif) {
                        abort(422, 'Selesaikan shift yang sedang berjalan sebelum Clock In pada jadwal lain.');
                    }
                    if (! AttendanceWindow::clockInIsOpen(
                        $sekarang,
                        Carbon::parse($jadwal->scheduled_start_at, $zona),
                        Carbon::parse($jadwal->scheduled_end_at, $zona)
                    )) {
                        abort(422, 'Sesi absensi belum dibuka atau sudah ditutup sesuai jadwal shift.');
                    }
                    $jarak = $this->jarakMeter(
                        (float) $data['latitude'],
                        (float) $data['longitude'],
                        (float) $jadwal->latitude,
                        (float) $jadwal->longitude
                    );

                    if ($jarak > $jadwal->radius_meters) {
                        abort(422, 'Lokasi Anda berada di luar radius kantor ('.round($jarak).' meter).');
                    }

                    $attendanceId = DB::table('attendances')->insertGetId([
                        'schedule_id' => $jadwal->id,
                        'clock_in_at' => $sekarang,
                        'clock_in_latitude' => $data['latitude'],
                        'clock_in_longitude' => $data['longitude'],
                        'created_at' => $sekarang,
                        'updated_at' => $sekarang,
                    ]);
                    $storedPhotoPath = $this->storeAttendancePhoto(
                        (int) auth()->id(),
                        (int) $jadwal->id,
                        $action,
                        $photoBytes
                    );
                    DB::table('attendances')->where('id', $attendanceId)->update([
                        'clock_in_photo_path' => $storedPhotoPath,
                    ]);

                    return;
                }

                $absensi = DB::table('attendances')
                    ->join('schedules', 'schedules.id', '=', 'attendances.schedule_id')
                    ->where('schedules.user_id', auth()->id())
                    ->whereBetween('schedules.work_date', [
                        Carbon::yesterday($zona)->toDateString(),
                        $hariIni,
                    ])
                    ->whereNotNull('attendances.clock_in_at')
                    ->whereNull('attendances.clock_out_at')
                    ->orderByDesc('attendances.clock_in_at')
                    ->select('attendances.*', 'schedules.latitude_snapshot as latitude',
                        'schedules.longitude_snapshot as longitude', 'schedules.radius_meters_snapshot as radius_meters',
                        'schedules.scheduled_start_at', 'schedules.scheduled_end_at',
                        'schedules.break_start_time_snapshot', 'schedules.break_end_time_snapshot')
                    ->lockForUpdate()
                    ->first();

                if (! $absensi) {
                    abort(422, 'Sesi absensi belum dibuka. Lakukan Clock In terlebih dahulu.');
                }

                $jarak = $this->jarakMeter(
                    (float) $data['latitude'],
                    (float) $data['longitude'],
                    (float) $absensi->latitude,
                    (float) $absensi->longitude
                );
                if ($jarak > $absensi->radius_meters) {
                    abort(422, 'Lokasi Anda berada di luar radius kantor ('.round($jarak).' meter).');
                }

                $pembaruan = ['updated_at' => $sekarang];

                if ($action === 'break-in') {
                    if ($absensi->break_in_at || $absensi->break_out_at) {
                        abort(422, 'Istirahat hanya dapat dimulai satu kali pada jadwal ini.');
                    }
                    $jadwalIstirahat = AttendanceWindow::scheduledBreakAt($absensi, 'break_start_time_snapshot', $zona);
                    if (! AttendanceWindow::breakIsOpen($sekarang, $jadwalIstirahat)) {
                        abort(422, 'Sesi absensi Break In belum dibuka atau sudah ditutup sesuai jadwal shift.');
                    }
                    $pembaruan['break_in_at'] = $sekarang;
                    $pembaruan['break_in_latitude'] = $data['latitude'];
                    $pembaruan['break_in_longitude'] = $data['longitude'];
                } elseif ($action === 'break-out') {
                    if (! $absensi->break_in_at || $absensi->break_out_at) {
                        abort(422, 'Break Out hanya dapat dilakukan setelah Break In.');
                    }
                    $jadwalIstirahat = AttendanceWindow::scheduledBreakAt($absensi, 'break_end_time_snapshot', $zona);
                    if (! AttendanceWindow::breakIsOpen($sekarang, $jadwalIstirahat)) {
                        abort(422, 'Sesi absensi Break Out belum dibuka atau sudah ditutup sesuai jadwal shift.');
                    }
                    $pembaruan['break_out_at'] = $sekarang;
                    $pembaruan['break_out_latitude'] = $data['latitude'];
                    $pembaruan['break_out_longitude'] = $data['longitude'];
                } elseif ($action === 'clock-out') {
                    if ($absensi->break_in_at && ! $absensi->break_out_at) {
                        abort(422, 'Akhiri istirahat dengan Break Out sebelum Clock Out.');
                    }
                    if (! AttendanceWindow::clockOutIsOpen($sekarang, Carbon::parse($absensi->scheduled_end_at, $zona))) {
                        abort(422, 'Sesi absensi belum dibuka. Clock Out tersedia pada jam pulang sesuai jadwal.');
                    }
                    if (Carbon::parse($absensi->clock_in_at, $zona)->greaterThan($sekarang)) {
                        abort(422, 'Clock Out tidak boleh lebih awal daripada Clock In.');
                    }
                    $pembaruan['clock_out_at'] = $sekarang;
                    $pembaruan['clock_out_latitude'] = $data['latitude'];
                    $pembaruan['clock_out_longitude'] = $data['longitude'];
                }

                $photoColumn = [
                    'break-in' => 'break_in_photo_path',
                    'break-out' => 'break_out_photo_path',
                    'clock-out' => 'clock_out_photo_path',
                ][$action];
                $storedPhotoPath = $this->storeAttendancePhoto(
                    (int) auth()->id(),
                    (int) $absensi->schedule_id,
                    $action,
                    $photoBytes
                );
                $pembaruan[$photoColumn] = $storedPhotoPath;
                DB::table('attendances')->where('id', $absensi->id)->update($pembaruan);
            });
        } catch (\Throwable $exception) {
            if ($storedPhotoPath !== null && ! Storage::disk('local')->delete($storedPhotoPath)) {
                logger()->warning('Unable to remove a photo after an attendance transaction failed.', [
                    'attendance_photo_path' => $storedPhotoPath,
                ]);
            }

            throw $exception;
        }

        return back()->with('success', 'Aksi absensi berhasil dicatat.');
    }

    /**
     * Menyimpan pengajuan perubahan waktu untuk diverifikasi HR.
     */
    public function requestCorrection(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'schedule_id' => ['required', 'integer', 'exists:schedules,id'],
            'field' => ['required', 'in:clock_in_at,break_in_at,break_out_at,clock_out_at'],
            'requested_value' => ['required', 'date_format:Y-m-d\TH:i'],
            'reason' => ['required', 'string', 'min:5', 'max:1000'],
        ]);

        $jadwal = DB::table('schedules')
            ->where('id', $data['schedule_id'])
            ->where('user_id', auth()->id())
            ->first();
        abort_unless($jadwal, 404);

        $pending = DB::table('attendance_corrections')
            ->join('attendances', 'attendances.id', '=', 'attendance_corrections.attendance_id')
            ->where('attendances.schedule_id', $jadwal->id)
            ->where('field', $data['field'])
            ->where('status', 'pending')
            ->exists();

        if ($pending) {
            return back()->withErrors(['field' => 'Masih ada pengajuan untuk komponen ini yang menunggu verifikasi.']);
        }

        DB::transaction(function () use ($jadwal, $data) {
            $absensi = DB::table('attendances')->where('schedule_id', $jadwal->id)->lockForUpdate()->first();
            if (! $absensi) {
                $idAbsensi = DB::table('attendances')->insertGetId([
                    'schedule_id' => $jadwal->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
                $nilaiLama = null;
            } else {
                $idAbsensi = $absensi->id;
                $nilaiLama = $absensi->{$data['field']};
            }

            DB::table('attendance_corrections')->insert([
                'attendance_id' => $idAbsensi,
                'requested_by' => auth()->id(),
                'field' => $data['field'],
                'old_value' => $nilaiLama,
                'requested_value' => Carbon::parse($data['requested_value'], config('app.timezone')),
                'reason' => $data['reason'],
                'status' => 'pending',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        });

        return back()->with('success', 'Pengajuan koreksi sudah dikirim ke HR.');
    }

    private function windowAvailability(
        Carbon $now,
        ?Carbon $opensAt,
        ?Carbon $closesAt,
        string $missingMessage,
        string $expiredMessage,
        bool $closeExclusive = false
    ): array {
        if (! $opensAt) {
            return ['available' => false, 'message' => $missingMessage];
        }

        if ($now->lessThan($opensAt)) {
            return ['available' => false, 'message' => 'Sesi absensi belum dibuka. Mulai pukul '.$opensAt->format('H:i').'.'];
        }

        if ($closesAt && ($closeExclusive ? $now->greaterThanOrEqualTo($closesAt) : $now->greaterThan($closesAt))) {
            return ['available' => false, 'message' => $expiredMessage];
        }

        return ['available' => true, 'message' => ''];
    }

    /**
     * Menghitung jarak geofence menggunakan rumus Haversine.
     */
    private function jarakMeter(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $radiusBumi = 6371000;
        $selisihLat = deg2rad($lat2 - $lat1);
        $selisihLon = deg2rad($lon2 - $lon1);
        $a = sin($selisihLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($selisihLon / 2) ** 2;

        return $radiusBumi * 2 * asin(sqrt($a));
    }

    private function decodeAttendancePhoto(string $dataUri): string
    {
        $bytes = base64_decode(substr($dataUri, strlen('data:image/jpeg;base64,')), true);
        $image = $bytes === false ? false : getimagesizefromstring($bytes);

        if ($bytes === false || $image === false || ($image['mime'] ?? null) !== 'image/jpeg'
            || $image[0] > 1920 || $image[1] > 1080) {
            throw ValidationException::withMessages([
                'face_image' => 'Foto absensi tidak valid. Ambil ulang foto dari kamera.',
            ]);
        }

        return $bytes;
    }

    private function storeAttendancePhoto(int $userId, int $scheduleId, string $step, string $photoBytes): string
    {
        $path = 'attendance/'.$userId.'/'.$scheduleId.'/'.$step.'-'.Str::uuid().'.jpg';

        if (! Storage::disk('local')->put($path, $photoBytes)) {
            throw new RuntimeException('Foto absensi gagal disimpan.');
        }

        return $path;
    }
}
