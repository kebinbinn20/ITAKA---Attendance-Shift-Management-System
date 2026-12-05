<div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Karyawan</th><th>Shift</th><th>Jadwal Masuk</th><th>Clock In</th><th>Toleransi</th><th>Terlambat</th></tr></thead><tbody>
    @forelse($rows->filter(fn ($row) => $row->late_minutes !== null && $row->late_minutes > 0) as $row)
        <tr>
            <td>{{ \Carbon\Carbon::parse($row->work_date)->format('d M Y') }}</td>
            <td>{{ $row->employee_name }}</td>
            <td>{{ $row->shift_name_snapshot }}</td>
            <td>{{ \Carbon\Carbon::parse($row->scheduled_start_at)->format('H:i') }}</td>
            <td>{{ \Carbon\Carbon::parse($row->clock_in_at)->format('H:i') }}</td>
            <td>{{ $row->late_grace_minutes_snapshot }} menit</td>
            <td><strong>{{ $row->late_minutes }} menit</strong></td>
        </tr>
    @empty
        <tr><td colspan="7" class="empty-state">Tidak ada keterlambatan pada rentang tanggal ini.</td></tr>
    @endforelse
</tbody></table></div>
