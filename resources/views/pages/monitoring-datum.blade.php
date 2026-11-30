@extends('layouts.app', ['title' => 'Grafik Datum', 'page' => 'monitoring-datum'])

@section('content')
<section class="panel stack">
    <div class="card-head">
        <div>
            <h1 class="card-title">Grafik Datum · PROG NO 38</h1>
            <div class="card-sub" id="datum-source"></div>
        </div>
        <a class="btn sm btn-primary" href="{{ route('monitoring') }}"><x-icon name="chevron-left" :size="15"/> Parameter Monitoring</a>
    </div>

    @if (!empty($log['rows']))
        <div class="toolbar">
            <div class="field">
                <label for="datum-tool">Tool</label>
                <select class="select sm" id="datum-tool"></select>
            </div>
            <div class="field">
                <label for="datum-register">Metrik / register</label>
                <select class="select sm" id="datum-register"></select>
            </div>
            <div class="field">
                <label for="datum-record">Waktu rekaman</label>
                <select class="select sm" id="datum-record"></select>
            </div>
            <div class="field">
                <label for="datum-anomaly">Titik merah</label>
                <select class="select sm" id="datum-anomaly"></select>
            </div>
        </div>

        <div class="card">
            <div class="card-head">
                <div>
                    <h2 class="card-title" id="datum-series-title"></h2>
                    <div class="card-sub">Klik titik untuk melihat datum dan syarat jalan pada rekaman yang sama.</div>
                </div>
            </div>
            <div class="chart-box lg"><canvas id="datum-chart" role="img" aria-label="Grafik nilai register terhadap waktu"></canvas></div>
            <div id="datum-legend"></div>
        </div>

        <div class="card" id="datum-detail" aria-live="polite"></div>

        <p class="note">Grafik mengikuti nilai dan pemetaan pada Analisa Kamera.html. Nilai nol dilewati per register. Titik merah berada di luar median ± 2 simpangan baku. Tanda naik atau turun pada detail dibandingkan dengan rata-rata.</p>
    @else
        <p class="note">Log PROG NO 38 belum tersedia.</p>
    @endif
</section>
@endsection

@push('data')
<script type="application/json" id="datum-log">@json($log)</script>
@endpush
