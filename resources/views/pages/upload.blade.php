@extends('layouts.app', ['title' => 'Upload & Logging Data Kamera', 'page' => 'upload'])

@section('content')
<section class="panel">
    <x-section num="01" title="Upload File Kamera"/>
    <div class="grid-main-side">
        <div>
            <div class="dropzone" id="dropzone" tabindex="0" role="button" aria-label="Pilih atau tarik file hasil kamera">
                <span class="glow-box acc-orange"><x-icon name="upload-cloud" :size="52" :stroke="1.8"/></span>
                <h3>Tarik &amp; lepas file hasil kamera di sini</h3>
                <p>atau <b style="color:var(--ink)">klik untuk memilih file</b> — bisa beberapa file sekaligus, diproses berurutan.</p>
                <div class="formats">
                    @foreach ($extensions as $ext)
                        <span class="chip chip-muted">.{{ $ext }}</span>
                    @endforeach
                    <span class="chip chip-muted">maks {{ $maxMb }} MB / file</span>
                </div>
                <input type="file" id="file-input" class="hidden" multiple accept="{{ collect($extensions)->map(fn ($e) => '.'.$e)->implode(',') }}">
            </div>
            <div class="queue" id="queue"></div>
        </div>
        <div class="card">
            <div class="card-title" style="margin-bottom:10px"><x-icon name="info" :size="16"/> Alur proses</div>
            <ol class="note" style="margin:0;padding-left:18px;line-height:1.9">
                <li>File disimpan di server lalu dibaca engine <b>Python</b>.</li>
                <li>Delimiter, header, dan nama kolom dideteksi &amp; dipetakan ke 20 tool (alias + revisi program).</li>
                <li>Tanggal produksi &amp; shift dihitung (<b>Shift 1 07.30–20.00</b>, <b>Shift 2 20.00–07.30</b>).</li>
                <li>SET aktif, hasil FRONT/REAR (OK, OK*, NG) &amp; Total Status dihitung ulang (audit R9).</li>
                <li>Data disimpan ke <b>MySQL</b> (duplikat dilewati), lalu auto analysis R1–R9 berjalan.</li>
            </ol>
            <div class="hr"></div>
            <div class="note">Contoh file uji ada di folder <b>samples/</b> project. Format kolom yang dikenali dijelaskan di README.</div>
        </div>
    </div>

    <x-section num="02" title="Log Proses">
        <x-slot:actions>
            <button class="btn sm" type="button" id="log-copy"><x-icon name="copy" :size="14"/> Salin</button>
            <button class="btn sm" type="button" id="log-clear"><x-icon name="trash" :size="14"/> Bersihkan</button>
        </x-slot:actions>
    </x-section>
    <div class="grid-main-side">
        <div class="console" id="console" aria-live="polite">
            <div class="console-empty">Belum ada proses. Tarik file ke area di atas untuk mulai.</div>
        </div>
        <div class="card" id="summary-card">
            <div class="empty-state" style="padding:30px 10px">
                <span class="glow-box acc-slate"><x-icon name="file-text" :size="34"/></span>
                <h4>Ringkasan file</h4>
                <div class="note">Hasil pembacaan file akan muncul di sini.</div>
            </div>
        </div>
    </div>

    <x-section num="03" title="Data Logging" id="logging">
        <x-slot:actions><span class="note" id="logging-scope">—</span></x-slot:actions>
    </x-section>
    <div id="parts-table"></div>

    <x-section num="04" title="Riwayat Upload" id="history">
        <x-slot:actions>
            <button class="btn sm" type="button" id="history-refresh"><x-icon name="refresh" :size="14"/> Muat ulang</button>
        </x-slot:actions>
    </x-section>
    <div class="table-wrap"><table class="tbl" id="history-table"></table></div>
    <div class="pager" id="history-pager"></div>
</section>
@endsection

@push('data')
<script type="application/json" id="upload-config">{!! json_encode(['maxKb' => config('camera.upload_max_kb'), 'extensions' => $extensions, 'url' => route('upload.store')]) !!}</script>
@endpush
