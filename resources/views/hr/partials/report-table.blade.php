<div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Karyawan</th><th>Shift</th><th>IN → OUT</th><th>Terlambat</th><th>Kerja bersih</th><th>Status</th></tr></thead><tbody>
    @forelse($rows as $row)
        <tr><td>{{ \Carbon\Carbon::parse($row->work_date)->format('d M Y') }}</td>
            <td>{{ $row->employee_name }}</td><td>{{ $row->shift_name_snapshot }}</td>
            <td>{{ $row->clock_in_at ? \Carbon\Carbon::parse($row->clock_in_at)->format('H:i') : '—' }} → {{ $row->clock_out_at ? \Carbon\Carbon::parse($row->clock_out_at)->format('d/m H:i') : '—' }}</td>
            <td>{{ $row->late_minutes === null ? '—' : $row->late_minutes.' menit' }}</td>
            <td>{{ $row->net_minutes === null ? '—' : intdiv($row->net_minutes, 60).'j '.($row->net_minutes % 60).'m' }}</td>
            <td>
                @if($row->exception)
                    <span class="pill pill-red">{{ $row->exception }}</span>
                @else
                    <span class="pill pill-green">Lengkap</span>
                @endif
            </td>
        </tr>
    @empty<tr><td colspan="7" class="empty-state">Tidak ada jadwal pada rentang tanggal ini.</td></tr>@endforelse
</tbody></table></div>
