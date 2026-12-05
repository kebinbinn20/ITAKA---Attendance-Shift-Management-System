@php($formId = $formId ?? 'shift-form')
<form id="{{ $formId }}" class="form-grid" method="post" action="{{ $action }}">
    @csrf @if($method !== 'POST')@method($method)@endif
    <label>Nama shift<input name="name" maxlength="100" required value="{{ old('name', $shift->name ?? '') }}"></label>
    <label>Jam masuk<input type="time" name="start_time" required value="{{ old('start_time', isset($shift) ? substr($shift->start_time, 0, 5) : '') }}"></label>
    <label>Jam pulang<input type="time" name="end_time" required value="{{ old('end_time', isset($shift) ? substr($shift->end_time, 0, 5) : '') }}"><small>Jam pulang ≤ jam masuk dihitung pada hari berikutnya.</small></label>
    <label>Istirahat mulai<input type="time" name="break_start_time" value="{{ old('break_start_time', isset($shift) && $shift->break_start_time ? substr($shift->break_start_time, 0, 5) : '') }}"></label>
    <label>Istirahat selesai<input type="time" name="break_end_time" value="{{ old('break_end_time', isset($shift) && $shift->break_end_time ? substr($shift->break_end_time, 0, 5) : '') }}"></label>
    <label>Durasi istirahat (menit)<input type="number" name="break_minutes" min="0" max="300" required value="{{ old('break_minutes', $shift->break_minutes ?? 60) }}"></label>
    <label>Toleransi keterlambatan (menit)<input type="number" name="late_grace_minutes" min="0" max="240" required value="{{ old('late_grace_minutes', $shift->late_grace_minutes ?? 0) }}"></label>
</form>
<div class="shift-form-actions">
    <button class="button button-primary" type="submit" form="{{ $formId }}">{{ isset($shift) ? 'Simpan Perubahan Shift' : 'Tambah Shift' }}</button>
    @if(! empty($secondaryAction))
        <form method="post" action="{{ $secondaryAction }}" data-confirm="{{ $secondaryConfirm ?? '' }}" onsubmit="return !this.dataset.confirm || confirm(this.dataset.confirm)">
            @csrf @if(($secondaryMethod ?? 'POST') !== 'POST')@method($secondaryMethod)@endif
            <button class="button {{ $secondaryStyle ?? 'button-danger' }}" type="submit">{{ $secondaryLabel }}</button>
        </form>
    @endif
</div>
