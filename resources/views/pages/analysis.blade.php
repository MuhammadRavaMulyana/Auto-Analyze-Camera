@extends('layouts.app', ['title' => 'Analisa Shift & Harian', 'page' => 'analysis'])

@section('content')
<div class="filterbar">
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
        <label for="f-model">Model</label>
        <select class="select sm" id="f-model"><option value="*">Semua model</option></select>
    </div>
    <div class="field">
        <label>&nbsp;</label>
        <div class="note" style="height:32px;display:flex;align-items:center">1 hari produksi = Shift 1 (07.30–20.00) + Shift 2 (20.00–07.30 hari berikutnya)</div>
    </div>
    <span class="spacer"></span>
    <div class="field">
        <label>&nbsp;</label>
        <button class="btn sm btn-primary" type="button" id="run-btn"><x-icon name="play" :size="14"/> Jalankan ulang analisa</button>
    </div>
</div>

<section class="panel">
    <x-section num="01" title="Ringkasan 1 Hari = 2 Shift">
        <x-slot:actions><span class="note" id="baseline-note"></span></x-slot:actions>
    </x-section>
    <div class="grid-3" id="scope-cards"></div>

    <x-section num="02" title="Tren Per Jam (07.30 → 07.30)">
        <x-slot:actions>
            <button class="btn sm" type="button" id="hourly-table-toggle"><x-icon name="table" :size="14"/> Tabel</button>
        </x-slot:actions>
    </x-section>
    <div id="hourly-charts" class="grid-2">
        <div class="card">
            <div class="card-head">
                <div><div class="card-title"><x-icon name="bar-chart" :size="16"/> Part per jam</div><div class="card-sub">Bertumpuk: OK / OK* / NG — area abu-abu = Shift 2</div></div>
                <button class="btn xs" type="button" data-png="hourly-parts"><x-icon name="image" :size="13"/> PNG</button>
            </div>
            <div class="chart-box"><canvas id="hourly-parts"></canvas></div>
            <div id="hourly-parts-legend"></div>
        </div>
        <div class="card">
            <div class="card-head">
                <div><div class="card-title"><x-icon name="alert-triangle" :size="16"/> OK* &amp; NG per jam</div><div class="card-sub">Jumlah part per jam — skala sendiri supaya kejadian kecil terlihat</div></div>
                <button class="btn xs" type="button" data-png="hourly-defects"><x-icon name="image" :size="13"/> PNG</button>
            </div>
            <div class="chart-box"><canvas id="hourly-defects"></canvas></div>
            <div id="hourly-defects-legend"></div>
        </div>
    </div>
    <div class="table-wrap hidden" id="hourly-table" style="max-height:520px"></div>

    <x-section num="03" title="Perbandingan Parameter per Shift">
        <x-slot:actions>
            <select class="select sm" id="stat-group" aria-label="Kelompok tool">
                <option value="">Semua kelompok</option>
                <option value="posisi">Posisi</option>
                <option value="routing">Routing</option>
                <option value="ai">AI Classification</option>
                <option value="race">Race</option>
                <option value="tambahan">Tambahan</option>
            </select>
        </x-slot:actions>
    </x-section>
    <div class="table-wrap tall" id="stats-table"></div>
    <div class="note" style="margin-top:8px">Rata-rata, σ, dan Cpk dihitung dari populasi judge OK tiap tool. Δ = (Shift 2 − Shift 1) / σ harian — sorotan kuning bila |Δ| &gt; 1σ (aturan R6). Klik baris untuk membuka grafiknya.</div>

    <x-section num="04" title="Temuan Auto Analysis (R1–R9)" id="findings">
        <x-slot:actions>
            <div class="seg" id="find-scope">
                <button type="button" data-v="" class="active">Semua</button>
                <button type="button" data-v="shift1">Shift 1</button>
                <button type="button" data-v="shift2">Shift 2</button>
                <button type="button" data-v="day">Harian</button>
            </div>
            <select class="select sm" id="find-sev" aria-label="Severity">
                <option value="">Semua tingkat</option>
                <option value="critical">Kritis</option>
                <option value="warning">Perlu dicek</option>
                <option value="info">Info</option>
            </select>
        </x-slot:actions>
    </x-section>
    <div id="findings-list"></div>

    <x-section num="05" title="Baseline &amp; Aturan Analisa" id="rules"/>
    <div class="grid-main-side">
        <div class="table-wrap">
            <table class="tbl">
                <thead><tr><th>Kode</th><th>Aturan</th><th>Kondisi pemicu</th><th>Dugaan penyebab</th></tr></thead>
                <tbody>
                @foreach ($rules as $code => $r)
                    <tr>
                        <td><span class="chip chip-set">{{ $code }}</span></td>
                        <td><b>{{ $r['name'] }}</b></td>
                        <td style="white-space:normal">{{ $r['condition'] }}</td>
                        <td style="white-space:normal">{{ $r['cause'] }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <div class="card">
            <div class="card-title" style="margin-bottom:10px"><x-icon name="database" :size="16"/> Baseline &amp; catatan engine</div>
            <div id="engine-notes" class="note"></div>
            <div class="hr"></div>
            <div class="note">
                Baseline = data <b>{{ $settings['baseline_days'] ?? 14 }} hari</b> sebelumnya (minimal {{ $settings['baseline_min_parts'] ?? 200 }} part; untuk analisa per shift dipakai shift yang sama).
                Angka pemicu adalah usulan awal PRD dan dapat disetel di <b>analyzer/config/settings.json</b> saat trial.
                R1 menandai lonjakan bila jumlahnya melebihi tingkat normal 3σ secara signifikan atau ada lonjakan ekstrem ≥5σ;
                nilai Fail pada tool routing dihitung terpisah karena artinya pindah SET.
            </div>
        </div>
    </div>
</section>
@endsection

@push('data')
<script type="application/json" id="analysis-config">{!! json_encode(['date' => $date]) !!}</script>
@endpush
