@extends('layouts.app', ['title' => 'Data Logging · PROG NO 38'])

@section('content')
<section class="panel">
    <div class="card-head">
        <div>
            <h1 class="card-title">Data Logging · PROG NO 38</h1>
            <div class="card-sub">{{ $rows->total() }} rekaman dari sumber Grafik Datum. Log ini berisi waktu dan nilai register kamera.</div>
        </div>
        <div class="card-tools">
            <a class="btn sm btn-primary" href="{{ route('monitoring.datum') }}">Grafik Datum</a>
            <a class="btn sm" href="{{ route('logs', ['source' => 'parts']) }}">Data Logging Part</a>
        </div>
    </div>
    @php
        $columns = ['W0016' => 'EDGE X', 'W0018' => 'EDGE Y', 'W0062' => 'SWASH TO JIG',
            'W0064' => 'PART 1', 'W0066' => 'PART 2', 'W0068' => 'FRONT 1', 'W0078' => 'REAR 1'];
        $offsets = array_flip($registers);
    @endphp
    <div class="table-wrap">
        <table class="tbl">
            <thead><tr><th>#</th><th>Waktu kamera</th>
                @foreach ($columns as $label)<th class="r">{{ $label }}</th>@endforeach
                <th>Detail</th>
            </tr></thead>
            <tbody>
                @forelse ($rows as $index => $row)
                    <tr>
                        <td>{{ $index + 1 }}</td>
                        <td>{{ $row[0] }}</td>
                        @foreach ($columns as $register => $label)
                            <td class="r">{{ isset($offsets[$register]) ? ($row[$offsets[$register] + 1] ?: '–') : '–' }}</td>
                        @endforeach
                        <td>
                            <details>
                                <summary>Nilai register</summary>
                                <div class="kv">
                                    @foreach ($registers as $offset => $register)
                                        <div><div class="k">{{ $register }}</div><div class="v">{{ $row[$offset + 1] ?? '–' }}</div></div>
                                    @endforeach
                                </div>
                            </details>
                        </td>
                    </tr>
                @empty
                    <tr><td class="tbl-empty" colspan="{{ count($columns) + 3 }}">Tidak ada rekaman pada halaman ini.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <nav class="pager" aria-label="Halaman log PROG NO 38">
        <span>Halaman {{ $rows->currentPage() }} / {{ $rows->lastPage() }}</span>
        <div class="card-tools">
            @if ($rows->previousPageUrl())<a class="btn sm" href="{{ $rows->previousPageUrl() }}">Sebelumnya</a>@endif
            @if ($rows->nextPageUrl())<a class="btn sm" href="{{ $rows->nextPageUrl() }}">Berikutnya</a>@endif
        </div>
    </nav>
</section>
@endsection
