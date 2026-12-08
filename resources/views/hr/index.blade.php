@extends('layouts.app')

@php
    $judul = [
        'dashboard' => 'Dashboard HR', 'employees' => 'Master Karyawan', 'shifts' => 'Pengaturan Shift',
        'locations' => 'Lokasi Kantor', 'schedules' => 'Jadwal Shift',
        'corrections' => 'Koreksi Absensi', 'lateness' => 'Keterlambatan',
        'attendance-recap' => 'Rekap Absensi', 'employee-recap' => 'Rekap per Karyawan',
        'incomplete' => 'Absensi Tidak Lengkap',
        'reports' => 'Rekap Absensi',
    ][$section];
@endphp
@section('title', $judul)
@section('heading', $judul)
@section('subheading', 'Administrasi kehadiran dan pengaturan tenaga kerja ITAKA')

@section('content')
@if(in_array($section, ['lateness', 'attendance-recap', 'employee-recap', 'incomplete', 'reports'], true))
    @include('hr.partials.report-filters', [
        'section' => $section,
        'showExport' => in_array($section, ['attendance-recap', 'employee-recap', 'reports'], true),
    ])
@endif
@if($section === 'dashboard')
    <div class="stats-grid">
        <div class="stat-card"><span class="stat-icon green">♙</span><small>Total Karyawan</small><strong>{{ $stats['employees'] }}</strong><span>akun aktif dan nonaktif</span></div>
        <div class="stat-card"><span class="stat-icon gold">▦</span><small>Jadwal Hari Ini</small><strong>{{ $stats['today_schedules'] }}</strong><span>jadwal karyawan</span></div>
        <div class="stat-card"><span class="stat-icon blue">◷</span><small>Menunggu Verifikasi</small><strong>{{ $stats['pending_corrections'] }}</strong><span>pengajuan koreksi</span></div>
        <div class="stat-card"><span class="stat-icon red">!</span><small>Exception</small><strong>{{ $stats['exceptions'] }}</strong><span>perlu tindak lanjut</span></div>
    </div>
    <div class="quick-grid">
        <a class="quick-card" href="{{ route('hr.home', ['section' => 'schedules']) }}"><span>＋</span><strong>Buat jadwal shift</strong><small>Atur jadwal harian karyawan</small></a>
        <a class="quick-card" href="{{ route('hr.home', ['section' => 'shifts']) }}"><span>◷</span><strong>Atur master shift</strong><small>Jam masuk, pulang, istirahat</small></a>
        <a class="quick-card" href="{{ route('hr.home', ['section' => 'locations']) }}"><span>◎</span><strong>Kelola lokasi</strong><small>Koordinat dan radius kantor</small></a>
        <a class="quick-card" href="{{ route('hr.home', ['section' => 'attendance-recap']) }}"><span>▤</span><strong>Lihat rekap absensi</strong><small>Catatan dan durasi kerja</small></a>
    </div>
    <article class="card section-card">
        <div class="card-heading"><div><h2>Ringkasan Presensi</h2><p>Data jadwal untuk bulan berjalan.</p></div><a class="button button-outline" href="{{ route('hr.home', ['section' => 'attendance-recap']) }}">Buka Rekap →</a></div>
        @include('hr.partials.report-table', ['rows' => $reports, 'compact' => true])
    </article>
@elseif($section === 'employees')
    <div class="two-col">
        <article class="card section-card">
            <div class="card-heading"><div><h2>Tambah Karyawan</h2><p>Karyawan dapat langsung login; absensi mengikuti jadwal dan lokasi kerja yang ditetapkan.</p></div></div>
            <form class="form-grid employee-create-form" method="post" action="{{ route('hr.employees.store') }}">@csrf
                <label>Nama lengkap<input name="name" required maxlength="255" value="{{ old('name') }}"></label>
                <label>Email perusahaan<input name="email" type="email" required value="{{ old('email') }}"><small>Gunakan email yang belum terdaftar.</small></label>
                <label>Nomor karyawan<input name="employee_code" required maxlength="50" value="{{ old('employee_code') }}"></label>
                <label>Jabatan<select name="job_title" required>
                    <option value="">Pilih jabatan</option>
                    @foreach(['Magang', 'PKL', 'Karyawan'] as $jabatan)
                        <option value="{{ $jabatan }}" {{ old('job_title') === $jabatan ? 'selected' : '' }}>{{ $jabatan }}</option>
                    @endforeach
                </select></label>
                <label class="span-two">Kata sandi awal<input name="password" type="password" minlength="8" required><small>Minimal 8 karakter; sampaikan kata sandi awal melalui kanal yang aman.</small></label>
                <button class="button button-primary employee-save-button" type="submit">Simpan Karyawan</button>
                <small class="span-two">Email dan nomor karyawan harus unik. Setelah akun dibuat, tetapkan jadwal dan lokasi kerja.</small>
            </form>
            <div class="notice notice-soft">
                <strong>Akun belum otomatis memiliki jadwal</strong>
                <p>Pastikan master shift dan lokasi sudah dibuat. Lalu tetapkan tanggal kerja, shift, dan lokasi melalui <a href="{{ route('hr.home', ['section' => 'schedules']) }}"><strong>Jadwal Shift</strong></a>.</p>
            </div>
        </article>
        <article class="card section-card">
            <div class="card-heading"><div><h2>Daftar Karyawan</h2><p>Menonaktifkan akun tidak menghapus histori absensi. Template wajah lama, jika ada, tidak digunakan untuk absensi.</p></div></div>
            <div class="table-wrap"><table><thead><tr><th>Nama</th><th>ID / Jabatan</th><th>Status</th><th>Aksi</th></tr></thead><tbody>
                @forelse($employees as $employee)
                    <tr><td><strong>{{ $employee->name }}</strong><small class="table-sub">{{ $employee->email }}</small></td>
                        <td>{{ $employee->employee_code }}<small class="table-sub">{{ $employee->job_title }}</small></td>
                        <td><span class="pill {{ $employee->is_active ? 'pill-green' : 'pill-red' }}">{{ $employee->is_active ? 'Aktif' : 'Nonaktif' }}</span>
                            @if($employee->face_enrolled_at)<small class="table-sub">Template wajah lama tersimpan</small>@endif</td>
                        <td>
                            <a class="button button-small button-outline" href="{{ route('hr.home', ['section' => 'schedules', 'user_id' => $employee->id]) }}">Atur jadwal</a>
                            <form method="post" action="{{ route('hr.employees.toggle', $employee->id) }}">@csrf @method('PATCH')
                                <button class="button button-small {{ $employee->is_active ? 'button-danger' : 'button-outline' }}" type="submit">{{ $employee->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                            @if($employee->face_enrolled_at)
                                <form method="post" action="{{ route('hr.employees.face.destroy', $employee->id) }}" onsubmit="return confirm('Hapus template wajah karyawan ini?')">@csrf @method('DELETE')
                                    <button class="button button-small button-danger" type="submit">Hapus template lama</button>
                                </form>
                            @endif
                            <form method="post" action="{{ route('hr.employees.destroy', $employee->id) }}" data-confirm="Hapus permanen {{ $employee->name }} beserta seluruh jadwal, absensi, koreksi, dan data wajah? Email serta nomor karyawan dapat digunakan kembali." onsubmit="return confirm(this.dataset.confirm)">@csrf @method('DELETE')
                                <button class="button button-small button-danger" type="submit">Hapus karyawan</button>
                            </form>
                        </td></tr>
                @empty<tr><td colspan="4" class="empty-state">Belum ada data karyawan.</td></tr>@endforelse
            </tbody></table></div>
        </article>
    </div>
@elseif($section === 'shifts')
    <article class="card section-card">
        <div class="card-heading"><div><h2>Tambah Master Shift</h2><p>Shift malam 22.00–06.00 otomatis berakhir pukul 06.00 keesokan hari. Jam pulang lebih kecil atau sama dengan jam masuk dihitung lintas hari.</p></div></div>
        @include('hr.partials.shift-form', ['action' => route('hr.shifts.store'), 'method' => 'POST', 'shift' => null])
    </article>
    <div class="shift-grid">
        @forelse($shifts as $shift)
            <article class="card section-card shift-card">
                <div class="card-heading"><div><span class="pill {{ $shift->is_active ? 'pill-gold' : 'pill-muted' }}">{{ $shift->is_active ? 'MASTER SHIFT' : 'DIARSIPKAN' }}</span><h2>{{ $shift->name }}</h2><p>{{ $shift->is_active ? 'Aktif untuk jadwal baru' : 'Tidak tersedia untuk jadwal baru' }} · {{ $shift->schedule_count }} jadwal</p></div></div>
                @include('hr.partials.shift-form', [
                    'action' => route('hr.shifts.update', $shift->id),
                    'method' => 'PUT',
                    'shift' => $shift,
                    'formId' => 'shift-form-'.$shift->id,
                    'secondaryAction' => $shift->schedule_count > 0 && ! $shift->is_active
                        ? route('hr.shifts.toggle', $shift->id)
                        : route('hr.shifts.destroy', $shift->id),
                    'secondaryMethod' => $shift->schedule_count > 0 && ! $shift->is_active ? 'PATCH' : 'DELETE',
                    'secondaryLabel' => $shift->schedule_count > 0
                        ? ($shift->is_active ? 'Arsipkan Shift' : 'Aktifkan Kembali')
                        : 'Hapus Shift',
                    'secondaryStyle' => $shift->schedule_count > 0 && ! $shift->is_active ? 'button-outline' : 'button-danger',
                    'secondaryConfirm' => $shift->schedule_count > 0 && $shift->is_active
                        ? 'Shift ini digunakan '.$shift->schedule_count.' jadwal. Shift akan diarsipkan dan histori tetap dipertahankan.'
                        : ($shift->schedule_count === 0 ? 'Hapus permanen shift '.$shift->name.'?' : ''),
                ])
            </article>
        @empty<p class="empty-state">Belum ada shift.</p>@endforelse
    </div>
@elseif($section === 'locations')
    <div class="location-grid">
        @forelse($locations as $location)
            <article class="card section-card">
                <div class="card-heading"><div><span class="pill {{ $location->is_active ? 'pill-green' : 'pill-muted' }}">{{ $location->is_active ? 'TITIK LOKASI' : 'DIARSIPKAN' }}</span><h2>{{ $location->name }}</h2><p>{{ $location->address ?: 'Alamat belum diisi' }} · {{ $location->schedule_count }} jadwal</p></div></div>
                @include('hr.partials.location-form', ['action' => route('hr.locations.update', $location->id), 'method' => 'PUT', 'location' => $location])
                @if($location->schedule_count > 0)
                    <small class="table-sub">Dipakai {{ $location->schedule_count }} jadwal. Menghapus lokasi dari pengaturan tidak menghapus snapshot histori.</small>
                @endif
                <form method="post" action="{{ route('hr.locations.destroy', $location->id) }}" data-confirm="Hapus lokasi {{ $location->name }} dari pengaturan? Jadwal dan snapshot koordinat historis tetap dipertahankan." onsubmit="return confirm(this.dataset.confirm)">@csrf @method('DELETE')
                    <button class="button button-small button-danger" type="submit">Hapus Lokasi</button>
                </form>
            </article>
        @empty<p class="empty-state">Belum ada lokasi kerja.</p>@endforelse
    </div>
    <article class="card section-card">
        <div class="card-heading"><div><h2>Tambah Lokasi Kantor</h2><p>Ethes Tech sudah menjadi lokasi utama. HR dapat menambahkan lokasi lain untuk pilihan jadwal; radius absensi maksimal 50 meter.</p></div></div>
        @include('hr.partials.location-form', ['action' => route('hr.locations.store'), 'method' => 'POST', 'location' => null])
    </article>
@elseif($section === 'schedules')
    <article class="card section-card">
        <div class="card-heading"><div><h2>Atur Jadwal Mingguan</h2><p>Semua karyawan tampil di sini. Jadwal satu karyawan per tanggal diperbarui pada baris yang sama, bukan dibuat ganda.</p></div></div>
        <form class="filter-form" method="get" action="{{ route('hr.home', ['section' => 'schedules']) }}">
            <label>Pilih tanggal dalam minggu<input type="date" name="schedule_week" value="{{ $scheduleWeekStart->toDateString() }}" required></label>
            <button class="button button-primary" type="submit">Tampilkan Minggu</button>
            <span class="filter-period">Periode {{ $scheduleWeekStart->format('d M Y') }} – {{ $scheduleWeekEnd->format('d M Y') }}</span>
        </form>
        <div class="notice notice-soft"><strong>Minggu adalah libur rutin</strong><p>Hari Senin–Sabtu tanpa shift berstatus belum dijadwalkan, bukan otomatis libur resmi. Absensi hanya dihitung untuk tanggal yang memiliki jadwal.</p></div>
        @if($scheduleLocations->isEmpty())
            <div class="notice notice-gold"><strong>Lokasi kerja belum diatur</strong><p>Tambahkan atau aktifkan lokasi melalui <a href="{{ route('hr.home', ['section' => 'locations']) }}">menu Lokasi Kantor</a> sebelum membuat jadwal.</p></div>
        @endif
        <div class="table-wrap">
            <table><thead><tr><th>Karyawan</th>@foreach($weekDays as $hari)<th>{{ $hari->label }}<small class="table-sub">{{ $hari->date->format('d/m') }}</small></th>@endforeach</tr></thead><tbody>
                @forelse($employees as $employee)
                    <tr>
                        <td><strong>{{ $employee->name }}</strong><small class="table-sub">{{ $employee->employee_code }} · {{ $employee->is_active ? 'Aktif' : 'Nonaktif' }}</small></td>
                        @foreach($weekDays as $hari)
                            @php
                                $jadwalCell = $weeklyScheduleMap->get($employee->id.'|'.$hari->date->toDateString());
                            @endphp
                            <td>
                                @if($hari->date->isSunday())
                                    <span class="pill pill-muted">LIBUR MINGGU</span>
                                @elseif($jadwalCell)
                                    <strong>{{ $jadwalCell->shift_name_snapshot }}</strong>
                                    <small class="table-sub">{{ \Carbon\Carbon::parse($jadwalCell->scheduled_start_at)->format('H:i') }}–{{ \Carbon\Carbon::parse($jadwalCell->scheduled_end_at)->format('H:i') }}</small>
                                    @if($jadwalCell->schedule_change_notice_at)
                                        <span class="pill pill-gold">ADA PEMBARUAN JADWAL</span>
                                    @endif
                                    @if($jadwalCell->attendance_id)
                                        <small class="table-sub">Presensi/koreksi sudah ada; jadwal terkunci.</small>
                                    @else
                                        @if($scheduleLocations->contains('id', $jadwalCell->work_location_id))
                                            <div class="schedule-add">
                                                <button class="button button-small button-outline" type="button"
                                                    data-schedule-edit-toggle
                                                    aria-expanded="false"
                                                    aria-controls="schedule-edit-{{ $jadwalCell->id }}">Ubah</button>
                                                <div class="schedule-add-options" id="schedule-edit-{{ $jadwalCell->id }}" hidden>
                                                    <form method="post" action="{{ route('hr.schedules.update', $jadwalCell->id) }}">@csrf @method('PUT')
                                                        <input type="hidden" name="user_id" value="{{ $jadwalCell->user_id }}">
                                                        <input type="hidden" name="work_date" value="{{ $jadwalCell->work_date }}">
                                                        @if($scheduleLocations->count() === 1)
                                                            <input type="hidden" name="work_location_id" value="{{ $scheduleLocations->first()->id }}">
                                                        @elseif($scheduleLocations->isNotEmpty())
                                                            <label class="schedule-add-location">Lokasi
                                                                <select name="work_location_id" required>
                                                                    @foreach($scheduleLocations as $location)
                                                                        <option value="{{ $location->id }}" {{ (int) $location->id === (int) $jadwalCell->work_location_id ? 'selected' : '' }}>{{ $location->name }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </label>
                                                        @endif
                                                    @foreach($quickScheduleShifts as $quickScheduleShift)
                                                        @if($quickScheduleShift->shift)
                                                            <button type="submit" name="shift_id" value="{{ $quickScheduleShift->shift->id }}">
                                                                {{ $quickScheduleShift->label }}
                                                                <small>{{ substr($quickScheduleShift->shift->start_time, 0, 5) }}–{{ substr($quickScheduleShift->shift->end_time, 0, 5) }}</small>
                                                            </button>
                                                        @else
                                                            <span class="schedule-add-unavailable">{{ $quickScheduleShift->label }} · belum diatur</span>
                                                        @endif
                                                    @endforeach
                                                    </form>
                                                </div>
                                            </div>
                                        @else
                                            <small class="table-sub">Lokasi lama; ubah melalui rincian jadwal.</small>
                                        @endif
                                    @endif
                                @elseif($employee->is_active)
                                    @if($defaultScheduleLocationId)
                                        <div class="schedule-add">
                                            <button class="button button-small button-outline" type="button"
                                                data-schedule-add-toggle
                                                aria-expanded="false"
                                                aria-controls="schedule-add-{{ $employee->id }}-{{ $hari->date->format('Ymd') }}">＋ Atur</button>
                                            <div class="schedule-add-options" id="schedule-add-{{ $employee->id }}-{{ $hari->date->format('Ymd') }}" hidden>
                                                <form method="post" action="{{ route('hr.schedules.store') }}">@csrf
                                                    <input type="hidden" name="schedule_week" value="{{ $scheduleWeekStart->toDateString() }}">
                                                    <input type="hidden" name="user_id" value="{{ $employee->id }}">
                                                    <input type="hidden" name="work_date" value="{{ $hari->date->toDateString() }}">
                                                    @if($scheduleLocations->count() === 1)
                                                        <input type="hidden" name="work_location_id" value="{{ $scheduleLocations->first()->id }}">
                                                    @else
                                                        <label class="schedule-add-location">Lokasi
                                                            <select name="work_location_id" required>
                                                                @foreach($scheduleLocations as $location)
                                                                    <option value="{{ $location->id }}" {{ (int) $location->id === $defaultScheduleLocationId ? 'selected' : '' }}>{{ $location->name }}</option>
                                                                @endforeach
                                                            </select>
                                                        </label>
                                                    @endif
                                                @foreach($quickScheduleShifts as $quickScheduleShift)
                                                    @if($quickScheduleShift->shift)
                                                        <button type="submit" name="shift_id" value="{{ $quickScheduleShift->shift->id }}">
                                                            {{ $quickScheduleShift->label }}
                                                            <small>{{ substr($quickScheduleShift->shift->start_time, 0, 5) }}–{{ substr($quickScheduleShift->shift->end_time, 0, 5) }}</small>
                                                        </button>
                                                    @else
                                                        <span class="schedule-add-unavailable">{{ $quickScheduleShift->label }} · belum diatur</span>
                                                    @endif
                                                @endforeach
                                                </form>
                                            </div>
                                        </div>
                                    @else
                                        <span class="muted">—</span>
                                    @endif
                                @elseif($employee->is_active)
                                    <small class="table-sub">Belum dijadwalkan</small>
                                @else
                                    <span class="muted">—</span>
                                @endif
                            </td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="8" class="empty-state">Belum ada karyawan.</td></tr>
                @endforelse
            </tbody></table>
        </div>
    </article>
    <article class="card section-card">
        <div class="card-heading"><div><h2>Rincian Jadwal Minggu Ini</h2><p>Buka Ubah untuk mengganti shift atau lokasi pada tanggal yang sama.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>Tanggal kerja</th><th>Karyawan</th><th>Shift</th><th>Waktu terjadwal</th><th>Lokasi</th><th>Aksi</th></tr></thead><tbody>
            @forelse($schedules as $row)
                @php
                    $employeesActive = $employees->where('is_active', true);
                    $shiftsActive = $shifts->where('is_active', true);
                    $locationsActive = $scheduleLocations;
                    $hasActiveEmployee = $employeesActive->contains(fn ($employee) => (int) $employee->id === (int) $row->user_id);
                    $hasActiveShift = $shiftsActive->contains(fn ($shift) => (int) $shift->id === (int) $row->shift_id);
                    $hasActiveLocation = $locationsActive->contains(fn ($location) => (int) $location->id === (int) $row->work_location_id);
                    $selectedLocationId = $hasActiveLocation ? (int) $row->work_location_id : $defaultScheduleLocationId;
                @endphp
                <tr id="schedule-{{ $row->id }}"><td>{{ \Carbon\Carbon::parse($row->work_date)->format('d M Y') }}</td><td>{{ $row->employee_name }}@if($row->schedule_change_notice_at)<small class="table-sub"><span class="pill pill-gold">ADA PEMBARUAN JADWAL</span></small>@endif</td><td>{{ $row->shift_name }}</td><td>{{ \Carbon\Carbon::parse($row->scheduled_start_at)->format('d/m H:i') }} — {{ \Carbon\Carbon::parse($row->scheduled_end_at)->format('d/m H:i') }}</td><td>{{ $row->location_name }}</td>
                    <td>
                        @if($row->attendance_id)
                            <span class="pill pill-muted">JADWAL TERKUNCI</span>
                        @else
                            <details class="schedule-edit"><summary class="button button-small button-outline">Ubah</summary>
                        <form class="form-grid" method="post" action="{{ route('hr.schedules.update', $row->id) }}">@csrf @method('PUT')
                            <label>Karyawan<select name="user_id" required><option value="" disabled {{ $hasActiveEmployee ? '' : 'selected' }}>Pilih karyawan aktif</option>@foreach($employeesActive as $employee)<option value="{{ $employee->id }}" {{ (int) $row->user_id === (int) $employee->id ? 'selected' : '' }}>{{ $employee->name }}</option>@endforeach</select></label>
                            <label>Tanggal<input type="date" name="work_date" value="{{ $row->work_date }}" required></label>
                            <label>Shift<select name="shift_id" required><option value="" disabled {{ $hasActiveShift ? '' : 'selected' }}>Pilih shift aktif</option>@foreach($shiftsActive as $shift)<option value="{{ $shift->id }}" {{ (int) $row->shift_id === (int) $shift->id ? 'selected' : '' }}>{{ $shift->name }}</option>@endforeach</select></label>
                            <label>Lokasi
                                @if($locationsActive->count() === 1)
                                    <input type="text" value="{{ $locationsActive->first()->name }}" readonly>
                                    <input type="hidden" name="work_location_id" value="{{ $locationsActive->first()->id }}">
                                @elseif($locationsActive->isNotEmpty())
                                    <select name="work_location_id" required>
                                        @foreach($locationsActive as $location)
                                            <option value="{{ $location->id }}" {{ (int) $location->id === $selectedLocationId ? 'selected' : '' }}>{{ $location->name }}</option>
                                        @endforeach
                                    </select>
                                @else
                                    <input type="text" value="Lokasi belum diatur" readonly>
                                @endif
                            </label>
                            <button class="button button-primary" type="submit">Simpan Perubahan</button>
                        </form>
                            </details>
                        @endif
                        <form method="post" action="{{ route('hr.schedules.destroy', $row->id) }}" data-confirm="Hapus jadwal {{ $row->employee_name }} tanggal {{ \Carbon\Carbon::parse($row->work_date)->format('d M Y') }} beserta absensi dan koreksi terkait? Tindakan ini permanen." onsubmit="return confirm(this.dataset.confirm)">@csrf @method('DELETE')
                            <button class="button button-small button-danger" type="submit">Hapus Jadwal</button>
                        </form>
                    </td></tr>
            @empty<tr><td colspan="6" class="empty-state">Belum ada jadwal.</td></tr>@endforelse
        </tbody></table></div>
    </article>
    <article class="card section-card">
        <div class="card-heading"><div><h2>Informasi Penjadwalan</h2><p>Catatan singkat untuk mengelola jadwal.</p></div></div>
        <div class="notice notice-soft">
            <p>Shift malam yang melewati tengah malam tercatat sampai hari berikutnya. Perubahan master shift hanya berlaku untuk jadwal baru.</p>
            <p>Satu karyawan hanya memiliki satu jadwal per tanggal. Untuk mengganti shift, gunakan <strong>Ubah</strong> pada rincian jadwal.</p>
        </div>
    </article>
@elseif($section === 'corrections')
    <article class="card section-card">
        <div class="card-heading"><div><h2>Pengajuan Koreksi & Approval</h2><p>Keputusan akan mencatat waktu dan akun HR pada audit trail.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>Karyawan / tanggal</th><th>Komponen</th><th>Nilai lama → permintaan</th><th>Alasan</th><th>Status / aksi</th></tr></thead><tbody>
            @forelse($corrections as $correction)
                <tr><td><strong>{{ $correction->employee_name }}</strong><small class="table-sub">{{ \Carbon\Carbon::parse($correction->work_date)->format('d M Y') }}</small></td>
                    <td>{{ str_replace('_at', '', $correction->field) }}</td>
                    <td>{{ $correction->old_value ? \Carbon\Carbon::parse($correction->old_value)->format('d/m H:i') : 'Kosong' }} → <strong>{{ \Carbon\Carbon::parse($correction->requested_value)->format('d/m H:i') }}</strong></td>
                    <td>{{ $correction->reason }}
                        @if($correction->reviewer_name)<small class="table-sub">Diproses {{ $correction->reviewer_name }} · {{ \Carbon\Carbon::parse($correction->reviewed_at)->format('d/m/Y H:i') }}</small>@endif
                        @if($correction->review_note)<small class="table-sub">Catatan HR: {{ $correction->review_note }}</small>@endif
                    </td>
                    <td>
                        @if($correction->status === 'pending')
                            <form class="decision-form" method="post" action="{{ route('hr.corrections.decide', $correction->id) }}">@csrf
                                <input name="review_note" placeholder="Catatan (opsional)">
                                <button class="button button-small button-primary" name="decision" value="approved">Setujui</button>
                                <button class="button button-small button-danger" name="decision" value="rejected">Tolak</button>
                            </form>
                        @else
                            <span class="pill {{ $correction->status === 'approved' ? 'pill-green' : 'pill-red' }}">{{ strtoupper($correction->status) }}</span>
                        @endif
                        <form method="post" action="{{ route('hr.corrections.destroy', $correction->id) }}" data-confirm="Hapus permanen pengajuan koreksi ini? Waktu absensi yang sudah disetujui tidak berubah." onsubmit="return confirm(this.dataset.confirm)">@csrf @method('DELETE')
                            <button class="button button-small button-danger" type="submit">Hapus Pengajuan</button>
                        </form>
                    </td></tr>
            @empty<tr><td colspan="5" class="empty-state">Belum ada pengajuan koreksi.</td></tr>@endforelse
        </tbody></table></div>
    </article>
@elseif(in_array($section, ['attendance-recap', 'reports'], true))
    <article class="card section-card">
        <div class="card-heading"><div><h2>Rekap Absensi</h2><p>Menampilkan jadwal, waktu absensi, keterlambatan, dan durasi kerja bersih untuk rentang yang dipilih.</p></div></div>
        @include('hr.partials.report-table', ['rows' => $reports, 'compact' => false])
    </article>
@elseif($section === 'employee-recap')
    <article class="card section-card">
        <div class="card-heading"><div><h2>Rekap per Karyawan</h2><p>Ringkasan jadwal, kehadiran, keterlambatan, dan total durasi kerja pada periode terpilih.</p></div></div>
        <div class="table-wrap"><table><thead><tr><th>Karyawan</th><th>Jadwal</th><th>Clock In</th><th>Absensi Lengkap</th><th>Hari Terlambat</th><th>Total Terlambat</th><th>Kerja Bersih</th></tr></thead><tbody>
            @forelse($employeeReports as $row)
                <tr>
                    <td>{{ $row->employee_name }}</td>
                    <td>{{ $row->scheduled_days }}</td>
                    <td>{{ $row->clocked_in_days }}</td>
                    <td>{{ $row->completed_days }}</td>
                    <td>{{ $row->late_days }}</td>
                    <td>{{ $row->late_minutes }} menit</td>
                    <td>{{ intdiv($row->net_minutes, 60) }}j {{ $row->net_minutes % 60 }}m</td>
                </tr>
            @empty
                <tr><td colspan="7" class="empty-state">Tidak ada jadwal pada rentang tanggal ini.</td></tr>
            @endforelse
        </tbody></table></div>
    </article>
@elseif($section === 'lateness')
    <article class="card section-card">
        <div class="card-heading"><div><h2>Perhitungan Keterlambatan</h2><p>Menampilkan Clock In yang melewati jadwal setelah toleransi shift diperhitungkan.</p></div></div>
        <div class="notice notice-soft"><strong>Rumus</strong><p>Menit terlambat = maksimal 0 dari (Clock In aktual − jadwal masuk − toleransi shift).</p></div>
        @include('hr.partials.lateness-table', ['rows' => $reports])
    </article>
@elseif($section === 'incomplete')
    <article class="card section-card">
        <div class="card-heading">
            <div><h2>Absensi Tidak Lengkap</h2><p>Catatan yang belum lengkap setelah shift selesai. Pengajuan perbaikan karyawan diproses melalui Koreksi Absensi.</p></div>
            <div class="exception-actions">
                <span class="pill pill-red">{{ $reports->filter(fn ($row) => $row->exception !== null)->count() }} PERLU DITINDAKLANJUTI</span>
                <a class="button button-small button-outline" href="{{ route('hr.home', ['section' => 'corrections']) }}">Buka Koreksi Absensi</a>
            </div>
        </div>
        <div class="table-wrap"><table><thead><tr><th>Tanggal</th><th>Karyawan</th><th>Shift</th><th>Log</th><th>Status</th></tr></thead><tbody>
            @forelse($reports->filter(fn ($row) => $row->exception !== null) as $row)
                <tr><td>{{ \Carbon\Carbon::parse($row->work_date)->format('d M Y') }}</td><td>{{ $row->employee_name }}</td><td>{{ $row->shift_name_snapshot }}</td>
                    <td>IN {{ $row->clock_in_at ? \Carbon\Carbon::parse($row->clock_in_at)->format('H:i') : '—' }} · OUT {{ $row->clock_out_at ? \Carbon\Carbon::parse($row->clock_out_at)->format('d/m H:i') : '—' }}</td>
                    <td><span class="pill pill-red">{{ $row->exception }}</span></td></tr>
            @empty<tr><td colspan="5" class="empty-state">Tidak ada absensi tidak lengkap pada periode ini.</td></tr>@endforelse
        </tbody></table></div>
    </article>
@endif
@endsection
