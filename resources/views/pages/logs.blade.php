@extends('layouts.app', ['title' => 'Data Logging Part', 'page' => 'logs'])

@section('content')
<div class="filterbar">
    <div class="field">
        <label for="f-date">Tanggal produksi</label>
        <select class="select sm" id="f-date" style="min-width:220px">
            <option value="">Semua tanggal</option>
            @foreach ($dates as $d)
                <option value="{{ $d['date'] }}" @selected($d['date'] === $latest)>{{ \Carbon\Carbon::parse($d['date'])->locale('id')->translatedFormat('D, d M Y') }} · {{ number_format($d['parts'], 0, ',', '.') }} part</option>
            @endforeach
        </select>
    </div>
    <div class="field">
        <label for="f-model">Model</label>
        <input class="input sm" id="f-model" placeholder="Semua model" style="width:150px">
    </div>
    <span class="spacer"></span>
    @if ($hasReference)
        <a class="btn sm" href="{{ route('logs', ['source' => 'prog38']) }}">Log PROG NO 38</a>
    @endif
    <div class="note" style="max-width:520px">Satu baris = satu part. Tool yang tidak jalan ditampilkan kosong (–), bukan nol. Klik baris untuk melihat nilai 20 tool &amp; jalur routing.</div>
</div>
<section class="panel">
    <x-section num="01" title="Data Logging Part"/>
    <div id="parts-table"></div>
</section>
@endsection
