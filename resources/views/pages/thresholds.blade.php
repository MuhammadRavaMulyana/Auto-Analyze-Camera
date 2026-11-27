@extends('layouts.app', ['title' => 'Master Threshold Tool', 'page' => 'thresholds'])

@section('content')
<div class="filterbar">
    <div class="field">
        <label for="f-rev">Revisi program</label>
        <select class="select sm" id="f-rev" style="min-width:180px"></select>
    </div>
    <div class="field">
        <label>&nbsp;</label>
        <button class="btn sm" type="button" id="copy-btn"><x-icon name="copy" :size="14"/> Salin ke revisi baru</button>
    </div>
    <div class="field">
        <label>&nbsp;</label>
        <button class="btn sm" type="button" id="default-btn"><x-icon name="refresh" :size="14"/> Isi nilai default</button>
    </div>
    <span class="spacer"></span>
    <div class="field">
        <label>&nbsp;</label>
        <label class="note" style="display:flex;gap:8px;align-items:center;height:32px;cursor:pointer">
            <input type="checkbox" id="reanalyze" checked> Jalankan ulang analisa 7 hari data terakhir
        </label>
    </div>
    <div class="field">
        <label>&nbsp;</label>
        <button class="btn sm btn-primary" type="button" id="save-btn"><x-icon name="save" :size="14"/> Simpan threshold</button>
    </div>
</div>

<section class="panel">
    <x-section num="01" title="Threshold 20 Tool"/>
    <div class="callout" style="margin-bottom:14px">
        <x-icon name="info" :size="16"/>
        <div>Threshold dipakai untuk garis batas di grafik, perhitungan <b>margin / mepet threshold (R3)</b>, dan <b>Cpk</b>.
        Isi sesuai setting VS Creator per revisi program (nilai awal hanyalah contoh). Judgement OK/NG tetap diambil dari kamera — website tidak mengubah judgement.</div>
    </div>
    <div class="table-wrap" id="thr-table"></div>
</section>
@endsection
