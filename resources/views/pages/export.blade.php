@extends('layouts.app', ['title' => 'Export Hasil', 'page' => 'export'])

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
    <span class="spacer"></span>
    <div class="field">
        <label>&nbsp;</label>
        <button class="btn sm btn-primary" type="button" id="export-all"><x-icon name="file-spreadsheet" :size="15"/> Buat 3 file Excel sekaligus</button>
    </div>
</div>

<section class="panel">
    <x-section num="01" title="Export Hasil Grafik per Periode"/>
    <div class="grid-3" id="export-cards"></div>

    <x-section num="02" title="Isi File Excel"/>
    <div class="list-grid">
        @foreach ([
            ['Ringkasan', 'grid', 'acc-blue', 'Total part, OK / OK* / NG, yield, status, komposisi SET, tren per jam (grafik) — Harian membandingkan Shift 1 vs Shift 2.'],
            ['Statistik', 'table', 'acc-teal', 'Per tool: n, rata-rata, σ, min, maks, LCL/UCL ±3σ, threshold, Cpk, % mepet, judge NG, lonjakan R1.'],
            ['Grafik Nilai Part', 'ruler', 'acc-green', 'Run chart Edge Width (SWASH TO JIG, PART, PART 2, 8 race, intensity) + garis threshold & ±3σ.'],
            ['Grafik Posisi XY', 'crosshair', 'acc-orange', 'Run chart EDGE X & Y, peta centering X vs Y, dan selisih rata-rata per jig.'],
            ['Grafik AI', 'cpu', 'acc-purple', 'Run chart skor AI FRONT 1–4 / REAR 1–4 + distribusi kelas AI per tool.'],
            ['Temuan', 'alert-triangle', 'acc-red', 'Hasil auto analysis R1–R9 lengkap dengan dugaan penyebab.'],
            ['Data', 'database', 'acc-slate', 'Data mentah per part (waktu, shift, SET, hasil, nilai & judge 20 tool) dengan filter.'],
            ['CSV', 'file-text', 'acc-cyan', 'Opsi CSV berisi data mentah per part untuk diolah di aplikasi lain.'],
        ] as [$name, $ic, $acc, $desc])
            <div class="list-card {{ $acc }}">
                <span class="glow-box {{ $acc }}"><x-icon :name="$ic" :size="30"/></span>
                <div><h4>{{ $name }}</h4><p>{{ $desc }}</p></div>
            </div>
        @endforeach
    </div>

    <x-section num="03" title="Riwayat Export">
        <x-slot:actions><button class="btn sm" type="button" id="hist-refresh"><x-icon name="refresh" :size="14"/> Muat ulang</button></x-slot:actions>
    </x-section>
    <div class="table-wrap"><table class="tbl" id="export-history"></table></div>
</section>
@endsection

@push('data')
<script type="application/json" id="export-config">{!! json_encode(['date' => $date]) !!}</script>
@endpush
