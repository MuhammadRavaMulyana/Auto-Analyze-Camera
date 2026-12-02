@extends('layouts.app', ['title' => 'Upload & Logging Data Mesin', 'page' => 'upload'])

@section('content')
<section class="panel">
    {{-- ======================================================= 01 UPLOAD --}}
    <x-section num="01" title="Upload Log Mesin"/>
    <div class="grid-main-side up-top">
        <div>
            <div class="dropzone" id="dropzone" tabindex="0" role="button" aria-label="Tarik folder atau file log mesin ke sini">
                <span class="glow-box acc-orange"><x-icon name="upload-cloud" :size="52" :stroke="1.8"/></span>
                <h3>Tarik &amp; lepas folder atau file log mesin di sini</h3>
                <p>Bisa folder utama (mis. <b>Line1</b>), folder pos, folder log, beberapa file sekaligus (Ctrl + A), atau satu file.</p>
                <div class="dz-actions">
                    <button class="btn btn-primary" type="button" id="pick-folder"><x-icon name="layers" :size="15"/> Pilih folder</button>
                    <button class="btn" type="button" id="pick-files"><x-icon name="file" :size="15"/> Pilih file</button>
                </div>
                <div class="formats" style="margin-top:12px">
                    <span class="chip chip-muted">.csv</span><span class="chip chip-muted">.txt</span><span class="chip chip-muted">.xlsx</span><span class="chip chip-muted">.xlsm</span>
                </div>
                <div class="dz-hint">Pos &amp; log dikenali otomatis dari nama folder / isi file, lalu file di-rename ke standar
                    <b>POS_MC{log}_{B|R|P|C}_yymmdd</b> dan diberi kolom <b>kode</b> (10–53) sebelum masuk database.</div>
                <input type="file" id="input-files" class="hidden" multiple accept=".csv,.txt,.xlsx,.xlsm">
                <input type="file" id="input-folder" class="hidden" webkitdirectory directory multiple>
            </div>
            <div id="upload-progress" class="up-progress hidden">
                <div class="row"><span id="up-stage">Menyiapkan…</span><span id="up-count"></span></div>
                <div class="bar"><span id="up-bar"></span></div>
            </div>
        </div>
        <div class="card" id="batch-summary">
            <div class="empty-state" style="padding:26px 10px">
                <span class="glow-box acc-slate"><x-icon name="file-text" :size="34"/></span>
                <h4>Ringkasan upload</h4>
                <div class="note">Setelah upload, di sini tampil pos &amp; log yang terbaca (kode 10–53).</div>
            </div>
        </div>
    </div>
    {{-- peringatan & serial per tanggal: lebar penuh (tidak menyisakan ruang kosong) --}}
    <div class="batch-detail" id="batch-detail"></div>
    <div class="file-results" id="file-results"></div>
    <details class="rules" id="raw-log-wrap" style="margin-top:12px">
        <summary><x-icon name="terminal" :size="15"/> Log proses lengkap</summary>
        <div class="console" id="console" style="height:280px;margin-top:10px"><div class="console-empty">Belum ada proses.</div></div>
    </details>

    {{-- ======================================================= 02 TRACING --}}
    <x-section num="02" title="Tracing Serial Number" id="tracing">
        <x-slot:actions>
            <details class="rules"><summary class="note"><x-icon name="info" :size="14"/> Arti kode 10–53 &amp; warna</summary>
                <div class="legend-codes" id="code-legend" style="margin-top:8px;max-width:620px"></div>
            </details>
        </x-slot:actions>
    </x-section>
    <div class="trace-search">
        <div class="field">
            <label for="trace-q">Serial number / DC code</label>
            <input class="input big" id="trace-q" placeholder="mis. 0446 atau dc:127" autocomplete="off">
        </div>
        <div class="field">
            <label for="trace-date">Tanggal QR</label>
            <select class="select" id="trace-date" style="min-width:190px"><option value="">Semua tanggal</option></select>
        </div>
        <div class="field">
            <label for="trace-shift">Shift</label>
            <select class="select" id="trace-shift" style="min-width:170px">
                <option value="">Semua shift</option><option value="1">Shift 1 (07.30–20.00)</option><option value="2">Shift 2 (20.00–07.30)</option>
            </select>
        </div>
        <button class="btn btn-primary" type="button" id="trace-go" style="height:46px"><x-icon name="search" :size="16"/> Trace</button>
    </div>
    <div id="trace-result" style="margin-top:16px"></div>

    <div class="card" style="margin-top:16px">
        <div class="card-head">
            <div><div class="card-title"><x-icon name="filter" :size="16"/> Drill per kode</div>
                <div class="card-sub">Klik kode untuk melihat serial yang tercatat (atau tidak tercatat) di pos &amp; log tersebut</div></div>
            <div class="card-tools">
                <select class="select sm" id="drill-date"></select>
                <div class="seg" id="drill-shift"><button type="button" data-v="" class="active">Semua shift</button><button type="button" data-v="1">Shift 1</button><button type="button" data-v="2">Shift 2</button></div>
                <div class="seg" id="drill-mode"><button type="button" data-v="ada" class="active">Ada di kode</button><button type="button" data-v="tidak">Tidak ada di kode</button></div>
            </div>
        </div>
        <div class="drill-grid" id="drill-grid"></div>
        <div id="drill-result" style="margin-top:12px"></div>
    </div>

    {{-- ======================================================= 03 DATA TRACKING --}}
    <x-section num="03" title="Data Logging (Tracking)" id="logging">
        <x-slot:actions>
            <button class="btn sm btn-success" type="button" id="trk-export"><x-icon name="file-spreadsheet" :size="14"/> Export Excel (format Log Tracking + resume)</button>
        </x-slot:actions>
    </x-section>
    <div class="toolbar" style="margin-bottom:10px" id="trk-summary"></div>
    <div class="toolbar" style="margin-bottom:10px">
        <select class="select sm" id="trk-date" aria-label="Tanggal QR"></select>
        <select class="select sm" id="trk-shift" aria-label="Shift">
            <option value="">Semua shift</option><option value="1">Shift 1 (07.30–20.00)</option><option value="2">Shift 2 (20.00–07.30)</option>
        </select>
        <select class="select sm" id="trk-status" aria-label="Status alur"><option value="">Semua status</option></select>
        <select class="select sm" id="trk-code" aria-label="Filter kode"><option value="">Semua kode</option></select>
        <select class="select sm" id="trk-code-mode" aria-label="Mode filter kode"><option value="ada">ada di kode</option><option value="tidak">tidak ada di kode</option></select>
        <select class="select sm" id="trk-sort" aria-label="Urutan"><option value="first">Urut jam masuk</option><option value="first_desc">Terbaru dulu</option><option value="serial">Urut serial</option></select>
        <select class="select sm" id="trk-per" aria-label="Baris per halaman"><option>25</option><option>50</option><option>100</option></select>
    </div>
    <div class="toolbar trk-multi" style="margin-bottom:10px">
        <textarea class="input" id="trk-q" rows="1" placeholder="Cari serial / DC code — bisa banyak sekaligus: 2115, 2140 2174 (pisahkan koma / spasi / baris baru) atau dc:401"></textarea>
        <span class="note" id="trk-q-info"></span>
    </div>
    <div class="toolbar" style="margin-bottom:10px"><span class="note">Kolom pos:</span><div class="tool-chips" id="trk-cols"></div><div id="trk-legend"></div></div>
    <div id="trk-notfound"></div>
    <div class="table-wrap tall" id="trk-table"></div>
    <div class="pager" id="trk-pager"></div>

    {{-- ======================================================= 04 CHECKSHEET --}}
    <x-section num="04" title="Checksheet Masalah + Resume Sistem" id="checksheet">
        <x-slot:actions>
            <select class="select sm" id="cs-list" aria-label="Checksheet tersimpan" style="max-width:420px"></select>
            <button class="btn sm" type="button" id="cs-new"><x-icon name="plus" :size="14"/> Checksheet baru</button>
        </x-slot:actions>
    </x-section>
    <div class="cs-head">
        <div class="field"><label for="cs-line">LINE</label><input class="input sm" id="cs-line" value="COMP. ASSY LINE 1"></div>
        <div class="field"><label for="cs-date">TANGGAL</label><input class="input sm" id="cs-date" type="date"></div>
        <div class="field"><label for="cs-shift">SHIFT</label>
            <select class="select sm" id="cs-shift"><option value="1">Pagi (Shift 1)</option><option value="2">Malam (Shift 2)</option></select></div>
        <div class="field" style="flex:1"><label for="cs-title">Keterangan (opsional)</label><input class="input sm" id="cs-title" placeholder="mis. Checksheet leader shift malam"></div>
        <span class="note" id="cs-state"></span>
    </div>
    <div class="table-wrap cs-wrap">
        <table class="tbl cs-table">
            <thead><tr><th>NO</th><th>POS</th><th>PART NO</th><th>MODEL</th><th>SERIAL NUMBER</th><th>Qty</th><th>MASALAH</th><th>ACTION</th><th>Status</th><th>Resume sistem (analisa)</th><th></th></tr></thead>
            <tbody id="cs-body"></tbody>
        </table>
    </div>
    <div class="cs-actions">
        <button class="btn sm" type="button" id="cs-add"><x-icon name="plus" :size="14"/> Tambah baris</button>
        <div class="grow"></div>
        <button class="btn sm btn-danger" type="button" id="cs-delete"><x-icon name="trash" :size="14"/> Hapus</button>
        <button class="btn sm" type="button" id="cs-save"><x-icon name="save" :size="14"/> Simpan</button>
        <button class="btn sm btn-success" type="button" id="cs-export"><x-icon name="file-spreadsheet" :size="14"/> Download Excel</button>
        <button class="btn btn-primary" type="button" id="cs-resume"><x-icon name="zap" :size="15"/> Resume</button>
    </div>

    {{-- ======================================================= 05 RIWAYAT --}}
    <x-section num="05" title="Riwayat Upload" id="history">
        <x-slot:actions>
            <div class="tabs" id="hist-tabs"><button type="button" data-t="trace" class="active">Log mesin</button><button type="button" data-t="camera">Data kamera Vision AI</button></div>
            <button class="btn sm" type="button" id="history-refresh"><x-icon name="refresh" :size="14"/> Muat ulang</button>
        </x-slot:actions>
    </x-section>
    <div class="table-wrap"><table class="tbl" id="history-table"></table></div>
    <div class="pager" id="history-pager"></div>
</section>
@endsection
