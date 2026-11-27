@extends('layouts.app', ['title' => 'Parameter Monitoring', 'page' => 'monitoring'])

@php
    $groups = \App\Support\CameraRegistry::groups();
    $tools = \App\Support\CameraRegistry::tools();
@endphp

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

    {{-- ======================================================= NILAI PART --}}
    <x-section num="02" title="Nilai Part · Edge Width" id="part"/>
    <div class="tool-chips" id="part-tools" style="margin-bottom:12px">
        @foreach (['routing', 'race', 'tambahan'] as $g)
            <div class="tool-chip-group"><span>{{ $groups[$g] }}</span>
                @foreach ($tools as $t)
                    @if ($t['group'] === $g)
                        <button type="button" class="tool-chip" data-tool="{{ $t['code'] }}"><span class="dot"></span>{{ $t['label'] }}</button>
                    @endif
                @endforeach
            </div>
        @endforeach
    </div>
    <div class="card" id="part-card">
        <div class="card-head">
            <div><div class="card-title" id="part-title"><x-icon name="ruler" :size="16"/> —</div><div class="card-sub" id="part-sub"></div></div>
            <div class="card-tools">
                <button class="btn xs" type="button" data-png="part-run"><x-icon name="image" :size="13"/> PNG</button>
            </div>
        </div>
        <div class="grid-chart-hist">
            <div>
                <div class="chart-box lg"><canvas id="part-run"></canvas></div>
                <div id="part-legend"></div>
            </div>
            <div>
                <div class="card-sub" style="margin-bottom:6px">Distribusi &amp; margin ke threshold</div>
                <div class="chart-box md"><canvas id="part-hist"></canvas></div>
                <div class="tiles" id="part-tiles" style="margin-top:12px"></div>
            </div>
        </div>
        <div class="findings-inline" id="part-findings"></div>
    </div>

    {{-- ======================================================= POSISI X Y --}}
    <x-section num="03" title="Posisi X, Y · EDGE" id="xy"/>
    <div class="grid-2">
        <div class="card">
            <div class="card-head">
                <div><div class="card-title"><x-icon name="crosshair" :size="16"/> Posisi X</div><div class="card-sub" id="x-sub"></div></div>
                <button class="btn xs" type="button" data-png="x-run"><x-icon name="image" :size="13"/> PNG</button>
            </div>
            <div class="chart-box"><canvas id="x-run"></canvas></div>
            <div class="tiles" id="x-tiles" style="margin-top:12px"></div>
        </div>
        <div class="card">
            <div class="card-head">
                <div><div class="card-title"><x-icon name="crosshair" :size="16"/> Posisi Y</div><div class="card-sub" id="y-sub"></div></div>
                <button class="btn xs" type="button" data-png="y-run"><x-icon name="image" :size="13"/> PNG</button>
            </div>
            <div class="chart-box"><canvas id="y-run"></canvas></div>
            <div class="tiles" id="y-tiles" style="margin-top:12px"></div>
        </div>
    </div>
    <div id="xy-legend" style="margin-top:8px"></div>
    <div class="grid-2" style="margin-top:16px">
        <div class="card">
            <div class="card-head">
                <div><div class="card-title"><x-icon name="crosshair" :size="16"/> Peta centering X vs Y</div><div class="card-sub">Kotak merah = batas threshold EDGE</div></div>
                <button class="btn xs" type="button" data-png="xy-scatter"><x-icon name="image" :size="13"/> PNG</button>
            </div>
            <div class="chart-box lg"><canvas id="xy-scatter"></canvas></div>
        </div>
        <div class="card">
            <div class="card-head">
                <div><div class="card-title"><x-icon name="bar-chart" :size="16"/> Selisih rata-rata per jig</div><div class="card-sub">Rata-rata jig − rata-rata semua jig (pola centering, R5)</div></div>
                <div class="card-tools">
                    <button class="btn xs" type="button" id="jig-table-toggle"><x-icon name="table" :size="13"/> Tabel</button>
                    <button class="btn xs" type="button" data-png="jig-bar"><x-icon name="image" :size="13"/> PNG</button>
                </div>
            </div>
            <div class="chart-box lg" id="jig-chart-box"><canvas id="jig-bar"></canvas></div>
            <div class="table-wrap hidden" id="jig-table" style="max-height:380px"></div>
            <div id="jig-legend"></div>
        </div>
    </div>
    <div class="findings-inline" id="xy-findings"></div>

    {{-- ======================================================= AI --}}
    <x-section num="04" title="AI Classification" id="ai"/>
    <div class="tool-chips" id="ai-tools" style="margin-bottom:12px">
        @foreach (['FRONT', 'REAR'] as $side)
            <div class="tool-chip-group"><span>{{ $side }}</span>
                @foreach ($tools as $t)
                    @if ($t['group'] === 'ai' && str_starts_with($t['code'], $side))
                        <button type="button" class="tool-chip" data-tool="{{ $t['code'] }}" title="Jalan saat {{ $t['runs_when'] }}"><span class="dot"></span>{{ $t['label'] }} <small class="muted">SET {{ $t['set'] }}</small></button>
                    @endif
                @endforeach
            </div>
        @endforeach
    </div>
    <div class="card">
        <div class="card-head">
            <div><div class="card-title" id="ai-title"><x-icon name="cpu" :size="16"/> —</div><div class="card-sub" id="ai-sub"></div></div>
            <button class="btn xs" type="button" data-png="ai-run"><x-icon name="image" :size="13"/> PNG</button>
        </div>
        <div class="grid-chart-hist">
            <div>
                <div class="chart-box lg"><canvas id="ai-run"></canvas></div>
                <div id="ai-legend"></div>
            </div>
            <div>
                <div class="card-sub" style="margin-bottom:6px">Distribusi skor</div>
                <div class="chart-box md"><canvas id="ai-hist"></canvas></div>
                <div class="tiles" id="ai-tiles" style="margin-top:12px"></div>
            </div>
        </div>
        <div class="findings-inline" id="ai-findings"></div>
    </div>
    <div class="grid-2" style="margin-top:16px">
        <div class="card">
            <div class="card-head"><div><div class="card-title"><x-icon name="layers" :size="16"/> Kelas AI per tool</div><div class="card-sub">Jumlah prediksi per kelas (periode ini)</div></div></div>
            <div id="ai-classes"></div>
        </div>
        <div class="card">
            <div class="card-head"><div><div class="card-title"><x-icon name="activity" :size="16"/> Kesehatan AI per SET</div><div class="card-sub">Skor rata-rata &amp; hasil sisi per SET</div></div></div>
            <div class="table-wrap" id="ai-health"></div>
        </div>
    </div>
</section>
@endsection

@push('data')
<script type="application/json" id="monitoring-config">{!! json_encode(['date' => $date, 'scope' => $scope, 'tool' => $tool]) !!}</script>
@endpush
