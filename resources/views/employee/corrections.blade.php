@extends('layouts.app')

@section('title', 'Koreksi Absensi')
@section('heading', 'Koreksi Absensi')
@section('subheading', 'Ajukan perubahan waktu absensi untuk ditinjau HR')

@section('content')
<article class="card section-card">
    <div class="card-heading"><div><h2>Ajukan Koreksi Absensi</h2><p>Pengajuan koreksi waktu menunggu persetujuan HR dan tercatat pada audit trail. Ini hanya untuk memperbaiki catatan absensi, bukan untuk Clock In biasa atau meminta pengesahan keterlambatan.</p></div></div>
    @if($riwayat->isNotEmpty())
        <form class="form-grid" method="post" action="{{ route('employee.corrections.store') }}">
            @csrf
            <label>Jadwal yang dikoreksi<select name="schedule_id" required>
                @foreach($riwayat as $row)
                    <option value="{{ $row->id }}">{{ \Carbon\Carbon::parse($row->work_date)->format('d M Y') }} · {{ $row->shift_name }}</option>
                @endforeach
            </select></label>
            <label>Komponen yang dikoreksi<select name="field" required>
                <option value="clock_in_at">Clock In</option><option value="break_in_at">Break In</option>
                <option value="break_out_at">Break Out</option><option value="clock_out_at">Clock Out</option>
            </select></label>
            <label>Waktu yang benar<input type="datetime-local" name="requested_value" required></label>
            <label class="span-two">Alasan<textarea name="reason" minlength="5" maxlength="1000" required placeholder="Jelaskan alasan pengajuan koreksi..."></textarea></label>
            <button class="button button-primary" type="submit">Kirim Pengajuan</button>
        </form>
    @else
        <div class="notice notice-soft"><p>Pengajuan koreksi tersedia setelah Anda memiliki jadwal kerja.</p></div>
    @endif
    <div class="correction-history">
        @forelse($koreksi as $item)
            <div class="correction-item"><span class="pill {{ $item->status === 'approved' ? 'pill-green' : ($item->status === 'pending' ? 'pill-gold' : 'pill-red') }}">{{ strtoupper($item->status) }}</span>
                <strong>{{ $item->field }} · {{ \Carbon\Carbon::parse($item->work_date)->format('d M Y') }}</strong>
                <small>{{ $item->reason }}@if($item->reviewer_name ?? false) · Diverifikasi {{ $item->reviewer_name }} pada {{ \Carbon\Carbon::parse($item->reviewed_at)->format('d/m/Y H:i') }}@endif</small>
            </div>
        @empty
            <p class="muted">Belum ada pengajuan koreksi.</p>
        @endforelse
    </div>
</article>
@endsection
