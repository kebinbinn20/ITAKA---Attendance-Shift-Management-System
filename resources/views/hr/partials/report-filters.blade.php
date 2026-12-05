<article class="card section-card">
    <div class="card-heading"><div><h2>Filter Rentang Tanggal</h2><p>Periode laporan {{ \Carbon\Carbon::parse($dari)->format('d M Y') }} – {{ \Carbon\Carbon::parse($sampai)->format('d M Y') }}.</p></div></div>
    <form class="filter-form" method="get" action="{{ route('hr.home', ['section' => $section]) }}">
        <label>Dari tanggal<input type="date" name="from" value="{{ $dari }}" required></label>
        <label>Sampai tanggal<input type="date" name="to" value="{{ $sampai }}" required></label>
        <button class="button button-primary" type="submit">Tampilkan</button>
        @if($showExport)
            <a class="button button-outline" href="{{ route('hr.reports.export', ['from' => $dari, 'to' => $sampai]) }}">↓ Export CSV</a>
        @endif
    </form>
</article>
