@extends('layouts.app', ['title' => 'Camera Analysis Menu', 'page' => 'home'])

@php
    $n = fn ($v) => number_format((int) $v, 0, ',', '.');
    $day = $runs['day'] ?? null;
    $yield = $day['yield_pct'] ?? null;
    $statusLabel = ['normal' => 'Normal', 'perhatian' => 'Perhatian', 'kritis' => 'Kritis', 'kosong' => 'Belum ada data'];
    $sevCount = fn ($scope) => ($anomalies[$scope]['critical'] ?? 0) + ($anomalies[$scope]['warning'] ?? 0);
    $dateLabel = \Carbon\Carbon::parse($date)->locale('id')->translatedFormat('l, d M Y');
    $isToday = $date === $cur['prod_date'];
@endphp

@section('content')
<div class="home-grid">
    {{-- ======================================================== HERO KIRI --}}
    <section class="hero">
        <div class="hero-kicker">{{ $ui['line'] }} · Vision AI</div>
        <h1>Camera <span>Auto Analysis</span></h1>
        <p>Pantau nilai 20 tool kamera thrust bearing (Edge Position, Edge Width, AI Classification) per part,
           routing SET, dan hasil OK / OK* / NG — lengkap dengan analisa per shift dan harian.</p>

        <div class="hero-status">
            <div style="display:flex;justify-content:space-between;align-items:center;gap:8px">
                @if (! empty($engine['ok']))
                    <span class="pill-online">ONLINE</span>
                @else
                    <span class="pill-online pill-offline">ENGINE OFFLINE</span>
                @endif
                <span class="note" title="Engine Python & database">Py {{ $engine['python'] ?? '-' }} · {{ \Illuminate\Support\Str::before($engine['mysql'] ?? 'MySQL -', '-') }}</span>
            </div>

            <div class="hero-tile">
                <span class="glow-box acc-blue" style="width:58px;height:58px;border-radius:16px"><x-icon name="camera" :size="28"/></span>
                <div>
                    <div class="k">Part {{ $isToday ? 'hari ini' : 'tgl. '.\Carbon\Carbon::parse($date)->format('d-m-Y') }}</div>
                    <div class="v">{{ $n($day['parts_count'] ?? 0) }}</div>
                </div>
            </div>
            <div class="meter" title="Yield"><span style="width: {{ $yield !== null ? max(2, min(100, $yield)) : 0 }}%"></span></div>
            <div class="meter-row"><span>Yield (OK + OK*)</span><span>{{ $yield !== null ? number_format($yield, 2, ',', '.').'%' : '–' }}</span></div>

            <div class="hero-mini">
                <div><div class="k">Status</div><div class="v status-{{ $day['status'] ?? 'kosong' }}">{{ $statusLabel[$day['status'] ?? 'kosong'] }}</div></div>
                <div><div class="k">Shift berjalan</div><div class="v">Shift {{ $cur['shift'] }}</div></div>
                <div><div class="k">Total data</div><div class="v">{{ $n($totals->n ?? 0) }}</div></div>
                <div><div class="k">Hari produksi</div><div class="v">{{ $n($totals->days ?? 0) }}</div></div>
            </div>
        </div>
    </section>

    {{-- ======================================================== PANEL UTAMA --}}
    <section class="panel">
        <x-section num="01" title="Main Menu"/>
        <div class="menu-grid">
            <a href="{{ route('upload') }}" class="menu-card acc-orange">
                <h3>Upload &amp; Logging</h3>
                <span class="glow-box acc-orange"><x-icon name="upload-cloud" :size="54" :stroke="1.8"/></span>
                <p>Drag &amp; drop file CSV / Excel hasil kamera, data langsung terbaca dan tampil di log per part.</p>
            </a>
            <a href="{{ route('monitoring') }}" class="menu-card acc-green">
                <h3>Parameter Monitoring</h3>
                <span class="glow-box acc-green"><x-icon name="monitor-pulse" :size="54" :stroke="1.8"/></span>
                <p>Grafik nilai part, posisi X / Y, dan AI Classification lengkap dengan threshold &amp; batas ±3σ.</p>
            </a>
            <a href="{{ route('analysis') }}" class="menu-card acc-red">
                <h3>Analisa Shift &amp; Harian</h3>
                <span class="glow-box acc-red"><x-icon name="calendar-clock" :size="54" :stroke="1.8"/></span>
                <p>1 hari = 2 shift. Shift 1 07.30–20.00, Shift 2 20.00–07.30, plus auto analysis R1–R9.</p>
            </a>
            <a href="{{ route('export') }}" class="menu-card acc-teal">
                <h3>Export Hasil</h3>
                <span class="glow-box acc-teal"><x-icon name="file-spreadsheet" :size="54" :stroke="1.8"/></span>
                <p>Unduh hasil grafik per Shift 1, Shift 2, dan Harian (2 shift) ke Excel lengkap dengan grafik.</p>
            </a>
        </div>

        <x-section num="02" title="Resume {{ $isToday ? 'Hari Ini' : '' }}">
            <x-slot:actions><span class="note">Tanggal produksi {{ $dateLabel }}</span></x-slot:actions>
        </x-section>
        <div class="list-grid">
            @foreach (['shift1' => ['sun', 'acc-blue'], 'shift2' => ['moon', 'acc-purple'], 'day' => ['layers', 'acc-teal']] as $sc => [$ic, $acc])
                @php $r = $runs[$sc] ?? null; @endphp
                <a href="{{ route('analysis', ['date' => $date]) }}" class="list-card {{ $acc }}">
                    <span class="glow-box {{ $acc }}"><x-icon :name="$ic" :size="32"/></span>
                    <div style="min-width:0">
                        <h4>{{ \App\Support\CameraRegistry::scopeLabel($sc) }}</h4>
                        <p>{{ \App\Support\CameraRegistry::scopeRange($sc) }}</p>
                        @if ($r && $r['parts_count'] > 0)
                            <div style="display:flex;gap:6px;flex-wrap:wrap;margin-top:8px">
                                <span class="chip chip-muted">{{ $n($r['parts_count']) }} part</span>
                                <span class="chip chip-ok">OK {{ $n($r['ok_count']) }}</span>
                                <span class="chip chip-okstar">OK* {{ $n($r['okstar_count']) }}</span>
                                <span class="chip chip-ng">NG {{ $n($r['ng_count']) }}</span>
                            </div>
                        @else
                            <p style="margin-top:6px">Belum ada data.</p>
                        @endif
                    </div>
                </a>
            @endforeach
            <a href="{{ route('analysis', ['date' => $date]) }}" class="list-card acc-red">
                <span class="glow-box acc-red"><x-icon name="alert-triangle" :size="32"/></span>
                <div>
                    <h4>Temuan R1–R9</h4>
                    <p><span class="big">{{ $sevCount('day') }}</span> perlu dicek (harian)</p>
                    <p>Shift 1: {{ $sevCount('shift1') }} · Shift 2: {{ $sevCount('shift2') }} ·
                       Kritis: {{ $anomalies['day']['critical'] ?? 0 }}</p>
                </div>
            </a>
        </div>

        <x-section num="03" title="Master Data"/>
        <div class="list-grid">
            <a href="{{ route('thresholds') }}" class="list-card acc-purple">
                <span class="glow-box acc-purple"><x-icon name="sliders" :size="32"/></span>
                <div><h4>Threshold Tool</h4><p>Batas bawah/atas 20 tool per revisi program ({{ $thresholdRevs }} revisi).</p></div>
            </a>
            <a href="{{ route('upload') }}#history" class="list-card acc-orange">
                <span class="glow-box acc-orange"><x-icon name="history" :size="32"/></span>
                <div>
                    <h4>Riwayat Upload</h4>
                    <p>{{ $n($uploadsCount) }} file diproses.
                        @if ($lastUpload) Terakhir: {{ \Illuminate\Support\Str::limit($lastUpload->original_name, 26) }}@endif
                    </p>
                </div>
            </a>
            <a href="{{ route('logs') }}" class="list-card acc-teal">
                <span class="glow-box acc-teal"><x-icon name="database" :size="32"/></span>
                <div><h4>Data Logging Part</h4><p>{{ $n($totals->n ?? 0) }} part tersimpan di MySQL, cari per tanggal / shift / hasil.</p></div>
            </a>
            <a href="{{ route('analysis') }}#rules" class="list-card acc-yellow">
                <span class="glow-box acc-yellow"><x-icon name="git-branch" :size="32"/></span>
                <div><h4>Aturan Analisa</h4><p>9 aturan auto analysis + dugaan penyebab (oli, kerak, centering, lighting).</p></div>
            </a>
        </div>
    </section>
</div>
@endsection
