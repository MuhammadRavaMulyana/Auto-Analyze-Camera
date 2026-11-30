{{-- Analisa Kamera: grafik per tool (PROG NO 38). Data: public/data/prog38.csv atau public/data/prog38.json --}}
<section class="akt" id="aktRoot" data-csv="{{ asset('data/prog38.csv') }}" data-json="{{ asset('data/prog38.json') }}">
@verbatim
    <div class="akt-head">
        <div>
            <h2 class="akt-title">Grafik per Tool</h2>
            <p class="akt-sub" id="aktInfo" hidden>Memuat data…</p>
        </div>
        <div class="akt-filter" role="group" aria-label="Filter jumlah grafik">
            <button type="button" class="akt-chip is-on" data-f="all">Semua</button>
            <button type="button" class="akt-chip" data-f="3">3 grafik</button>
            <button type="button" class="akt-chip" data-f="2">2 grafik</button>
            <button type="button" class="akt-chip" data-f="1">1 grafik</button>
        </div>
    </div>

    <div id="aktList" class="akt-list"></div>
    <div id="aktTip" class="akt-tip" hidden></div>
    <div id="aktBack" class="akt-back" hidden></div>
    <div id="aktPanel" class="akt-panel" role="dialog" aria-modal="true" aria-labelledby="aktPTitle" hidden></div>
</section>

<style>
/* Bar filter halaman Visualisasi Data tidak ikut turun saat di-scroll */
.filterbar{position:static !important;top:auto !important}
.akt{--akt-navy:#e6edf3;--akt-ink:#e6edf3;--akt-mute:#8b98a5;--akt-line:#26313d;
     --akt-card:var(--card,#131a22);--akt-bg:var(--card-2,#0e141b);--akt-page:#0a0f14;--akt-blue:#4da3ff;--akt-red:#ff6b6b;--akt-accent:#38bdf8;
     --akt-b1:#64748b;--akt-b2:#3b82f6;--akt-b3:#22b8cf;
     font-family:inherit;color:var(--akt-ink);margin:0 0 24px;background:var(--akt-page);
     border-radius:14px;padding:20px}
.akt *{box-sizing:border-box}
.akt-head{display:flex;flex-wrap:wrap;gap:12px;align-items:flex-end;justify-content:space-between;margin-bottom:10px}
.akt-title{font-size:20px;font-weight:700;margin:0;color:var(--akt-navy)}
.akt-sub{margin:4px 0 0;font-size:13px;color:var(--akt-mute)}
.akt-filter{display:flex;flex-wrap:wrap;gap:6px}
.akt-chip{border:1px solid var(--akt-line);background:var(--akt-card);color:var(--akt-ink);border-radius:999px;
          padding:6px 12px;font-size:13px;cursor:pointer;font-family:inherit}
.akt-chip.is-on{background:var(--akt-accent);border-color:var(--akt-accent);color:#04121c;font-weight:700}
.akt-legend{display:flex;flex-wrap:wrap;gap:6px 16px;font-size:12px;color:var(--akt-mute);margin-bottom:14px}
.akt-legend span{display:inline-flex;align-items:center;gap:6px}
.akt-legend i{display:inline-block}
.akt-lg-line{width:18px;height:2px;background:var(--akt-blue)}
.akt-lg-avg{width:18px;border-top:2px dashed var(--akt-mute)}
.akt-lg-red{width:8px;height:8px;border-radius:50%;background:var(--akt-red)}
/* ===== Kartu tool: jarak lebih lebar + pembatas jelas antar tool ===== */
.akt-list{display:flex;flex-direction:column;gap:34px;margin-top:16px}
.akt-tool{background:var(--akt-card);border:1px solid var(--akt-line);border-radius:12px;padding:0 16px 14px;
          border-left:8px solid var(--akt-b1);overflow:hidden}
.akt-tool[data-n="2"]{border-left-color:var(--akt-b2)}
.akt-tool[data-n="3"]{border-left-color:var(--akt-b3)}
.akt-tool-head{display:flex;flex-wrap:wrap;align-items:center;gap:8px 12px;margin:0 -16px 14px;padding:14px 16px;
               background:#0e1620;border-bottom:3px solid var(--akt-b1)}
.akt-tool[data-n="2"] .akt-tool-head{border-bottom-color:var(--akt-b2)}
.akt-tool[data-n="3"] .akt-tool-head{border-bottom-color:var(--akt-b3)}
.akt-no{font-size:15px;font-weight:800;color:#b6c2ce;min-width:28px}
.akt-name{font-size:20px;font-weight:800;margin:0;color:#fff;letter-spacing:.2px}
.akt-badge{font-size:14px;font-weight:700;color:#fff;border-radius:999px;padding:4px 12px;background:var(--akt-b1)}
.akt-tool[data-n="2"] .akt-badge{background:var(--akt-b2)}
.akt-tool[data-n="3"] .akt-badge{background:var(--akt-b3)}
.akt-codes{font-size:15px;font-weight:600;color:#d3dde7;font-family:ui-monospace,Consolas,monospace;letter-spacing:.3px}
.akt-red-count{margin-left:auto;font-size:14px;font-weight:700;color:var(--akt-red)}
.akt-red-count.is-zero{color:var(--akt-mute);font-weight:400}
.akt-row{display:grid;gap:12px;grid-template-columns:minmax(0,1fr)}
.akt-chart{border:1px solid var(--akt-line);border-radius:8px;padding:8px 10px 4px;background:var(--akt-bg);min-width:0}
.akt-chart-head{display:flex;justify-content:space-between;gap:8px;font-size:14px;margin-bottom:2px}
.akt-chart-title{font-weight:700}
.akt-chart-code{color:#b6c2ce;font-family:ui-monospace,Consolas,monospace}
.akt-chart-stat{font-size:12px;color:var(--akt-mute);margin-bottom:2px}
.akt-chart-stat b{color:var(--akt-red)}
.akt-svg{display:block;width:100%;height:170px;overflow:visible}
.akt-svg text{font-size:10px;fill:var(--akt-mute);font-family:inherit}
.akt-tip{position:fixed;z-index:9999;pointer-events:none;background:#1f2a36;color:#e6edf3;border:1px solid #33414f;font-size:12px;
         padding:6px 9px;border-radius:6px;line-height:1.4;box-shadow:0 4px 14px rgba(0,0,0,.18);white-space:nowrap}
.akt-empty{padding:24px;text-align:center;color:var(--akt-mute);background:var(--akt-card);border:1px dashed var(--akt-line);border-radius:12px}
.akt-dot{cursor:pointer}
.akt-dot:hover{stroke:#fff;stroke-width:2}
/* ===== Panel titik merah ===== */
.akt-back{position:fixed;inset:0;background:rgba(0,0,0,.55);z-index:9990}
.akt-panel{position:fixed;left:0;right:0;bottom:var(--marquee-h,0px);max-height:78vh;overflow:auto;z-index:9991;
           background:#111820;color:#e6edf3;border-top:2px solid var(--akt-accent);border-radius:16px 16px 0 0;
           padding:20px 20px 24px;box-shadow:0 -10px 40px rgba(0,0,0,.5);font-family:inherit}
.akt-panel[hidden],.akt-back[hidden]{display:none}
.akt-p-head{display:flex;justify-content:space-between;gap:12px;align-items:flex-start;margin-bottom:14px}
.akt-p-title{font-size:19px;font-weight:800;margin:0;letter-spacing:.2px}
.akt-p-sub{font-size:13px;color:#8b98a5;margin-top:4px}
.akt-p-close{width:44px;height:44px;border-radius:10px;border:1px solid var(--akt-accent);background:#0e1a24;
             color:#e6edf3;font-size:20px;cursor:pointer;flex:none}
.akt-p-main{background:#2a2228;border-radius:10px;padding:16px 18px;margin-bottom:12px}
.akt-p-big{font-size:21px;font-weight:800;display:flex;align-items:center;gap:10px}
.akt-p-big::before{content:'';width:10px;height:10px;border-radius:50%;background:var(--akt-red);flex:none}
.akt-p-why{margin-top:8px;font-size:15px}
.akt-down{color:var(--akt-red);font-weight:700}
.akt-up{color:#fbbf24;font-weight:700}
.akt-p-limit{margin-top:6px;font-size:12px;color:#a7b1bb}
.akt-p-chips{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}
.akt-p-chip{border:1px solid #2c3845;background:#0e141b;color:#e6edf3;border-radius:999px;padding:6px 12px;
            font-size:13px;cursor:pointer;font-family:inherit}
.akt-p-chip.is-on{background:var(--akt-red);border-color:var(--akt-red);color:#fff;font-weight:700}
.akt-p-label{font-size:12px;font-weight:800;letter-spacing:.8px;color:#8b98a5;text-transform:uppercase;margin:4px 0 8px}
.akt-p-chain{font-size:13px;font-weight:800;margin-bottom:8px}
.akt-p-table{width:100%;border-collapse:collapse;font-size:14px}
.akt-p-table th{font-size:11px;letter-spacing:.8px;color:#8b98a5;text-align:left;font-weight:700;padding:8px 10px;border-bottom:1px solid #26313d}
.akt-p-table td{padding:9px 10px;border-bottom:1px solid #26313d}
.akt-p-table .r{text-align:right}
.akt-p-table small{color:#8b98a5}
.akt-p-table .is-far{color:var(--akt-red);font-weight:700}
.akt-p-table .is-mid{color:#fbbf24;font-weight:700}
.akt-p-table .is-ok{color:#4ade80}
.akt-p-note{margin-top:12px;background:#18222c;border-radius:10px;padding:12px 14px;font-size:14px}
.akt-p-wrap{overflow-x:auto}
@media (max-width:900px){.akt-row{grid-template-columns:minmax(0,1fr)}.akt{padding:14px}}
@media (max-width:600px){.akt-p-table .hide-sm{display:none}}
</style>

<script>
(function () {
    // ===== Daftar tool (sesuai catatan) =====
    // kind: 'det' = titik deteksi (0/1), 'pos' = posisi, 'val' = nilai biasa
    var DX = {kind:'det', label:'Detection Point'}, PX = {kind:'pos', label:'Position X'}, PY = {kind:'pos', label:'Position Y'};
    function tri(name, a, b, c) { return {name:name, charts:[Object.assign({code:b}, PX), Object.assign({code:c}, PY), Object.assign({code:a}, DX)]}; }
    function duo(name, a, b) { return {name:name, charts:[{code:a, kind:'val', label:'Data 1'}, {code:b, kind:'val', label:'Data 2'}]}; }
    function one(name, a) { return {name:name, charts:[{code:a, kind:'val', label:name}]}; }

    var TOOLS = [
        {name:'Edge Position', charts:[{code:'W0016', kind:'pos', label:'Position X'}, {code:'W0018', kind:'pos', label:'Position Y'}]},
        tri('Rear Edge 1',   'W001A','W001C','W001E'),
        tri('Front Edge 1',  'W0020','W0022','W0024'),
        tri('Rear Edge 2',   'W0026','W0028','W002A'),
        tri('Front Edge 2',  'W002C','W002E','W0030'),
        tri('Rear Edge 3',   'W0032','W0034','W0036'),
        tri('Front Edge 3',  'W0038','W003A','W003C'),
        tri('Jig Edge',      'W003E','W0040','W0042'),
        tri('X-Axis Front 1','W0044','W0046','W0048'),
        tri('X-Axis Front 2','W004A','W004C','W004E'),
        tri('X-Axis Rear 1', 'W0050','W0052','W0054'),
        tri('X-Axis Rear 2', 'W0056','W0058','W005A'),
        tri('Y-Axis Width',  'W005C','W005E','W0060'),
        one('Swash to Jig',  'W0062'),
        one('Part 1',        'W0064'),
        one('Part 2',        'W0066'),
        duo('Front 1',       'W0068','W006A'),
        duo('Front 2',       'W006C','W006E'),
        duo('Front 3',       'W0070','W0072'),
        duo('Front 4',       'W0074','W0076'),
        duo('Rear 1',        'W0078','W007A'),
        one('Race Front Pass 1','W007C'),
        one('Race Front Pass 2','W007E'),
        one('Race Front Fail 1','W0080'),
        one('Race Front Fail 2','W0082'),
        one('Race Rear Pass 1', 'W0084'),
        one('Race Rear Pass 2', 'W0086'),
        one('Race Rear Fail 1', 'W0088')
    ];
    // ===== Hubungan datum (tool → tool yang menjadi acuannya) =====
    // Sesuaikan dengan flowchart kamera. Tool yang tidak ada di sini = belum punya hubungan datum.
    // Diambil dari matriks datum di halaman lama.
    var E = 'Edge Position';
    var DATUM = {
        'Rear Edge 1':[E], 'Front Edge 1':[E], 'Rear Edge 2':[E], 'Front Edge 2':[E],
        'Rear Edge 3':[E], 'Front Edge 3':[E], 'Jig Edge':[E],
        'X-Axis Front 1':[E], 'X-Axis Front 2':[E], 'X-Axis Rear 1':[E], 'X-Axis Rear 2':[E], 'Y-Axis Width':[E],
        'Swash to Jig':[E, 'Jig Edge'],
        'Part 1':[E, 'Front Edge 2'], 'Part 2':[E, 'Front Edge 2'],
        'Front 1':[E, 'Front Edge 1'], 'Front 2':[E, 'Front Edge 2'], 'Front 3':[E, 'Front Edge 1'],
        'Front 4':[E, 'Front Edge 3'], 'Rear 1':[E, 'Rear Edge 1'],
        'Race Front Pass 1':[E, 'X-Axis Front 1', 'Y-Axis Width'], 'Race Front Fail 1':[E, 'X-Axis Front 1', 'Y-Axis Width'],
        'Race Front Pass 2':[E, 'X-Axis Front 2', 'Y-Axis Width'], 'Race Front Fail 2':[E, 'X-Axis Front 2', 'Y-Axis Width'],
        'Race Rear Pass 1':[E, 'X-Axis Rear 1', 'Y-Axis Width'],   'Race Rear Fail 1':[E, 'X-Axis Rear 1', 'Y-Axis Width'],
        'Race Rear Pass 2':[E, 'X-Axis Rear 2', 'Y-Axis Width']
    };
    var DARK_PAGE = false;   // true = latar seluruh halaman ikut gelap; false = hanya bagian grafik
    if (DARK_PAGE) { document.body.style.background = '#0a0f14'; }
    var PROG = '38';
    var ROOT_EL = document.getElementById('aktRoot');
    var CSV_URL = ROOT_EL.getAttribute('data-csv');
    var JSON_URL = ROOT_EL.getAttribute('data-json');

    var root = document.getElementById('aktRoot');
    var list = document.getElementById('aktList');
    var info = document.getElementById('aktInfo');
    var tip = document.getElementById('aktTip');

    // ===== Baca data =====
    function parseCSV(text) {
        var lines = text.replace(/\r/g, '').split('\n').filter(function (l) { return l.trim() !== ''; });
        var sep = (lines[0].split(';').length > lines[0].split(',').length) ? ';' : ',';
        var head = lines[0].split(sep).map(function (h) { return h.trim().replace(/^﻿/, ''); });
        return lines.slice(1).map(function (l) {
            var c = l.split(sep), o = {};
            head.forEach(function (h, i) { o[h] = (c[i] || '').trim(); });
            return o;
        });
    }
    function num(v) {
        if (v === undefined || v === null || v === '') return null;
        if (typeof v === 'number') return v;
        var n = parseFloat(String(v));
        return isNaN(n) ? null : n;
    }
    var SOURCE = '', KEYS_SEEN = [];
    function key(k) { return String(k).toLowerCase().replace(/[^a-z0-9]/g, ''); }
    function pick(r, names) {
        for (var k in r) { if (names.indexOf(key(k)) >= 0) return r[k]; }
        return undefined;
    }
    function isW(k) { return /^w[0-9a-f]{4}$/i.test(String(k).trim()); }
    function normalize(rows) {
        if (rows.length) KEYS_SEEN = Object.keys(rows[0]).slice(0, 12);
        var all = rows.map(function (r) {
            var t = pick(r, ['time','jam','waktu','t','label','timestamp','datetime']) || '';
            var d = pick(r, ['date','tanggal','tgl']) || '';
            var o = {t: String((d ? d + ' ' : '') + t), _p: pick(r, ['progno','prog','program','noprogram','programno'])};
            Object.keys(r).forEach(function (k) { if (isW(k)) o[k.trim().toUpperCase()] = num(r[k]); });
            return o;
        }).filter(function (o) { return Object.keys(o).some(isW); });
        var withProg = all.filter(function (o) { return o._p !== undefined && o._p !== null && o._p !== ''; });
        var p38 = all.filter(function (o) { return String(o._p).trim() === PROG || String(parseFloat(o._p)) === PROG; });
        // kalau data tidak punya kolom PROG NO, pakai semua baris
        return withProg.length ? p38 : all;
    }
    // ubah berbagai bentuk JSON jadi daftar baris
    function rowsFromJSON(j, depth) {
        depth = depth || 0;
        if (Array.isArray(j)) {
            if (!j.length || typeof j[0] !== 'object' || Array.isArray(j[0])) return null;
            // bentuk seri: [{code:'W0016', values:[...]}, ...]
            var codeOf = function (o) { for (var k in o) if (typeof o[k] === 'string' && isW(o[k])) return o[k].trim().toUpperCase(); return null; };
            var arrOf = function (o) { for (var k in o) if (Array.isArray(o[k])) return o[k]; return null; };
            if (!Object.keys(j[0]).some(isW) && codeOf(j[0]) && arrOf(j[0])) {
                var cols = {};
                j.forEach(function (o) { var c = codeOf(o), a = arrOf(o); if (c && a) cols[c] = a.map(function (v) { return (v && typeof v === 'object') ? (v.y !== undefined ? v.y : v.value) : v; }); });
                return rowsFromJSON(cols, depth + 1);
            }
            return j;
        }
        if (!j || typeof j !== 'object' || depth > 3) return null;
        var wKeys = Object.keys(j).filter(function (k) { return isW(k) && Array.isArray(j[k]); });
        if (wKeys.length) {   // bentuk kolom: {W0016:[...], W0018:[...], time:[...]}
            var timeArr = null, dateArr = null, progArr = null;
            Object.keys(j).forEach(function (k) {
                var kk = key(k);
                if (!Array.isArray(j[k])) return;
                if (['time','times','jam','waktu','labels','label','t','timestamp','timestamps'].indexOf(kk) >= 0) timeArr = j[k];
                if (['date','dates','tanggal'].indexOf(kk) >= 0) dateArr = j[k];
                if (['progno','prog','program'].indexOf(kk) >= 0) progArr = j[k];
            });
            var n = j[wKeys[0]].length, out = [];
            for (var i = 0; i < n; i++) {
                var r = {};
                if (timeArr) r.time = timeArr[i];
                if (dateArr) r.date = dateArr[i];
                if (progArr) r.prog = progArr[i];
                wKeys.forEach(function (k) { r[k] = j[k][i]; });
                out.push(r);
            }
            // tempel label waktu dari tingkat atas kalau ada
            return out;
        }
        // cari di dalam: rows, data, series, records, prog38, dll.
        var found = null;
        Object.keys(j).some(function (k) {
            var res = rowsFromJSON(j[k], depth + 1);
            if (res && res.length) {
                if (!res[0].time) {   // label waktu mungkin ada di sebelahnya
                    var lab = j.labels || j.time || j.times || j.waktu;
                    if (Array.isArray(lab)) res.forEach(function (r, i) { r.time = lab[i]; });
                }
                found = res; return true;
            }
            return false;
        });
        return found;
    }
    function load() {
        return fetch(CSV_URL, {cache:'no-store'}).then(function (res) {
            if (!res.ok) throw new Error('csv');
            return res.text().then(function (t) {
                if (/^\s*</.test(t)) throw new Error('csv');   // halaman 404 Laravel, bukan CSV
                SOURCE = 'prog38.csv';
                return normalize(parseCSV(t));
            });
        }).catch(function () {
            return fetch(JSON_URL, {cache:'no-store'}).then(function (res) {
                if (!res.ok) throw new Error('File public/data/prog38.csv dan prog38.json tidak ditemukan.');
                return res.json().then(function (j) {
                    SOURCE = 'prog38.json';
                    var rows = rowsFromJSON(j) || [];
                    if (!rows.length) KEYS_SEEN = Object.keys(j || {}).slice(0, 12);
                    return normalize(rows);
                });
            });
        });
    }

    // ===== Statistik & titik merah =====
    function analyse(data, ch, detCode) {
        var raw = data.map(function (r) { return r[ch.code]; });
        var det = detCode ? data.map(function (r) { return r[detCode]; }) : null;
        var vals = raw.map(function (v, i) {
            if (v === null || v === undefined) return null;               // kode W tidak ada di data = kosong
            if (ch.kind !== 'det' && v === 0) return null;                 // nilai 0 = tidak ada data (sama seperti halaman lama)
            if (ch.kind === 'pos' && det && det[i] === 0) return null;     // tidak terdeteksi → kosong
            return v;
        });
        var red = [];
        if (ch.kind === 'det') {
            vals.forEach(function (v, i) { if (v === 0) red.push(i); });
            return {vals:vals, red:red, why:{}, mean:null, sd:null};
        }
        var ok = vals.filter(function (v) { return v !== null; });
        if (!ok.length) return {vals:vals, red:red, why:{}, mean:null, sd:null};
        var mean = ok.reduce(function (a, b) { return a + b; }, 0) / ok.length;
        var sd = Math.sqrt(ok.reduce(function (a, b) { return a + (b - mean) * (b - mean); }, 0) / ok.length);
        // Titik merah = setiap kali grafik MELONJAK, ke bawah maupun ke atas (aturan simetris):
        //  TURUN: a) di bawah rata-rata − 2σ, atau
        //         b) turun tiba-tiba lebih dari 2σ dari titik sebelumnya dan sudah di bawah rata-rata − 1σ
        //  NAIK : a) di atas rata-rata + 2σ, atau
        //         b) naik tiba-tiba lebih dari 2σ dari titik sebelumnya dan sudah di atas rata-rata + 1σ
        var why = {}, prev = null;
        if (sd > 0) vals.forEach(function (v, i) {
            if (v === null) return;
            if (v < mean - 2 * sd) { red.push(i); why[i] = {type:'low'}; }
            else if (v > mean + 2 * sd) { red.push(i); why[i] = {type:'high'}; }
            else if (prev !== null && prev.v - v > 2 * sd && v < mean - sd) { red.push(i); why[i] = {type:'fall', from:prev.v, fromI:prev.i}; }
            else if (prev !== null && v - prev.v > 2 * sd && v > mean + sd) { red.push(i); why[i] = {type:'rise', from:prev.v, fromI:prev.i}; }
            prev = {v:v, i:i};
        });
        return {vals:vals, red:red, why:why, mean:mean, sd:sd, lo:mean - 2 * sd, hi:mean + 2 * sd};
    }

    // ===== Gambar grafik SVG =====
    var NS = 'http://www.w3.org/2000/svg';
    function el(tag, attrs, parent) {
        var e = document.createElementNS(NS, tag);
        for (var k in attrs) e.setAttribute(k, attrs[k]);
        if (parent) parent.appendChild(e);
        return e;
    }
    function jam(t) { var j = String(t || '').split(' ').pop(); return /^\d:/.test(j) ? '0' + j : j; }
    function fmt(v) {
        if (v === null || v === undefined) return '–';
        return Math.abs(v) >= 1000 ? v.toFixed(0) : (Math.round(v * 100) / 100).toString();
    }
    function draw(svg, data, st, ch) {
        var W = svg.clientWidth || 300, H = 170, L = 44, R = 6, T = 8, B = 20;
        svg.setAttribute('viewBox', '0 0 ' + W + ' ' + H);
        while (svg.firstChild) svg.removeChild(svg.firstChild);
        var ok = st.vals.filter(function (v) { return v !== null; });
        if (!ok.length) {
            el('text', {x:W / 2, y:H / 2, 'text-anchor':'middle'}, svg).textContent = 'Tidak ada data untuk kode ' + ch.code;
            return;
        }
        var lo, hi;
        if (ch.kind === 'det') { lo = 0; hi = 1; }
        else if (!ok.length) { lo = 0; hi = 1; }
        else { lo = Math.min.apply(null, ok); hi = Math.max.apply(null, ok); if (lo === hi) { lo -= 1; hi += 1; } }
        var pad = (hi - lo) * 0.08; lo -= pad; hi += pad;
        var n = st.vals.length;
        var x = function (i) { return L + (n <= 1 ? 0 : i * (W - L - R) / (n - 1)); };
        var y = function (v) { return T + (hi - v) * (H - T - B) / (hi - lo); };

        // grid + label sumbu Y
        [0, 0.5, 1].forEach(function (f) {
            var v = ch.kind === 'det' ? f : lo + pad + (hi - lo - 2 * pad) * f;
            if (ch.kind === 'det' && f === 0.5) return;
            var yy = y(v);
            el('line', {x1:L, x2:W - R, y1:yy, y2:yy, stroke:'#26313d'}, svg);
            el('text', {x:L - 6, y:yy + 3, 'text-anchor':'end'}, svg).textContent = ch.kind === 'det' ? (v ? 'OK 1' : 'NG 0') : fmt(v);
        });
        // label sumbu X: jam awal & akhir
        if (n) {
            el('text', {x:L, y:H - 4}, svg).textContent = jam(data[0].t);
            el('text', {x:W - R, y:H - 4, 'text-anchor':'end'}, svg).textContent = jam(data[n - 1].t);
        }
        // rata-rata
        if (st.mean !== null) {
            el('line', {x1:L, x2:W - R, y1:y(st.mean), y2:y(st.mean), stroke:'#8b98a5', 'stroke-dasharray':'4 3'}, svg);
        }
        // garis
        var d = '', pen = false;
        st.vals.forEach(function (v, i) {
            if (v === null) { pen = false; return; }
            d += (pen ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(v).toFixed(1);
            pen = true;
        });
        if (ch.kind === 'det') {
            d = ''; pen = false;   // garis tangga untuk 0/1
            st.vals.forEach(function (v, i) {
                if (v === null) { pen = false; return; }
                d += pen ? ('H' + x(i).toFixed(1) + 'V' + y(v).toFixed(1)) : ('M' + x(i).toFixed(1) + ' ' + y(v).toFixed(1));
                pen = true;
            });
        }
        el('path', {d:d, fill:'none', stroke:'#4da3ff', 'stroke-width':1.4, 'stroke-linejoin':'round'}, svg);
        // hover
        var guide = el('line', {y1:T, y2:H - B, stroke:'#e6edf3', 'stroke-width':1, opacity:0}, svg);
        var hit = el('rect', {x:L, y:T, width:Math.max(0, W - L - R), height:H - T - B, fill:'transparent'}, svg);
        hit.addEventListener('mousemove', function (e) {
            var box = svg.getBoundingClientRect();
            var px = (e.clientX - box.left) * (W / box.width);
            var i = Math.round((px - L) / (W - L - R) * (n - 1));
            i = Math.max(0, Math.min(n - 1, i));
            guide.setAttribute('x1', x(i)); guide.setAttribute('x2', x(i)); guide.setAttribute('opacity', .4);
            var v = st.vals[i], isRed = st.red.indexOf(i) >= 0;
            var txt = ch.kind === 'det' ? (v === 1 ? 'Detection Point 1 (terdeteksi)' : v === 0 ? 'Detection Point 0 (tidak terdeteksi)' : '–') : fmt(v);
            if (ch.kind !== 'det' && v === null) txt = 'tidak terdeteksi';
            tip.innerHTML = '<b>' + ch.label + '</b> · ' + ch.code + '<br>' + (data[i].t || '') + '<br>' +
                (isRed ? '<span style="color:#feb2b2">● </span>' : '') + txt +
                (st.mean !== null && v !== null ? '<br>Selisih dari rata-rata: ' + fmt(v - st.mean) : '');
            tip.hidden = false;
            var tx = e.clientX + 14, ty = e.clientY + 14;
            if (tx + tip.offsetWidth > window.innerWidth - 8) tx = e.clientX - tip.offsetWidth - 14;
            tip.style.left = tx + 'px'; tip.style.top = ty + 'px';
        });
        hit.addEventListener('mouseleave', function () { tip.hidden = true; guide.setAttribute('opacity', 0); });
        // titik merah (di atas area hover supaya bisa diklik)
        st.red.forEach(function (i) {
            var g = el('g', {class:'akt-dot', tabindex:0, role:'button', 'aria-label':'Titik merah jam ' + data[i].t}, svg);
            el('circle', {cx:x(i), cy:y(st.vals[i]), r:9, fill:'transparent'}, g);
            el('circle', {cx:x(i), cy:y(st.vals[i]), r:3.6, fill:'#ff6b6b', stroke:'#111820', 'stroke-width':1}, g);
            var open = function () { tip.hidden = true; openPanel(ch, i); };
            g.addEventListener('click', open);
            g.addEventListener('keydown', function (e) { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(); } });
            g.addEventListener('mouseenter', function () {
                var v = st.vals[i];
                tip.innerHTML = '<b>' + ch.label + '</b> · ' + ch.code + '<br>' + (data[i].t || '') + '<br>' +
                    (ch.kind === 'det' ? 'Detection Point 0' : fmt(v)) + '<br><i>klik untuk lihat penyebab</i>';
                tip.hidden = false;
            });
            g.addEventListener('mousemove', function (e) { tip.style.left = (e.clientX + 14) + 'px'; tip.style.top = (e.clientY + 14) + 'px'; });
            g.addEventListener('mouseleave', function () { tip.hidden = true; });
        });
    }

    // ===== Susun halaman =====
    var rendered = [], DATA = [];
    function toolByName(n) { for (var i = 0; i < TOOLS.length; i++) if (TOOLS[i].name === n) return TOOLS[i]; return null; }

    // ===== Panel titik merah =====
    var panel = document.getElementById('aktPanel'), back = document.getElementById('aktBack');
    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }
    function closePanel() { panel.hidden = true; back.hidden = true; }
    back.addEventListener('click', closePanel);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) closePanel(); });

    function openPanel(ch, idx) {
        var st = ch.st, v = st.vals[idx], t = DATA[idx].t, h = '';
        h += '<div class="akt-p-head"><div><h3 class="akt-p-title" id="aktPTitle">' + esc(ch.tool.toUpperCase()) + ' · ' + ch.code + '</h3>' +
             '<div class="akt-p-sub">' + esc(ch.label) + ' · ' + st.red.length + ' titik merah</div></div>' +
             '<button type="button" class="akt-p-close" aria-label="Tutup">✕</button></div>';
        h += '<div class="akt-p-main">';
        if (ch.kind === 'det') {
            h += '<div class="akt-p-big">Jam ' + esc(jam(t)) + ' → Detection Point 0</div>' +
                 '<div class="akt-p-why">Merah karena <b>turun dari 1 ke 0</b>: kamera tidak menemukan titik ' + esc(ch.tool) + ' di jam ini, jadi Position X dan Y kosong.</div>';
        } else {
            var diff = v - st.mean, w = st.why[idx] || {type:diff > 0 ? 'high' : 'low'};
            var up = diff > 0;
            var reason;
            if (w.type === 'fall') {
                reason = 'Merah karena <b>turun tiba-tiba</b>: titik sebelumnya (jam ' + esc(jam(DATA[w.fromI].t)) + ') nilainya ' + fmt(w.from) +
                  ', lalu jatuh ' + fmt(w.from - v) + ' ke ' + fmt(v) + '. Penurunan ini lebih dari 2σ (' + fmt(2 * st.sd) + ').';
            } else if (w.type === 'rise') {
                reason = 'Merah karena <b>naik tiba-tiba</b>: titik sebelumnya (jam ' + esc(jam(DATA[w.fromI].t)) + ') nilainya ' + fmt(w.from) +
                  ', lalu melonjak ' + fmt(v - w.from) + ' ke ' + fmt(v) + '. Kenaikan ini lebih dari 2σ (' + fmt(2 * st.sd) + ').';
            } else if (w.type === 'high') {
                reason = 'Merah karena <b>di atas batas atas</b> ' + fmt(st.hi) + ' (rata-rata + 2σ).';
            } else {
                reason = 'Merah karena <b>di bawah batas bawah</b> ' + fmt(st.lo) + ' (rata-rata − 2σ).';
            }
            h += '<div class="akt-p-big">Jam ' + esc(jam(t)) + ' → nilai ' + fmt(v) + '</div>' +
                 '<div class="akt-p-why">Rata-ratanya ' + fmt(st.mean) + ', jadi ' + (up ? 'naik ' : 'turun ') + fmt(Math.abs(diff)) + '. ' +
                 (up ? '<span class="akt-up">▲ di atas rata-rata</span>' : '<span class="akt-down">▼ di bawah rata-rata</span>') + '</div>' +
                 '<div class="akt-p-why" style="font-size:14px">' + reason + '</div>' +
                 '<div class="akt-p-limit">Batas aman sementara ' + fmt(st.lo) + ' sampai ' + fmt(st.hi) + ' (rata-rata ± 2σ).</div>';
        }
        h += '</div><div class="akt-p-chips">';
        st.red.forEach(function (i) {
            h += '<button type="button" class="akt-p-chip' + (i === idx ? ' is-on' : '') + '" data-i="' + i + '">' + esc(jam(DATA[i].t)) + '</button>';
        });
        h += '</div>';

        var datums = DATUM[ch.tool] || [];
        h += '<div class="akt-p-label">Datum yang mempengaruhi · jam ' + esc(jam(t)) + '</div>';
        if (ch.tool === E) {
            h += '<div class="akt-p-note">EDGE POSITION adalah datum utama. Semua tool lain mengikutinya, jadi tidak ada datum di atasnya. ' +
                 'Kalau EDGE POSITION menyimpang, cek posisi part atau kamera EDGE.</div>';
        } else if (!datums.length) {
            h += '<div class="akt-p-note">' + esc(ch.tool) + ' belum punya hubungan datum. Penyebab lonjakannya kemungkinan dari tool ini sendiri ' +
                 '(posisi part, cahaya, atau kamera).</div>';
        } else {
            h += '<div class="akt-p-chain">' + datums.map(function (d) { return esc(d.toUpperCase()); }).join(' → ') + ' → ' + esc(ch.tool.toUpperCase()) + '</div>';
            h += '<div class="akt-p-wrap"><table class="akt-p-table"><thead><tr><th>Datum</th><th class="r">Nilai</th><th class="r hide-sm">Rata-rata</th><th class="r">Posisi</th></tr></thead><tbody>';
            var far = [];
            datums.forEach(function (dn) {
                var dt = toolByName(dn); if (!dt) return;
                dt.charts.forEach(function (dc) {
                    if (!dc.st) return;
                    var short = dc.label.replace('Position ', '').replace('Detection Point', 'Detection');
                    var label = esc(dn.toUpperCase()) + ' · ' + esc(short);
                    var dv = dc.st.vals[idx], pos, cls;
                    if (dc.kind === 'det') {
                        pos = dv === 1 ? 'terdeteksi' : dv === 0 ? 'gagal deteksi' : '–';
                        cls = dv === 0 ? 'is-far' : 'is-ok';
                        if (dv === 0) far.push(dn + ' (gagal deteksi)');
                        h += '<tr><td>' + label + ' <small>' + dc.code + '</small></td><td class="r">' + (dv === null ? '–' : dv) +
                             '</td><td class="r hide-sm">–</td><td class="r ' + cls + '">' + pos + '</td></tr>';
                        return;
                    }
                    if (dv === null || dc.st.mean === null) {
                        pos = 'tidak terdeteksi'; cls = 'is-far'; far.push(dn + ' ' + short + ' (tidak terdeteksi)');
                    } else {
                        var dd = dv - dc.st.mean, z = dc.st.sd ? Math.abs(dd) / dc.st.sd : 0;
                        var arrow = dd < 0 ? '▼ di bawah rata-rata' : '▲ di atas rata-rata';
                        if (z > 2) { cls = 'is-far'; pos = arrow + ' (' + (dd < 0 ? '−' : '+') + fmt(Math.abs(dd)) + ') · jauh'; far.push(dn + ' ' + short); }
                        else if (z > 1) { cls = 'is-mid'; pos = arrow + ' (' + (dd < 0 ? '−' : '+') + fmt(Math.abs(dd)) + ') · agak jauh'; }
                        else { cls = 'is-ok'; pos = 'normal (' + (dd < 0 ? '−' : '+') + fmt(Math.abs(dd)) + ')'; }
                    }
                    h += '<tr><td>' + label + ' <small>' + dc.code + '</small></td><td class="r">' + fmt(dv) +
                         '</td><td class="r hide-sm">' + fmt(dc.st.mean) + '</td><td class="r ' + cls + '">' + pos + '</td></tr>';
                });
            });
            h += '</tbody></table></div>';
            h += '<div class="akt-p-note">' + (far.length
                ? 'Di jam ' + esc(jam(t)) + ', datum ' + esc(far.join(', ').toUpperCase()) + ' bermasalah (jauh dari rata-rata atau tidak terdeteksi). Cek datum ini dulu sebelum menyalahkan ' + esc(ch.tool.toUpperCase()) + '.'
                : 'Di jam ' + esc(jam(t)) + ', semua datum masih normal. Kemungkinan penyebabnya ada di ' + esc(ch.tool.toUpperCase()) + ' sendiri.') + '</div>';
        }
        panel.innerHTML = h;
        panel.hidden = false; back.hidden = false;
        panel.querySelector('.akt-p-close').addEventListener('click', closePanel);
        panel.querySelectorAll('.akt-p-chip').forEach(function (b) {
            b.addEventListener('click', function () { openPanel(ch, +b.dataset.i); });
        });
        panel.querySelector('.akt-p-close').focus();
    }

    function build(data) {
        DATA = data;
        list.innerHTML = '';
        rendered = [];
        var cnt = {1:0, 2:0, 3:0};
        TOOLS.forEach(function (tool, ti) {
            var nG = tool.charts.length; cnt[nG]++;
            var det = null; tool.charts.forEach(function (c) { if (c.kind === 'det') det = c.code; });
            var card = document.createElement('article');
            card.className = 'akt-tool'; card.dataset.n = nG;
            var codes = tool.charts.map(function (c) { return c.code; }).join(' · ');
            card.innerHTML = '<div class="akt-tool-head"><span class="akt-no">' + String(ti + 1).padStart(2, '0') + '</span>' +
                '<h3 class="akt-name"></h3>' +
                '<span class="akt-codes">' + codes + '</span><span class="akt-red-count"></span></div>' +
                '<div class="akt-row" style="--n:' + nG + '"></div>';
            card.querySelector('.akt-name').textContent = tool.name;
            var row = card.querySelector('.akt-row'), totalRed = 0;
            tool.charts.forEach(function (ch) {
                var st = analyse(data, ch, det);
                totalRed += st.red.length;
                var box = document.createElement('div');
                box.className = 'akt-chart';
                var stat = ch.kind === 'det'
                    ? 'Terdeteksi ' + st.vals.filter(function (v) { return v === 1; }).length + ' / ' + st.vals.length
                    : 'Rata-rata ' + fmt(st.mean) + ' · σ ' + fmt(st.sd);
                box.innerHTML = '<div class="akt-chart-head"><span class="akt-chart-title"></span><span class="akt-chart-code">' + ch.code + '</span></div>' +
                    '<div class="akt-chart-stat">' + stat + (st.red.length ? ' · <b>' + st.red.length + ' titik merah</b>' : '') + '</div>';
                box.querySelector('.akt-chart-title').textContent = ch.label;
                var svg = el('svg', {class:'akt-svg', preserveAspectRatio:'none'}, box);
                row.appendChild(box);
                ch.tool = tool.name; ch.st = st;
                rendered.push({svg:svg, st:st, ch:ch});
            });
            var rc = card.querySelector('.akt-red-count');
            rc.textContent = totalRed ? totalRed + ' titik merah' : 'Tidak ada titik merah';
            if (!totalRed) rc.classList.add('is-zero');
            list.appendChild(card);
        });
        info.textContent = 'PROG NO ' + PROG + ' · sumber ' + SOURCE + ' · ' + data.length + ' data (' + (data[0] ? data[0].t : '') + ' – ' +
            (data.length ? data[data.length - 1].t : '') + ') · ' + TOOLS.length + ' tool: ' +
            cnt[3] + ' × 3 grafik, ' + cnt[2] + ' × 2 grafik, ' + cnt[1] + ' × 1 grafik';
        redraw(data);
    }
    function redraw(data) { rendered.forEach(function (r) { if (r.svg.closest('.akt-tool').style.display !== 'none') draw(r.svg, data, r.st, r.ch); }); }

    load().then(function (data) {
        if (!data.length) throw new Error('Tidak ada data kode W yang terbaca dari ' + (SOURCE || 'file data') +
            '. Kolom/kunci yang ditemukan: ' + (KEYS_SEEN.join(', ') || '(kosong)'));
        build(data);
        root.querySelectorAll('.akt-chip').forEach(function (b) {
            b.addEventListener('click', function () {
                root.querySelectorAll('.akt-chip').forEach(function (x) { x.classList.toggle('is-on', x === b); });
                var f = b.dataset.f;
                list.querySelectorAll('.akt-tool').forEach(function (c) { c.style.display = (f === 'all' || c.dataset.n === f) ? '' : 'none'; });
                redraw(data);
            });
        });
        var to; window.addEventListener('resize', function () { clearTimeout(to); to = setTimeout(function () { redraw(data); }, 150); });
    }).catch(function (err) {
        info.textContent = '';
        list.innerHTML = '<div class="akt-empty">Data belum bisa dimuat: ' + err.message +
            '<br>Taruh CSV kamera (format koma) di <code>public/data/prog38.csv</code>.</div>';
    });
})();
</script>
@endverbatim