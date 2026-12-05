@extends('layouts.app')

@section('title', 'Absensi Saya')
@section('heading', 'Absensi Saya')
@section('subheading', 'Jadwal kerja, absensi, dan riwayat kehadiran Anda')

@section('content')
@php
    $absensi = $absensiAktif;
    $sudahMasuk = $absensi && $absensi->clock_in_at;
    $sudahBreakIn = $absensi && $absensi->break_in_at;
    $sudahBreakOut = $absensi && $absensi->break_out_at;
    $sudahPulang = $absensi && $absensi->clock_out_at;
    $lokasiPresensi = $jadwalAktif ?: $jadwalHariIni;
@endphp
<div class="terminal-top">
    <div><span class="pill pill-gold">{{ $jadwalAktif ? 'SHIFT AKTIF' : ($jadwalHariIni ? 'JADWAL HARI INI' : 'JADWAL KERJA') }}</span>
        @if($jadwalAktif)
            <h2>{{ $jadwalAktif->shift_name }} <span class="muted">· shift sedang berjalan</span></h2>
            <p>{{ \Carbon\Carbon::parse($jadwalAktif->scheduled_start_at)->format('d M Y H:i') }} — {{ \Carbon\Carbon::parse($jadwalAktif->scheduled_end_at)->format('d M Y H:i') }}</p>
            <p>Lokasi kerja: {{ $jadwalAktif->location_name }} · Radius {{ $jadwalAktif->radius_meters }} meter</p>
        @elseif($jadwalHariIni)
            <h2>{{ $jadwalHariIni->shift_name }} <span class="muted">· {{ \Carbon\Carbon::parse($jadwalHariIni->scheduled_start_at)->format('H:i') }}–{{ \Carbon\Carbon::parse($jadwalHariIni->scheduled_end_at)->format('H:i') }}</span></h2>
            <p>Lokasi kerja: {{ $jadwalHariIni->location_name }} · Radius {{ $jadwalHariIni->radius_meters }} meter</p>
        @else
            <h2>Belum ada jadwal kerja</h2><p>Jadwal absensi Anda belum ditetapkan oleh HR.</p>
        @endif
    </div>
    <span class="pill {{ $sudahPulang || ($attendanceAvailability['clock-in']['available'] ?? false) ? 'pill-green' : ($sudahMasuk ? 'pill-gold' : 'pill-muted') }}">
        {{ $sudahPulang ? 'SHIFT SELESAI' : ($sudahMasuk ? 'SEDANG BEKERJA' : (($attendanceAvailability['clock-in']['available'] ?? false) ? 'SESI ABSENSI DIBUKA' : 'SESI ABSENSI BELUM DIBUKA')) }}
    </span>
</div>

@foreach($jadwalDiperbarui as $pembaruan)
    <div class="notice notice-gold">
        <strong>Ada pembaruan jadwal</strong>
        <p>Jadwal {{ \Carbon\Carbon::parse($pembaruan->work_date)->format('d M Y') }} diperbarui menjadi {{ $pembaruan->shift_name_snapshot }} ({{ \Carbon\Carbon::parse($pembaruan->scheduled_start_at)->format('H:i') }}).</p>
    </div>
@endforeach

@if(! $jadwalHariIni && ! $jadwalAktif)
    <article class="card section-card">
        <div class="card-heading"><div><h2>Jadwal kerja belum dibuat</h2><p>Akun karyawan sudah aktif, tetapi absensi memerlukan jadwal yang ditetapkan HR.</p></div></div>
        <div class="notice notice-soft"><strong>Langkah berikutnya</strong><p>Minta HR menetapkan tanggal kerja, shift, dan lokasi kantor melalui menu Jadwal Shift. Setelah jadwal muncul di sini, tombol Clock In akan tersedia sesuai waktunya.</p></div>
        @unless($faceEnrolled)
            <p class="table-sub">Wajah juga perlu didaftarkan dari perangkat Anda sebelum dapat melakukan absensi.</p>
        @endunless
    </article>
@endif

@unless($faceEnrolled)
    <article class="card section-card">
        <div class="card-heading"><div><h2>Daftarkan Wajah Anda</h2><p>Pendaftaran wajah cukup satu kali dari perangkat berkamera. Setelah tersimpan, wajah ini digunakan untuk mencocokkan absensi tanpa perlu daftar ulang; absensi tetap memerlukan lokasi kantor.</p></div></div>
        <form class="form-grid" method="post" action="{{ route('employee.face.enroll') }}">
            @csrf
            @include('partials.face-capture', ['faceConsentLabel' => 'Saya menyetujui penggunaan data wajah untuk verifikasi absensi.'])
            <button class="button button-primary" type="submit" data-face-submit disabled>Daftarkan Wajah</button>
            <small class="span-two">Centang persetujuan untuk membuka kamera. Template wajah terenkripsi disimpan setelah pendaftaran berhasil.</small>
        </form>
    </article>
@else
@if($jadwalHariIni || $jadwalAktif)
<div class="employee-grid">
    <article class="card terminal-card">
        <div class="card-heading"><div><h2>Absensi Hari Ini</h2><p>Simpan setiap tahap satu kali; tahap berikutnya terbuka sesuai jadwal.</p></div><span class="icon-badge">✓</span></div>
        <div class="action-grid">
            @foreach([
                ['clock-in', 'CLOCK IN', 'Mulai jam kerja', 'green', !$jadwalHariIni || $sudahMasuk || $jadwalAktif],
                ['break-in', 'BREAK IN', 'Mulai istirahat', 'gold', !$sudahMasuk || $sudahBreakIn || $sudahBreakOut || $sudahPulang],
                ['break-out', 'BREAK OUT', 'Selesaikan istirahat', 'blue', !$sudahBreakIn || $sudahBreakOut || $sudahPulang],
                ['clock-out', 'CLOCK OUT', 'Selesaikan shift kerja', 'red', !$sudahMasuk || $sudahPulang || ($sudahBreakIn && !$sudahBreakOut)],
            ] as [$action, $label, $description, $color, $disabled])
                @php
                    $timeAvailability = $attendanceAvailability[$action] ?? ['available' => false, 'message' => 'Tahap absensi belum tersedia.'];
                    $disabled = $disabled || ! $timeAvailability['available'];
                    $actionMessage = $timeAvailability['message'];

                    if ($action === 'clock-in' && $sudahMasuk) {
                        $actionMessage = 'Clock In sudah disimpan; sesi ini ditutup.';
                    } elseif ($action === 'break-in') {
                        if ($sudahBreakIn || $sudahBreakOut || $sudahPulang) {
                            $actionMessage = 'Sesi Break In sudah ditutup.';
                        } elseif (! $sudahMasuk) {
                            $actionMessage = 'Sesi absensi belum dibuka. Lakukan Clock In terlebih dahulu.';
                        }
                    } elseif ($action === 'break-out') {
                        if ($sudahBreakOut || $sudahPulang) {
                            $actionMessage = 'Sesi Break Out sudah ditutup.';
                        } elseif (! $sudahBreakIn) {
                            $actionMessage = 'Sesi absensi belum dibuka. Lakukan Break In terlebih dahulu.';
                        }
                    } elseif ($action === 'clock-out') {
                        if ($sudahPulang) {
                            $actionMessage = 'Sesi Clock Out sudah ditutup.';
                        } elseif (! $sudahMasuk) {
                            $actionMessage = 'Sesi absensi belum dibuka. Lakukan Clock In terlebih dahulu.';
                        } elseif ($sudahBreakIn && ! $sudahBreakOut) {
                            $actionMessage = 'Selesaikan sesi istirahat sebelum Clock Out.';
                        }
                    }
                @endphp
                <form method="post" action="{{ route('employee.attendance.action', ['action' => $action]) }}" data-attendance-form
                    data-location-name="{{ $lokasiPresensi->location_name }}"
                    data-location-latitude="{{ $lokasiPresensi->latitude }}"
                    data-location-longitude="{{ $lokasiPresensi->longitude }}"
                    data-location-radius="{{ $lokasiPresensi->radius_meters }}">
                    @csrf
                    <input type="hidden" name="latitude"><input type="hidden" name="longitude"><input type="hidden" name="face_image" data-face-image>
                    <input type="hidden" name="attendance_photo" data-attendance-photo>
                    <button class="action-tile {{ $color }}" type="submit" data-attendance-action="{{ $action }}" {{ $disabled ? 'disabled' : '' }}>
                        <span class="action-symbol">{{ ['clock-in' => '↳', 'break-in' => '☕', 'break-out' => '◷', 'clock-out' => '↗'][$action] }}</span>
                        <strong>{{ $label }}</strong><small>{{ $description }}</small>
                        @if($actionMessage)
                            <small>{{ $actionMessage }}</small>
                        @endif
                        @if($absensi && $absensi->{str_replace('-', '_', $action).'_at'})
                            <span class="action-time">{{ \Carbon\Carbon::parse($absensi->{str_replace('-', '_', $action).'_at'})->format('H:i') }}</span>
                        @endif
                    </button>
                </form>
            @endforeach
        </div>
        <div class="geo-note"><span class="geo-icon">◎</span><div><strong>Pemeriksaan wajah dan lokasi saat absensi</strong><p>Clock In dibuka 30 menit sebelum shift, Break In/Out mengikuti jadwal ±15 menit, dan Clock Out dibuka saat jam pulang. Foto dan koordinat disimpan sebagai bukti absensi dan dapat dilihat di Riwayat Kehadiran. Sistem belum mendeteksi keaslian wajah, jadi jangan membagikan foto/video wajah atau akun Anda.</p></div></div>
    </article>

    <article class="card result-card">
        <div class="card-heading"><div><h2>Ringkasan Kehadiran</h2><p>Perhitungan mengikuti jadwal Anda.</p></div></div>
        <dl class="detail-list">
            <div><dt>Clock In Aktual</dt><dd>{{ $absensi && $absensi->clock_in_at ? \Carbon\Carbon::parse($absensi->clock_in_at)->format('d M, H:i') : '—' }}</dd></div>
            <div><dt>Break In</dt><dd>{{ $absensi && $absensi->break_in_at ? \Carbon\Carbon::parse($absensi->break_in_at)->format('H:i') : '—' }}</dd></div>
            <div><dt>Break Out</dt><dd>{{ $absensi && $absensi->break_out_at ? \Carbon\Carbon::parse($absensi->break_out_at)->format('H:i') : '—' }}</dd></div>
            <div><dt>Clock Out Aktual</dt><dd>{{ $absensi && $absensi->clock_out_at ? \Carbon\Carbon::parse($absensi->clock_out_at)->format('d M, H:i') : '—' }}</dd></div>
        </dl>
        @php
            $telat = 0;
        @endphp
        @if($absensi && $absensi->clock_in_at)
            @php
                $jadwalMasuk = \Carbon\Carbon::parse($jadwalAktif ? $jadwalAktif->scheduled_start_at : $jadwalHariIni->scheduled_start_at);
                $aktualMasuk = \Carbon\Carbon::parse($absensi->clock_in_at);
                $telat = max(0, intdiv($aktualMasuk->getTimestamp() - $jadwalMasuk->getTimestamp(), 60)
                    - ($jadwalAktif ? $jadwalAktif->late_grace_minutes_snapshot : $jadwalHariIni->late_grace_minutes_snapshot));
            @endphp
        @endif
        <div class="metric-row">
            <div class="metric metric-gold"><small>Keterlambatan</small><strong>
                @if($absensi && $absensi->clock_in_at)
                    {{ $telat }} <span>menit</span>
                @else
                    —
                @endif
            </strong></div>
            <div class="metric metric-green"><small>Durasi Kerja Bersih</small><strong>
                @if($absensi && $absensi->clock_in_at && $absensi->clock_out_at)
                    @php
                        $menit = max(0, intdiv(strtotime($absensi->clock_out_at) - strtotime($absensi->clock_in_at), 60)
                            - ($absensi->break_in_at && $absensi->break_out_at ? max(0, intdiv(strtotime($absensi->break_out_at) - strtotime($absensi->break_in_at), 60)) : 0));
                    @endphp
                    {{ intdiv($menit, 60) }}j {{ $menit % 60 }}m
                @else
                    —
                @endif
            </strong></div>
        </div>
        <div class="notice notice-soft"><strong>Urutan absensi</strong><p>Mulai dengan Clock In. Jika jadwal mencakup istirahat, lakukan Break In lalu Break Out sebelum Clock Out. Setiap tahap hanya dapat dicatat satu kali.</p></div>
    </article>
</div>
@endif
@endunless

@endsection
