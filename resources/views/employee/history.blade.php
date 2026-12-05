@extends('layouts.app')

@section('title', 'Riwayat Kehadiran')
@section('heading', 'Riwayat Kehadiran')
@section('subheading', 'Lihat catatan absensi dan status setiap jadwal kerja Anda')

@section('content')
<article class="card section-card">
    <div class="card-heading"><div><h2>Riwayat Kehadiran</h2><p>Jadwal malam ditampilkan dengan waktu pulang pada tanggal berikutnya.</p></div></div>
    <div class="table-wrap"><table><thead><tr><th>Tanggal kerja</th><th>Shift</th><th>Clock In</th><th>Istirahat</th><th>Clock Out</th><th>Status</th><th>Foto Absensi</th></tr></thead><tbody>
        @forelse($riwayat as $row)
            <tr>
                <td>{{ \Carbon\Carbon::parse($row->work_date)->format('d M Y') }}</td><td>{{ $row->shift_name }}</td>
                <td>{{ $row->clock_in_at ? \Carbon\Carbon::parse($row->clock_in_at)->format('d/m H:i') : '—' }}</td>
                <td>{{ $row->break_in_at ? \Carbon\Carbon::parse($row->break_in_at)->format('H:i') : '—' }} – {{ $row->break_out_at ? \Carbon\Carbon::parse($row->break_out_at)->format('H:i') : '—' }}</td>
                <td>{{ $row->clock_out_at ? \Carbon\Carbon::parse($row->clock_out_at)->format('d/m H:i') : '—' }}</td>
                <td><span class="pill {{ $row->clock_in_at && $row->clock_out_at ? 'pill-green' : 'pill-muted' }}">{{ $row->clock_in_at && $row->clock_out_at ? 'Lengkap' : 'Belum lengkap' }}</span></td>
                <td>
                    <div class="attendance-photo-links">
                        @foreach([
                            ['clock-in', 'Clock In', 'clock_in_photo_path', 'clock_in_latitude', 'clock_in_longitude'],
                            ['break-in', 'Break In', 'break_in_photo_path', 'break_in_latitude', 'break_in_longitude'],
                            ['break-out', 'Break Out', 'break_out_photo_path', 'break_out_latitude', 'break_out_longitude'],
                            ['clock-out', 'Clock Out', 'clock_out_photo_path', 'clock_out_latitude', 'clock_out_longitude'],
                        ] as [$step, $label, $photoPath, $latitude, $longitude])
                            @if($row->$photoPath && $row->attendance_id)
                                <div class="attendance-photo-item">
                                    <a class="button button-outline button-small" href="{{ route('employee.attendance.photo', ['attendance' => $row->attendance_id, 'step' => $step]) }}" target="_blank" rel="noopener">Lihat {{ $label }}</a>
                                    @if($row->$latitude && $row->$longitude)
                                        <small>{{ number_format((float) $row->$latitude, 6, '.', '') }}, {{ number_format((float) $row->$longitude, 6, '.', '') }}</small>
                                    @endif
                                </div>
                            @endif
                        @endforeach
                    </div>
                    @unless($row->clock_in_photo_path || $row->break_in_photo_path || $row->break_out_photo_path || $row->clock_out_photo_path)
                        <span class="table-sub">Belum ada foto</span>
                    @endunless
                </td>
            </tr>
        @empty
            <tr><td colspan="7" class="empty-state">Belum ada riwayat jadwal.</td></tr>
        @endforelse
    </tbody></table></div>
</article>
@endsection
