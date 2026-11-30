@extends('layouts.app', ['title' => 'Parameter Monitoring', 'page' => 'monitoring'])


@section('content')
<div class="filterbar" id="filterbar">
    <div class="field">
        <label for="f-date">Tanggal produksi</label>
        <div style="display:flex;gap:6px">
            <button class="btn sm" type="button" id="f-prev" title="Tanggal sebelumnya"><x-icon name="chevron-left" :size="14"/></button>
            <select class="select sm" id="f-date" style="min-width:190px">
                @forelse ($dates as $d)
                    <option value="{{ $d['date'] }}" @selected($d['date'] === $date)>{{ \Carbon\Carbon::parse($d['date'])->locale('id')->translatedFormat('D, d M Y') }} · {{ number_format($d['parts'], 0, ',', '.') }} part</option>
                @empty
                    <option value="{{ $date }}">{{ $date }} (belum ada data)</option>
                @endforelse
            </select>
            <button class="btn sm" type="button" id="f-next" title="Tanggal berikutnya"><x-icon name="chevron-right" :size="14"/></button>
        </div>
    </div>
    <div class="field">
        <label>Periode</label>
        <div class="seg" id="f-scope">
            <button type="button" data-scope="shift1">Shift 1<small>07.30–20.00</small></button>
            <button type="button" data-scope="shift2">Shift 2<small>20.00–07.30</small></button>
            <button type="button" data-scope="day">Harian<small>2 shift</small></button>
        </div>
    </div>
    <div class="field">
        <label for="f-model">Model</label>
        <select class="select sm" id="f-model"><option value="*">Semua model</option></select>
    </div>
    <span class="spacer"></span>
    <a class="btn sm btn-primary" href="{{ route('monitoring.datum') }}"><x-icon name="activity" :size="15"/> Grafik Datum · PROG NO 38</a>
    <div class="field">
        <label>Export hasil grafik (periode ini)</label>
        <div style="display:flex;gap:6px">
            <button class="btn sm btn-success" type="button" data-export="xlsx"><x-icon name="file-spreadsheet" :size="15"/> Excel + grafik</button>
            <button class="btn sm" type="button" data-export="csv"><x-icon name="download" :size="15"/> CSV</button>
        </div>
    </div>
</div>

<section class="panel">
    <x-section num="01" title="Ringkasan Periode">
        <x-slot:actions><span id="scope-status"></span><span class="note" id="scope-range"></span></x-slot:actions>
    </x-section>
    <div class="kpi-row" id="kpis"></div>
    <div class="grid-2" style="margin-top:14px">
        <div class="card">
            <div class="card-head"><div><div class="card-title"><x-icon name="git-branch" :size="16"/> Komposisi routing SET</div><div class="card-sub">SET 2–4 tanpa verifikasi race (pantau R8)</div></div></div>
            <div id="set-bar"></div>
        </div>
        <div class="card">
            <div class="card-head"><div><div class="card-title"><x-icon name="layers" :size="16"/> Hasil sisi FRONT / REAR</div><div class="card-sub">OK* = AI Fail tetapi lebar race Pass (SET 1)</div></div></div>
            <div id="side-bars"></div>
        </div>
    </div>

</section>
@include('partials.analisa-tools')
@endsection

@push('data')
<script type="application/json" id="monitoring-config">{!! json_encode(['date' => $date, 'scope' => $scope, 'tool' => $tool]) !!}</script>
@endpush