{{-- Analisa Kamera: grafik per tool (PROG NO 38). Data: public/data/prog38.csv atau public/data/prog38.json --}}
<section class="akt" id="aktRoot" data-csv="{{ asset('data/prog38.csv') }}" data-json="{{ asset('data/prog38.json') }}" data-base="{{ asset('data') }}" data-list="{{ url('analisa-kamera/datasets') }}" data-csrf="{{ csrf_token() }}" data-img="{{ asset('tool-img') }}">
@verbatim
    <div class="akt-up" id="aktUp">
        <div class="akt-up-head"><span class="akt-up-no">UP</span><span class="akt-up-ttl">UPLOAD CSV</span><span class="akt-up-line"></span></div>
        <div class="akt-up-grid">
            <div class="akt-up-drop" id="aktUpDrop">
                <div class="akt-up-ico"><svg width="56" height="56" viewBox="0 0 24 24" fill="none" stroke="#f59e0b" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><polyline points="16 16 12 12 8 16"/><line x1="12" y1="12" x2="12" y2="21"/><path d="M20.39 18.39A5 5 0 0 0 18 9h-1.26A8 8 0 1 0 3 16.3"/></svg></div>
                <div class="akt-up-h">Tarik &amp; lepas folder atau file CSV di sini</div>
                <div class="akt-up-s">Bisa folder, beberapa file sekaligus (Ctrl + A), atau satu file. File diproses <b>satu per satu</b>, bukan sekaligus.</div>
                <div class="akt-up-btns">
                    <button type="button" class="akt-up-b is-blue" id="aktUpDirBtn">Pilih folder</button>
                    <button type="button" class="akt-up-b" id="aktUpFileBtn">Pilih file</button>
                </div>
                <div class="akt-up-chips"><span>.csv</span><span>.txt</span></div>
                <div class="akt-up-n">Pilih Line untuk unggahan. Register AI dan counter dikonversi ke <b>32-bit</b> saat disimpan. Nilai ukur desimal dipertahankan. Grafik mengikuti Line, PROG, dan tanggal produksi.</div>
            </div>
            <div class="akt-up-side">
                <div class="akt-up-sico"><svg width="30" height="30" viewBox="0 0 24 24" fill="none" stroke="#e6edf3" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><polyline points="14 2 14 8 20 8"/><line x1="8" y1="13" x2="16" y2="13"/><line x1="8" y1="17" x2="16" y2="17"/></svg></div>
                <div class="akt-up-sh">Ringkasan upload</div>
                <div id="aktUpSum"></div>
            </div>
        </div>
        <input type="file" id="aktUpFiles" accept=".csv,.txt" multiple hidden>
        <input type="file" id="aktUpDir" webkitdirectory multiple hidden>
        <dialog id="aktUploadLineDialog" class="card" aria-labelledby="aktUploadLineTitle">
            <form method="dialog">
                <h3 id="aktUploadLineTitle">Pilih Line untuk upload</h3>
                <div class="field">
                    <label for="aktUploadLine">Line produksi</label>
                    <select id="aktUploadLine" class="select" required autofocus>
                        <option value="">Pilih Line</option>
                        <option value="1">Line 1</option>
                        <option value="2">Line 2</option>
                        <option value="3">Line 3</option>
                        <option value="4">Line 4</option>
                    </select>
                </div>
                <div class="akt-up-btns" style="margin-top:16px">
                    <button type="submit" value="cancel" formnovalidate class="akt-up-b">Batal</button>
                    <button type="submit" value="upload" class="akt-up-b is-blue" id="aktUploadLineContinue">Mulai upload</button>
                </div>
            </form>
        </dialog>
    </div>

    <div class="akt-head">
        <div>
            <h2 class="akt-title">Grafik per Tool</h2>
            <p class="akt-sub" id="aktInfo" hidden>Memuat data…</p>
        </div>
        <div class="akt-filter" id="aktProg" role="group" aria-label="Pilih PROG NO"></div>
        <div class="akt-filter" id="aktDates" role="group" aria-label="Pilih tanggal data"></div>
        <div class="akt-filter" id="aktCount" role="group" aria-label="Filter jumlah grafik">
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
    <div id="aktNgBack" class="akt-back" hidden></div>
    <div id="aktNg" class="akt-ng" role="dialog" aria-modal="true" aria-labelledby="aktNgTitle" hidden></div>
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
.akt-codes{font-size:15px;font-weight:600;color:#d3dde7;font-family:ui-monospace,Consolas,monospace;letter-spacing:.3px}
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
/* ===== Panel detail part NG ===== */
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
.akt-p-chips{display:flex;flex-wrap:wrap;gap:8px;margin-bottom:16px}
.akt-p-chip{border:1px solid #2c3845;background:#0e141b;color:#e6edf3;border-radius:999px;padding:6px 12px;
            font-size:13px;cursor:pointer;font-family:inherit}
.akt-p-chip.is-on{background:var(--akt-red);border-color:var(--akt-red);color:#fff;font-weight:700}
.akt-p-label{font-size:12px;font-weight:800;letter-spacing:.8px;color:#8b98a5;text-transform:uppercase;margin:4px 0 8px}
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
/* ===== Popup NG (klik kartu NG di ringkasan) ===== */
#aktNgBack{z-index:9992}
.akt-ng{position:fixed;left:50%;top:50%;transform:translate(-50%,-50%);width:min(1040px,94vw);max-height:88vh;overflow:auto;z-index:9993;
        background:#111820;color:#e6edf3;border:1px solid var(--akt-red);border-radius:16px;padding:20px 20px 22px;
        box-shadow:0 20px 60px rgba(0,0,0,.6);font-family:inherit}
.akt-ng[hidden]{display:none}
.akt-ng-bar{display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:14px}
.akt-ng-bar .sp{flex:1}
.akt-ng-btn{border:1px solid var(--akt-accent);background:#0e1a24;color:#e6edf3;border-radius:8px;padding:7px 12px;font-size:13px;cursor:pointer;font-family:inherit}
.akt-ng-table td{vertical-align:top}
.akt-ng-table .why{font-size:13px;color:#d3dde7;min-width:220px}
.akt-ng-others{display:flex;flex-wrap:wrap;gap:4px;max-width:260px}
.akt-ng-others span{font-size:11px;background:#2a2228;color:#feb2b2;border-radius:999px;padding:2px 8px;white-space:nowrap}
.akt-ng-act{display:flex;flex-direction:column;gap:4px;align-items:stretch}
.akt-ng-act button{border:1px solid #2c3845;background:#0e141b;color:#e6edf3;border-radius:8px;padding:4px 10px;font-size:12px;cursor:pointer;font-family:inherit;white-space:nowrap}
.akt-ng-act button:hover{border-color:var(--akt-accent)}
.akt-flash{outline:2px solid var(--akt-red);outline-offset:2px}
.akt-pulse circle:last-child{stroke:#fff;stroke-width:2.5;animation:aktpulse .8s ease-in-out 4}
@keyframes aktpulse{50%{r:9px}}
.akt-hr{display:flex;align-items:flex-end;gap:6px;height:128px;margin:6px 0 8px;overflow-x:auto}
.akt-hr-c{flex:1;min-width:24px;height:100%;display:flex;flex-direction:column;align-items:center;justify-content:flex-end;cursor:pointer;border-radius:6px;padding:2px 0}
.akt-hr-c:hover,.akt-hr-c.is-on{background:#1a2430}
.akt-hr-c.is-on{outline:1px solid var(--akt-red)}
.akt-hr-bar{width:100%;max-width:40px;border-radius:4px 4px 0 0;background:#8a4a4a}
.akt-hr-bar.hot{background:var(--akt-red)}
.akt-hr-n{font-size:11px;font-weight:700;margin-bottom:2px;min-height:14px}
.akt-hr-h{font-size:10px;color:#8b98a5;margin-top:4px}
[data-ng]{cursor:pointer}
@media (max-width:900px){.akt-row{grid-template-columns:minmax(0,1fr)}.akt{padding:14px}}
@media (max-width:600px){.akt-p-table .hide-sm{display:none}}
/* ===== Dropdown tanggal: latar hitam, teks putih ===== */
#aktDates select.akt-date-select{
    background-color:#000 !important;color:#fff !important;border:1px solid #38bdf8 !important;
    color-scheme:dark;appearance:none;-webkit-appearance:none;
    padding:10px 36px 10px 16px;border-radius:8px;min-width:200px;font:inherit;font-size:13px;font-weight:600;cursor:pointer;
    background-image:url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='12' height='8' viewBox='0 0 12 8'%3E%3Cpath d='M1 1l5 5 5-5' fill='none' stroke='white' stroke-width='2'/%3E%3C/svg%3E") !important;
    background-repeat:no-repeat !important;background-position:right 12px center !important}
#aktDates select.akt-date-select option{background-color:#000;color:#fff}
/* ===== Upload CSV (otomatis 32 bit, disimpan di server) ===== */
.akt-up{margin-bottom:18px}
.akt-up-head{display:flex;align-items:center;gap:12px;margin-bottom:12px}
.akt-up-no{width:36px;height:36px;border-radius:50%;background:#05080c;border:1px solid #26313d;display:flex;align-items:center;justify-content:center;font-size:12px;font-weight:800}
.akt-up-ttl{font-size:15px;font-weight:800;letter-spacing:4px}
.akt-up-line{flex:1;height:1px;background:var(--akt-line)}
.akt-up-grid{display:grid;grid-template-columns:minmax(0,1fr) 340px;gap:16px}
.akt-up-drop{border:2px dashed #3a4a5c;border-radius:20px;padding:28px 20px;text-align:center;background:radial-gradient(ellipse at 50% 0,#1d1a14 0,#0e141b 55%)}
.akt-up-drop.is-over{border-color:var(--akt-accent);background:#10202b}
.akt-up-ico{width:112px;height:112px;margin:0 auto 14px;border-radius:24px;border:1px solid #5a4320;display:flex;align-items:center;justify-content:center;background:radial-gradient(circle,#3a2a0e,#1a1408)}
.akt-up-h{font-size:21px;font-weight:800;margin-bottom:6px}
.akt-up-s{font-size:13px;margin-bottom:14px}
.akt-up-btns{display:flex;justify-content:center;gap:8px;margin-bottom:12px;flex-wrap:wrap}
#aktUploadLineDialog{width:min(360px,calc(100% - 32px));color:inherit;background:var(--akt-card);border:1px solid var(--akt-line)}
#aktUploadLineDialog::backdrop{background:#0009}
.akt-up-b{border:1px solid #2c3845;background:#131b24;color:#e6edf3;border-radius:10px;padding:9px 16px;font-size:13px;font-weight:700;cursor:pointer;font-family:inherit}
.akt-up-b.is-blue{background:#2457d6;border-color:#2457d6}
.akt-up-chips{display:flex;justify-content:center;gap:8px;margin-bottom:12px}
.akt-up-chips span{background:#131b24;border:1px solid #26313d;border-radius:999px;padding:3px 12px;font-size:11px;font-weight:700}
.akt-up-n{font-size:12px;color:#c9d3dd;max-width:760px;margin:0 auto}
.akt-up-side{border:1px solid var(--akt-line);border-radius:20px;padding:20px;background:#0f161e;text-align:center;max-height:420px;overflow:auto}
.akt-up-sico{width:84px;height:84px;margin:0 auto 12px;border-radius:20px;background:#1a222c;border:1px solid #2c3845;display:flex;align-items:center;justify-content:center}
.akt-up-sh{font-size:17px;font-weight:800;margin-bottom:8px}
.akt-up-ph{font-size:12px;line-height:1.5}
.akt-up-stat{font-size:12px;color:var(--akt-mute);margin-bottom:8px}
.akt-up-sec{font-size:11px;font-weight:800;letter-spacing:.8px;color:var(--akt-mute);text-transform:uppercase;text-align:left;margin:12px 0 6px}
.akt-up-list{text-align:left;display:flex;flex-direction:column;gap:8px}
.akt-up-it{background:#131b24;border:1px solid #26313d;border-radius:10px;padding:8px 10px;font-size:12px}
.akt-up-it b{word-break:break-all}
.akt-up-it small{display:block;color:var(--akt-mute);margin-top:3px;line-height:1.4}
.akt-up-it a,.akt-up-it button{color:var(--akt-accent);font-size:12px;font-weight:700;background:none;border:0;padding:0;margin-right:10px;cursor:pointer;text-decoration:none;font-family:inherit}
.akt-up-bd{float:right;border-radius:999px;padding:1px 8px;font-size:11px;font-weight:700;background:#26313d}
.akt-up-bd.s-mengubah{background:#fbbf24;color:#1b1300}
.akt-up-bd.s-menyimpan{background:#38bdf8;color:#04121c}
.akt-up-bd.s-selesai{background:#22c55e;color:#04120a}
.akt-up-bd.s-gagal{background:#ff6b6b;color:#240606}
@media (max-width:900px){.akt-up-grid{grid-template-columns:minmax(0,1fr)}}

/* ===== Zoom grafik (kiri) + foto tool (kanan) ===== */
.akt-body{display:grid;grid-template-columns:minmax(0,1fr) clamp(320px,38vw,560px);gap:14px;align-items:stretch}
.akt-body.no-photo{grid-template-columns:minmax(0,1fr)}
.akt-left{min-width:0;display:flex;flex-direction:column;gap:8px}
.akt-zbar{display:flex;align-items:center;gap:6px;font-size:12px;color:var(--akt-mute);flex-wrap:wrap}
.akt-zbar button{border:1px solid var(--akt-line);background:var(--akt-card);color:var(--akt-ink);border-radius:6px;min-width:28px;height:26px;padding:0 9px;font:inherit;font-weight:700;cursor:pointer}
.akt-zbar button:hover{border-color:var(--akt-accent)}
.akt-zbar .zp{min-width:46px;text-align:center;color:var(--akt-ink);font-variant-numeric:tabular-nums}
.akt-zbar .zh{margin-left:auto;opacity:.7}
.akt-zs{overflow-x:auto;overflow-y:hidden;scrollbar-width:thin;padding-bottom:2px}
.akt-zs.is-z{cursor:grab}
.akt-zs.is-drag{cursor:grabbing;user-select:none}
.akt-zi{min-width:100%}
.akt-photo{position:relative;min-height:220px;border:1px solid var(--akt-line);border-radius:10px;background:#070b10;overflow:hidden;cursor:zoom-in}
.akt-photo img{position:absolute;inset:0;width:100%;height:100%;object-fit:contain;display:block}
.akt-photo .cap{position:absolute;left:0;right:0;bottom:0;padding:6px 10px;font-size:12px;font-weight:700;color:#e6edf3;background:linear-gradient(transparent,rgba(5,9,14,.9));pointer-events:none}
.akt-photo.is-empty{cursor:default;border-style:dashed;display:flex;align-items:center;justify-content:center}
.akt-photo.is-empty .cap{position:static;background:none;text-align:center;font-weight:600;color:var(--akt-mute);padding:16px}
.akt-cnt{display:grid;grid-template-columns:repeat(auto-fit,minmax(200px,1fr));gap:12px}
.akt-cnt-t{background:var(--akt-bg);border:1px solid var(--akt-line);border-radius:10px;padding:14px 16px}
.akt-cnt-t .k{font-size:12px;font-weight:800;letter-spacing:.8px;color:var(--akt-mute);text-transform:uppercase}
.akt-cnt-t .v{font-size:34px;font-weight:800;margin:4px 0;font-variant-numeric:tabular-nums}
.akt-cnt-t .s{font-size:12px;color:var(--akt-mute);min-height:16px}
.akt-lb{position:fixed;inset:0;z-index:99999;background:rgba(3,7,14,.93);display:flex;align-items:center;justify-content:center;padding:24px;cursor:zoom-out}
.akt-lb img{max-width:100%;max-height:100%;object-fit:contain;border-radius:8px}
.akt-lb span{position:absolute;top:14px;left:20px;color:#e6edf3;font-size:15px;font-weight:700}
@media (max-width:640px){.akt-body{grid-template-columns:minmax(0,1fr)}.akt-photo{height:260px}}
/* ===== Klik garis merah NG -> lompat ke tool yang NG ===== */
.akt-ngline{stroke:transparent;stroke-width:12;cursor:pointer;pointer-events:stroke}
.akt-ngline:hover{stroke:rgba(255,107,107,.38)}
.akt-jump{position:fixed;left:50%;bottom:calc(var(--marquee-h,0px) + 18px);transform:translateX(-50%);z-index:9992;width:min(640px,calc(100vw - 24px));
  background:#1b0f12;border:2px solid var(--akt-red);border-radius:12px;padding:12px 14px;color:#fff;box-shadow:0 10px 40px rgba(0,0,0,.6);display:flex;flex-direction:column;gap:8px}
.akt-jump[hidden]{display:none}
.akt-jump .jt{font-size:15px;font-weight:800;color:#ffb4b4;padding-right:28px}
.akt-jump .jb{font-size:14px;line-height:1.45;color:#f3e6e6}
.akt-jump .jb b{color:#fff}
.akt-jump .ja{display:flex;flex-wrap:wrap;gap:8px}
.akt-jump button{border:1px solid var(--akt-red);background:#2a1519;color:#fff;border-radius:8px;padding:6px 12px;font:inherit;font-size:13px;cursor:pointer}
.akt-jump button:hover{background:#3a1c21}
.akt-jump .jx{position:absolute;top:8px;right:8px;border:0;background:transparent;font-size:16px;padding:2px 8px}
</style>

<script>
(function () {
    var ROOT_GUARD = document.getElementById('aktRoot');
    if (!ROOT_GUARD || ROOT_GUARD.getAttribute('data-akt-init')) return;   // sudah jalan, jangan dobel
    ROOT_GUARD.setAttribute('data-akt-init', '1');
    // ===== Daftar tool (sesuai catatan) =====
    // kind: 'det' = titik deteksi (0/1), 'pos' = posisi, 'val' = nilai biasa
    var DX = {kind:'det', label:'Detection Point'}, PX = {kind:'pos', label:'Position X'}, PY = {kind:'pos', label:'Position Y'};
    function tri(name, a, b, c) { return {name:name, charts:[Object.assign({code:b}, PX), Object.assign({code:c}, PY), Object.assign({code:a}, DX)]}; }
    function duo(name, a, b) { return {name:name, charts:[{code:a, kind:'val', label:'Data 1'}, {code:b, kind:'val', label:'Data 2'}]}; }
    // Label data sesuai kolom kedua di tabel kamera: lebar edge = "Edge Width", counter = "Count" / "Pass Count" / "Fail Count".
    function typeLabel(name) {
        if (name === 'Count Pass') return 'Pass Count';
        if (name === 'Count Fail') return 'Fail Count';
        if (name === 'Count') return 'Count';
        return /^(Part Range|Part [12]$|Front Fail|Rear Fail|Swash to Jig)/.test(name) ? 'Edge Width' : name;
    }
    function one(name, a) { return {name:name, charts:[{code:a, kind:'val', label:typeLabel(name)}]}; }

    // ===== Susunan register =====
    // 'tri' = file lama (26 Nov): tiap tool posisi punya 3 register (Detection Point, X, Y).
    // 'duo' = file 1 Des: tiap tool posisi hanya 2 register (X, Y), tanpa Detection Point, nilai ~10x lebih besar.
    // Susunan dikenali otomatis dari isi data (lihat detectLayout).
    var TOOLS = [];
    // ===== Urutan tampil grafik (sesuai tabel Parameter Monitoring) =====
    // Hanya mengatur urutan tampil. Alamat register (W0016, dst) tetap dihitung dari EDGE_ORDER di bawah, jadi jangan diubah-ubah.
    // Tool yang tidak ada di daftar ini otomatis ditaruh paling bawah dengan urutan lama.
    var SHOW_ORDER = ['Edge Position','Rear Edge 1','Rear Edge 2','Rear Edge 3',      // 01-04
        'Front Edge 1','Front Edge 2','Front Edge 3',                                   // 05-07
        'Edge Width Swash','Edge Width Part','Out Part',                                // 08-10
        'X-Axis Front 2','X-Axis Front 1','X-Axis Rear 2','X-Axis Rear 1',              // 11-14 (Front Out, Front In, Rear Out, Rear In)
        'Y-Axis Width','Rear 1','Front 1','Front 2','Front 3','Front 4',                // 15-20
        'Part Range','Part Range 2',                                                    // 21-22
        'Front Fail In 1','Front Fail In 2','Front Fail In 3',                          // 23-25
        'Front Fail Out 1','Front Fail Out 2','Front Fail Out 3',                       // 26-28
        'Rear Fail Out 1','Rear Fail Out 2','Rear Fail Out 3',                          // 29-31
        'Rear Fail In 1','Rear Fail In 2','Rear Fail In 3',                             // 32-34
        'Swash to Jig',                                                                 // 35
        'Count','Count Pass','Count Fail'];                                             // 36-38 (di luar 35 tool)
    // Tool tambahan (gambar kedua): lebar edge, 1 grafik per tool. [nama, alamat register].
    // PENTING: alamat W006E-W0088 diurutkan mengikuti urutan di tabel gambar kedua (tebakan, belum dicek ke data asli).
    // Kalau nilai di grafik tidak cocok dengan tabel, tukar kode W di sini saja.
    // ===== PROG NO 38: urutan dan nama sesuai tabel kamera terbaru (= urutan register) =====
    // Tidak ada Edge Width Swash / Edge Width Part / Out Part / Part Range di PROG 38. PROG lain (44) memakai SHOW_ORDER di atas sampai urutannya dikirim.
    var SHOW_ORDER_38 = ['Edge Position','Rear Edge 1','Front Edge 1','Rear Edge 2','Front Edge 2','Rear Edge 3','Front Edge 3','Jig Edge',
        'X-Axis Front 1','X-Axis Front 2','X-Axis Rear 1','X-Axis Rear 2','Y-Axis Width',
        'Swash to Jig','Part 1','Part 2','Front 1','Front 2','Front 3','Front 4','Rear 1',
        'Front Fail Out 1','Front Fail Out 2','Front Fail Out 3','Front Fail In 1','Front Fail In 2','Front Fail In 3',
        'Rear Fail Out 1','Rear Fail Out 2','Rear Fail Out 3','Rear Fail In 1','Rear Fail In 2','Rear Fail In 3',
        'Count','Count Pass','Count Fail'];
    var DISPLAY_38 = {'Y-Axis Width':'Y-Axis Width Race', 'Part 1':'Part Width 1', 'Part 2':'Part Width 2',
                      'Count':'Total Data', 'Count Pass':'Total Count Pass', 'Count Fail':'Total Count Fail'};
    // Lebar race dan counter PROG 38, berurutan dari W006E (selang 2 register tiap tool, sama seperti tool di atasnya)
    var REG_38 = [['Front Fail Out 1','W006E'],['Front Fail Out 2','W0070'],['Front Fail Out 3','W0072'],
        ['Front Fail In 1','W0074'],['Front Fail In 2','W0076'],['Front Fail In 3','W0078'],
        ['Rear Fail Out 1','W007A'],['Rear Fail Out 2','W007C'],['Rear Fail Out 3','W007E'],
        ['Rear Fail In 1','W0080'],['Rear Fail In 2','W0082'],['Rear Fail In 3','W0084'],
        ['Count','W0086'],['Count Pass','W0088'],['Count Fail','W008A']];
    // ===== PROG NO 44: urutan sesuai tabel kamera (= urutan register, mulai W0016) =====
    // Di tabel, X-Axis Front Out dan Front In muncul dua kali; yang kedua diberi nama dalam 'X-Axis Front Out 2' / 'X-Axis Front In 2'
    // (tampil tetap 'X-Axis Front Out' / 'X-Axis Front In'). 17 tool posisi, 5 tool AI (Rear 1 dulu, baru Front 1-4), sisanya satu nilai.
    var ORDER_44 = ['Edge Position','Rear Edge 1','Rear Edge 2','Rear Edge 3','Front Edge 1','Front Edge 2','Front Edge 3',
        'Edge Width Swash','Edge Width Part','Out Part',
        'X-Axis Front 2','X-Axis Front 1','X-Axis Rear 2','X-Axis Rear 1','X-Axis Front Out 2','X-Axis Front In 2','Y-Axis Width',
        'Rear 1','Front 1','Front 2','Front 3','Front 4',
        'Part Range','Part Range 2',
        'Front Fail In 1','Front Fail In 2','Front Fail In 3','Front Fail Out 1','Front Fail Out 2','Front Fail Out 3',
        'Rear Fail Out 1','Rear Fail Out 2','Rear Fail Out 3','Rear Fail In 1','Rear Fail In 2','Rear Fail In 3',
        'Swash to Jig','Count','Count Pass','Count Fail'];
    function toolsDuo44() {
        var c = 0x16, t = [];
        ORDER_44.forEach(function (n, i) {
            if (i < 17) {
                t.push({name:n, charts:[{code:hex(c), kind:'pos', label:'Position X'}, {code:hex(c + 2), kind:'pos', label:'Position Y'}]}); c += 4;
            } else if (i < 22) {
                t.push({name:n, charts:[{code:hex(c), kind:'val', label:'Match Degree', pass:hex(c + 2), fail:hex(c + 4)}]}); c += 6;
            } else { t.push(one(n, hex(c))); c += 2; }
        });
        return t;
    }
    var ORDER = SHOW_ORDER;
    var NEW_REG = [['Part Range','W006E'],['Part Range 2','W0070'],
        ['Front Fail In 1','W0072'],['Front Fail In 2','W0074'],['Front Fail In 3','W0076'],
        ['Front Fail Out 1','W0078'],['Front Fail Out 2','W007A'],['Front Fail Out 3','W007C'],
        ['Rear Fail Out 1','W007E'],['Rear Fail Out 2','W0080'],['Rear Fail Out 3','W0082'],
        ['Rear Fail In 1','W0084'],['Rear Fail In 2','W0086'],['Rear Fail In 3','W0088']];
    var RACE_RE = /^(Race|Front Fail|Rear Fail|Count)/;   // tool lebar race/fail dan counter: tidak ikut analisa datum
    // ===== Tool yang alamat register-nya BELUM diketahui =====
    // Kartunya sudah tampil di urutan yang benar. Isi alamat W di sini (contoh 'W0090'), simpan, refresh: grafiknya langsung jalan.
    var PENDING_REG = {
        'Edge Width Swash':{x:'', y:''},
        'Edge Width Part':{x:'', y:''},
        'Out Part':{x:'', y:''},
        'Count':'', 'Count Pass':'', 'Count Fail':''
    };
    function pendingTools() {
        var q = function (c) { c = String(c || '').trim().toUpperCase(); return c || 'W????'; };
        var out = [];
        ['Edge Width Swash', 'Edge Width Part', 'Out Part'].forEach(function (n) {
            var r = PENDING_REG[n];
            out.push({name:n, charts:[{code:q(r.x), kind:'pos', label:'Position X'}, {code:q(r.y), kind:'pos', label:'Position Y'}]});
        });
        ['Count', 'Count Pass', 'Count Fail'].forEach(function (n) {
            out.push({name:n, charts:[{code:q(PENDING_REG[n]), kind:'val', label:typeLabel(n)}]});
        });
        return out;
    }
    // Nama tampil di judul kartu (mengikuti tabel kamera). Nama dalam kode tetap yang lama supaya foto dan analisa tidak rusak.
    var DISPLAY_NAME = {'X-Axis Front Out 2':'X-Axis Front Out', 'X-Axis Front In 2':'X-Axis Front In', 'X-Axis Front 2':'X-Axis Front Out', 'X-Axis Front 1':'X-Axis Front In',
                        'X-Axis Rear 2':'X-Axis Rear Out', 'X-Axis Rear 1':'X-Axis Rear In'};
    function sortTools(list, order) {
        var rank = function (n) { var i = order.indexOf(n); return i < 0 ? 1000 : i; };
        return list.map(function (t, i) { return {t:t, i:i}; })
            .sort(function (a, b) { return rank(a.t.name) - rank(b.t.name) || a.i - b.i; })
            .map(function (x) { return x.t; });
    }
    // Nomor kartu = nomor tetap di tabel Parameter Monitoring (posisi di SHOW_ORDER), bukan urutan tampil.
    // Jadi Swash to Jig selalu 35 dan Edge Width Swash selalu 08, apa pun susunan datanya. Tool di luar tabel diberi tanda '–'.
    function numOf(name) { var i = ORDER.indexOf(name); return i < 0 ? '–' : String(i + 1).padStart(2, '0'); }
    var EDGE_ORDER = ['Edge Position','Rear Edge 1','Front Edge 1','Rear Edge 2','Front Edge 2','Rear Edge 3','Front Edge 3',
                      'Jig Edge','X-Axis Front 1','X-Axis Front 2','X-Axis Rear 1','X-Axis Rear 2','Y-Axis Width'];
    function toolsTri() {
        var t = [{name:'Edge Position', charts:[{code:'W0016', kind:'pos', label:'Position X'}, {code:'W0018', kind:'pos', label:'Position Y'}]}];
        EDGE_ORDER.slice(1).forEach(function (n, i) {
            var a = 0x1A + 6 * i;
            t.push(tri(n, hex(a), hex(a + 2), hex(a + 4)));
        });
        t.push(one('Swash to Jig','W0062'), one('Part 1','W0064'), one('Part 2','W0066'),
               duo('Front 1','W0068','W006A'), duo('Front 2','W006C','W006E'), duo('Front 3','W0070','W0072'),
               duo('Front 4','W0074','W0076'), duo('Rear 1','W0078','W007A'),
               one('Race Front Pass 1','W007C'), one('Race Front Pass 2','W007E'), one('Race Front Fail 1','W0080'),
               one('Race Front Fail 2','W0082'), one('Race Rear Pass 1','W0084'), one('Race Rear Pass 2','W0086'),
               one('Race Rear Fail 1','W0088'));
        return t;
    }
    function toolsFor(prog, layout, split) {
        var order = layout !== 'duo' ? SHOW_ORDER : prog === '38' ? SHOW_ORDER_38 : prog === '44' ? ORDER_44 : SHOW_ORDER;
        var tools = sortTools(layout === 'tri' ? toolsTri() : (order === SHOW_ORDER_38 ? toolsDuo38() : order === ORDER_44 ? toolsDuo44() : toolsDuo()), order);
        if (layout === 'duo' && (prog === '44' || split)) {
            tools = tools.filter(function (tool) {
                return !/^Count/.test(tool.name) && !tool.charts.some(function (chart) { return chart.code === 'W0094'; });
            });
            tools.forEach(function (tool) { tool.log = 4; });
            tools.push(Object.assign(one('Swash to Jig', 'W0094'), {log:5, number:'37'}));
            tools.push(Object.assign(one('Count', 'W0096'), {log:5}));
        }
        return {order:order, tools:tools};
    }
    function toolsDuo() {
        var t = EDGE_ORDER.map(function (n, i) {
            return {name:n, charts:[{code:hex(0x16 + 4 * i), kind:'pos', label:'Position X'}, {code:hex(0x18 + 4 * i), kind:'pos', label:'Position Y'}]};
        });
        // Swash/Part cocok dengan nilai file lama (x10).
        t.push(one('Swash to Jig','W004A'), one('Part 1','W004C'), one('Part 2','W004E'));
        // AI = integer 32-bit, tiap tool 3 slot: Score (0-100), flag Pass, flag Fail. Urutan Front 2/3 mengikuti susunan lama.
        [['Front 1','W0050'],['Front 2','W0056'],['Front 3','W005C'],['Front 4','W0062'],['Rear 1','W0068']].forEach(function (a) {
            var c = parseInt(a[1].slice(1), 16);
            t.push({name:a[0], charts:[{code:a[1], kind:'val', label:'Match Degree', pass:hex(c + 2), fail:hex(c + 4)}]});
        });
        // W006E-W0088 = 14 register terakhir: Part Range dan lebar race fail (lihat NEW_REG).
        NEW_REG.forEach(function (a) { t.push(one(a[0], a[1])); });
        pendingTools().forEach(function (x) { t.push(x); });
        return t;
    }
    // PROG 38 susunan baru: register yang sama dengan toolsDuo sampai Rear 1, lalu lebar race dan counter dari REG_38.
    function toolsDuo38() {
        var t = toolsDuo().filter(function (x) { return SHOW_ORDER_38.indexOf(x.name) >= 0 && !/^(Count|Part Range)/.test(x.name) && !/Fail/.test(x.name); });
        REG_38.forEach(function (a) { t.push(one(a[0], a[1])); });
        return t;
    }
    function hex(v) { return 'W' + v.toString(16).toUpperCase().padStart(4, '0'); }
    // Susunan lama punya kolom Detection Point yang isinya hanya 0/1 di W001A.
    function detectLayout(data) {
        var v = data.map(function (r) { return r.W001A; }).filter(function (x) { return x !== null && x !== undefined; });
        return v.length && v.every(function (x) { return x === 0 || x === 1; }) ? 'tri' : 'duo';
    }
    // ===== Hubungan datum (tool → tool yang menjadi acuannya) =====
    // Sesuaikan dengan flowchart kamera. Tool yang tidak ada di sini = belum punya hubungan datum.
    // Diambil dari matriks datum di halaman lama.
    var E = 'Edge Position';
    var DATUM = {
        'Rear Edge 1':[E], 'Front Edge 1':[E], 'Rear Edge 2':[E], 'Front Edge 2':[E],
        'Rear Edge 3':[E], 'Front Edge 3':[E], 'Jig Edge':[E],
        'X-Axis Front 1':[E], 'X-Axis Front 2':[E], 'X-Axis Rear 1':[E], 'X-Axis Rear 2':[E], 'Y-Axis Width':[E],
        'Swash to Jig':[E, 'Jig Edge'],
        'Part 1':[E, 'Front Edge 1'], 'Part 2':[E, 'Front Edge 2'],
        'Front 1':[E, 'Front Edge 1'], 'Front 2':[E, 'Front Edge 2'], 'Front 3':[E, 'Front Edge 1'],
        'Front 4':[E, 'Front Edge 3'], 'Rear 1':[E, 'Rear Edge 1'],
        'Race Front Pass 1':[E, 'X-Axis Front 1', 'Y-Axis Width'], 'Race Front Fail 1':[E, 'X-Axis Front 1', 'Y-Axis Width'],
        'Race Front Pass 2':[E, 'X-Axis Front 2', 'Y-Axis Width'], 'Race Front Fail 2':[E, 'X-Axis Front 2', 'Y-Axis Width'],
        'Race Rear Pass 1':[E, 'X-Axis Rear 1', 'Y-Axis Width'],   'Race Rear Fail 1':[E, 'X-Axis Rear 1', 'Y-Axis Width'],
        'Race Rear Pass 2':[E, 'X-Axis Rear 2', 'Y-Axis Width']
    };
    var DARK_PAGE = false;   // true = latar seluruh halaman ikut gelap; false = hanya bagian grafik
    if (DARK_PAGE) { document.body.style.background = '#0a0f14'; }
    var PROG = '38';   // diganti otomatis sesuai tanggal yang dipilih (lihat show)
    var ROOT_EL = document.getElementById('aktRoot');
    var CSV_URL = ROOT_EL.getAttribute('data-csv');
    var JSON_URL = ROOT_EL.getAttribute('data-json');

    var root = document.getElementById('aktRoot');
    var list = document.getElementById('aktList');
    var info = document.getElementById('aktInfo');
    var tip = document.getElementById('aktTip');

    // ===== Baca data =====
    function csvRows(text, separator) {
        var rows = [], row = [], field = '', quoted = false;
        text = text.replace(/^\uFEFF/, '').replace(/\r\n?/g, '\n');
        for (var i = 0; i <= text.length; i++) {
            var ch = i === text.length ? '\n' : text[i];
            if (quoted) {
                if (ch === '"' && text[i + 1] === '"') { field += ch; i++; }
                else if (ch === '"') quoted = false;
                else field += ch;
            } else if (ch === '"' && !field.trim()) {
                field = ''; quoted = true;
            } else if (ch === separator || ch === '\n') {
                row.push(field.trim()); field = '';
                if (ch === '\n') { if (row.some(Boolean)) rows.push(row); row = []; }
            } else field += ch;
        }
        return rows;
    }
    function csvSeparator(text) {
        var header = text.split(/\r?\n/).find(function (line) { return line.replace(/["\s,;]/g, '') !== ''; }) || '';
        return (csvRows(header, ';')[0] || []).length > (csvRows(header, ',')[0] || []).length ? ';' : ',';
    }
    function parseCSV(text) {
        var rows = csvRows(text, csvSeparator(text));
        var head = rows.shift() || [];
        return rows.map(function (cells) {
            return Object.fromEntries(head.map(function (h, i) { return [h, cells[i] ?? '']; }));
        });
    }
    function num(v) {
        if (v === undefined || v === null || v === '') return null;
        if (typeof v === 'number') return v;
        var n = parseFloat(String(v));
        if (isNaN(n)) return null;
        // Kolom AI diekspor sebagai bilangan bulat 32-bit yang terbaca sebagai float (mis. 1.401298E-43 = 100).
        // Angka sebesar itu mustahil sebagai nilai ukur, jadi bit-nya dibaca ulang sebagai integer 32-bit.
        if (n !== 0 && Math.abs(n) < 1e-30) {
            var decoded = f32AsInt(n);
            if (decoded !== 0 && decoded !== -2147483648) n = decoded;
        }
        return n;
    }
    function f32AsInt(x) { var dv = new DataView(new ArrayBuffer(4)); dv.setFloat32(0, x); return dv.getInt32(0); }
    var SOURCE = '', KEYS_SEEN = [], LAYOUT = '';
    function key(k) { return String(k).toLowerCase().replace(/[^a-z0-9]/g, ''); }
    function pick(r, names) {
        for (var k in r) { if (names.indexOf(key(k)) >= 0) return r[k]; }
        return undefined;
    }
    function isW(k) { return /^w[0-9a-f]{4}$/i.test(String(k).trim()); }
    function normalize(rows, prog) {
        if (rows.length) KEYS_SEEN = Object.keys(rows[0]).slice(0, 12);
        var all = rows.map(function (r) {
            var t = pick(r, ['time','jam','waktu','t','label','timestamp','datetime']) || '';
            var d = pick(r, ['date','tanggal','tgl']) || '';
            var o = {t: String((d ? d + ' ' : '') + t), _p: pick(r, ['progno','prog','program','noprogram','programno'])};
            Object.keys(r).forEach(function (k) { if (isW(k)) o[k.trim().toUpperCase()] = num(r[k]); });
            return o;
        }).filter(function (o) { return Object.keys(o).some(isW); });
        var withProg = all.filter(function (o) { return o._p !== undefined && o._p !== null && o._p !== ''; });
        var p38 = all.filter(function (o) { return String(o._p).trim() === prog || String(parseFloat(o._p)) === prog; });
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
    // Daftar tanggal data. Tambah baris baru di sini setiap ada CSV baru di public/data/.
    var DATASETS = [          // sengaja kosong: sumber data hanya file yang diupload (daftar "Tersimpan di server")
    ];
    var DEFAULT_DATASET = DATASETS.length - 1;   // 0 = tanggal pertama, DATASETS.length - 1 = terbaru
    var BASE = ROOT_EL.getAttribute('data-base');
    function load(ds) {
        return fetch(BASE + '/' + ds.csv, {cache:'no-store'}).then(function (res) {
            if (!res.ok) throw new Error('csv');
            return res.text().then(function (t) {
                if (/^\s*</.test(t)) throw new Error('csv');   // halaman 404 Laravel, bukan CSV
                ds._src = ds.csv;
                return normalize(parseCSV(t), ds.prog || '38');
            });
        }).catch(function () {
            if (!ds.json) throw new Error('File public/data/' + ds.csv + ' tidak ditemukan.');
            return fetch(BASE + '/' + ds.json, {cache:'no-store'}).then(function (res) {
                if (!res.ok) throw new Error('File public/data/' + ds.csv + ' dan ' + ds.json + ' tidak ditemukan.');
                return res.json().then(function (j) {
                    ds._src = ds.json;
                    var rows = rowsFromJSON(j) || [];
                    if (!rows.length) KEYS_SEEN = Object.keys(j || {}).slice(0, 12);
                    return normalize(rows, ds.prog || '38');
                });
            });
        });
    }

    // ===== Statistik =====
    // st.red = indeks titik yang menyimpang jauh (±2σ / lonjakan). Hanya dipakai untuk analisa korelasi di popup NG,
    // TIDAK digambar di grafik. Titik yang digambar hanya titik merah NG dari penilaian AI.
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
            return {vals:vals, red:red, mean:null, sd:null};
        }
        var ok = vals.filter(function (v) { return v !== null; });
        if (!ok.length) return {vals:vals, red:red, mean:null, sd:null};
        var mean = ok.reduce(function (a, b) { return a + b; }, 0) / ok.length;
        var sd = Math.sqrt(ok.reduce(function (a, b) { return a + (b - mean) * (b - mean); }, 0) / ok.length);
        // Menyimpang = di luar rata-rata ± 2σ, atau lonjakan > 2σ dari titik sebelumnya yang sudah lewat ±1σ
        var prev = null;
        if (sd > 0) vals.forEach(function (v, i) {
            if (v === null) return;
            if (v < mean - 2 * sd || v > mean + 2 * sd) red.push(i);
            else if (prev !== null && prev.v - v > 2 * sd && v < mean - sd) red.push(i);
            else if (prev !== null && v - prev.v > 2 * sd && v > mean + sd) red.push(i);
            prev = {v:v, i:i};
        });
        return {vals:vals, red:red, mean:mean, sd:sd, lo:mean - 2 * sd, hi:mean + 2 * sd};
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
            el('text', {x:W / 2, y:H / 2, 'text-anchor':'middle'}, svg).textContent = ch.code === 'W????' ? 'Alamat register belum diisi (lihat PENDING_REG)' : 'Tidak ada data untuk kode ' + ch.code;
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
        var isOtherLog = function (r) {
            return (ch.log === 4 && !hasLog4(r) && hasLog5(r)) ||
                (ch.log === 5 && !hasLog5(r) && hasLog4(r));
        };
        st.vals.forEach(function (v, i) {
            if (isOtherLog(data[i])) return;
            if (v === null) { pen = false; return; }
            d += (pen ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(v).toFixed(1);
            pen = true;
        });
        if (ch.kind === 'det') {
            d = ''; pen = false;   // garis tangga untuk 0/1
            st.vals.forEach(function (v, i) {
                if (isOtherLog(data[i])) return;
                if (v === null) { pen = false; return; }
                d += pen ? ('H' + x(i).toFixed(1) + 'V' + y(v).toFixed(1)) : ('M' + x(i).toFixed(1) + ' ' + y(v).toFixed(1));
                pen = true;
            });
        }
        // Data jarang (mis. lebar race yang hanya terisi saat AI Fail): sambungkan titik-titik yang ada dengan garis (tanpa penanda titik).
        var sparse = ch.kind !== 'det' && ok.length > 0 && ok.length < n * 0.5;
        if (sparse) {
            d = ''; pen = false;
            st.vals.forEach(function (v, i) { if (v === null) return; d += (pen ? 'L' : 'M') + x(i).toFixed(1) + ' ' + y(v).toFixed(1); pen = true; });
        }
        el('path', {d:d, fill:'none', stroke:'#4da3ff', 'stroke-width':1.4, 'stroke-linejoin':'round'}, svg);
        // penanda NG: garis merah putus-putus di jam part NG (dari ringkasan AI)
        if (SUM && SUM.s && SUM.s.list) SUM.s.list.forEach(function (e) {
            if (e.i < n) el('line', {x1:x(e.i), x2:x(e.i), y1:T, y2:H - B, stroke:'#ff6b6b', 'stroke-width':1, opacity:.45, 'stroke-dasharray':'2 2'}, svg);
        });
        // hover
        var guide = el('line', {y1:T, y2:H - B, stroke:'#e6edf3', 'stroke-width':1, opacity:0}, svg);
        var hit = el('rect', {x:L, y:T, width:Math.max(0, W - L - R), height:H - T - B, fill:'transparent'}, svg);
        hit.addEventListener('mousemove', function (e) {
            var box = svg.getBoundingClientRect();
            var px = (e.clientX - box.left) * (W / box.width);
            var i = Math.round((px - L) / (W - L - R) * (n - 1));
            i = Math.max(0, Math.min(n - 1, i));
            if ((sparse || isOtherLog(data[i])) && st.vals[i] === null) {
                var best = -1;
                for (var q = 0; q < n; q++) { if (st.vals[q] !== null && (best < 0 || Math.abs(q - i) < Math.abs(best - i))) best = q; }
                if (best >= 0) i = best;
            }
            guide.setAttribute('x1', x(i)); guide.setAttribute('x2', x(i)); guide.setAttribute('opacity', .4);
            var v = st.vals[i];
            var txt = ch.kind === 'det' ? (v === 1 ? 'Detection Point 1 (terdeteksi)' : v === 0 ? 'Detection Point 0 (tidak terdeteksi)' : '–') : fmt(v);
            if (ch.kind !== 'det' && v === null) txt = 'tidak terdeteksi';
            tip.innerHTML = '<b>' + ch.label + '</b> · ' + ch.code + '<br>' + (data[i].t || '') + '<br>' + txt +
                (st.mean !== null && v !== null ? '<br>Selisih dari rata-rata: ' + fmt(v - st.mean) : '');
            tip.hidden = false;
            var tx = e.clientX + 14, ty = e.clientY + 14;
            if (tx + tip.offsetWidth > window.innerWidth - 8) tx = e.clientX - tip.offsetWidth - 14;
            tip.style.left = tx + 'px'; tip.style.top = ty + 'px';
        });
        hit.addEventListener('mouseleave', function () { tip.hidden = true; guide.setAttribute('opacity', 0); });
    }

    // ===== Susun halaman =====
    var rendered = [], DATA = [];

    // ===== Zoom grafik + foto tool =====
    var IMG_BASE = (root.getAttribute('data-img') || '').replace(/\/$/, '') + '/';
    // Foto PROG 38 memakai JPG. Foto asli PROG 44 tersimpan sebagai PNG.
    var PHOTOS = ['edge-position','front-edge-1','rear-edge-1','front-edge-2','rear-edge-2','front-edge-3','rear-edge-3','jig-edge',
        'x-axis-front-in','x-axis-front-out','x-axis-rear-in','x-axis-rear-out','y-axis-width','rear-1','front-1','front-2','front-3','front-4',
        'swash-to-jig','part-1','part-2','front-fail-out-1','front-fail-out-2','front-fail-out-3','front-fail-in-1','front-fail-in-2',
        'front-fail-in-3','rear-fail-in-1','rear-fail-in-2','rear-fail-in-3','rear-fail-out-1','rear-fail-out-2','rear-fail-out-3',
        // Tool baru yang belum ada gambarnya di dokumen: taruh file public/tool-img/<nama>.jpg, otomatis tampil.
        'edge-width-swash','edge-width-part','out-part','part-range','part-range-2'];
    // Nama tool di web -> nama foto. (Di dokumen: X-AXIS FRONT 1/2, REAR 1/2 = FRONT IN/OUT, REAR IN/OUT.)
    var PHOTO_ALIAS = {'x-axis-front-out-2':'x-axis-front-out', 'x-axis-front-in-2':'x-axis-front-in', 'x-axis-front-1':'x-axis-front-in', 'x-axis-front-2':'x-axis-front-out',
                       'x-axis-rear-1':'x-axis-rear-in',   'x-axis-rear-2':'x-axis-rear-out'};
    function photoSlug(name) {
        var s = String(name).toLowerCase().replace(/[^a-z0-9]+/g, '-').replace(/^-+|-+$/g, '');
        s = PHOTO_ALIAS[s] || s;
        return PHOTOS.indexOf(s) >= 0 ? s : null;
    }
    var ZBAR = '<div class="akt-zbar"><button type="button" data-z="out" title="Zoom out">&minus;</button><span class="zp">100%</span>' +
        '<button type="button" data-z="in" title="Zoom in">+</button><button type="button" data-z="reset" title="Kembali 100% (atau klik 2x grafik)">Reset</button>' +
        '<span class="zh">Ctrl + scroll = zoom &middot; drag = geser</span></div>';
    var Z_MIN = 1, Z_MAX = 16, Z_STEP = 1.5;
    function redrawCard(card) {
        rendered.forEach(function (r) { if (r.svg.closest('.akt-tool') === card) draw(r.svg, DATA, r.st, r.ch); });
    }
    function initZoom(card) {
        var z = {k:1, zs:[], pct:card.querySelector('.zp')};
        z.set = function (nk, ax, ref) {
            nk = Math.max(Z_MIN, Math.min(Z_MAX, nk));
            if (Math.abs(nk - z.k) < 0.001) return;
            ref = ref || z.zs[0];
            if (ax == null) ax = ref ? ref.clientWidth / 2 : 0;
            var anchor = ref ? (ref.scrollLeft + ax) / z.k : 0;
            z.k = nk;
            z.zs.forEach(function (sc) { sc.firstElementChild.style.width = (nk * 100) + '%'; sc.classList.toggle('is-z', nk > 1); });
            z.pct.textContent = Math.round(nk * 100) + '%';
            var target = anchor * nk - ax;
            z.zs.forEach(function (sc) { sc.scrollLeft = target; });
            redrawCard(card);
        };
        z.add = function (sc) {
            z.zs.push(sc);
            var lock = false;
            sc.addEventListener('scroll', function () {            // grafik dalam satu tool bergeser bersama
                if (lock) return; lock = true;
                z.zs.forEach(function (o) { if (o !== sc) o.scrollLeft = sc.scrollLeft; });
                lock = false;
            }, {passive:true});
            sc.addEventListener('wheel', function (e) {            // Ctrl + scroll = zoom di posisi kursor
                if (!(e.ctrlKey || e.metaKey)) return;
                e.preventDefault();
                z.set(z.k * (e.deltaY < 0 ? 1.25 : 1 / 1.25), e.clientX - sc.getBoundingClientRect().left, sc);
            }, {passive:false});
            var d = null;
            sc.addEventListener('pointerdown', function (e) {      // drag = geser
                if (z.k <= 1 || e.button !== 0) return;
                d = {x:e.clientX, l:sc.scrollLeft}; sc.classList.add('is-drag'); sc.setPointerCapture(e.pointerId);
            });
            sc.addEventListener('pointermove', function (e) { if (d) sc.scrollLeft = d.l - (e.clientX - d.x); });
            var end = function () { d = null; sc.classList.remove('is-drag'); };
            sc.addEventListener('pointerup', end); sc.addEventListener('pointercancel', end);
            sc.addEventListener('dblclick', function () { z.set(1); });
        };
        card.querySelector('.akt-zbar').addEventListener('click', function (e) {
            var b = e.target.closest('button'); if (!b) return;
            var a = b.getAttribute('data-z');
            z.set(a === 'in' ? z.k * Z_STEP : a === 'out' ? z.k / Z_STEP : 1);
        });
        return z;
    }
    function openLightbox(src, title) {
        var box = document.createElement('div'); box.className = 'akt-lb';
        box.innerHTML = '<span></span><img alt="">';
        box.firstChild.textContent = title; box.lastChild.src = src;
        var close = function () { box.remove(); document.removeEventListener('keydown', onKey); };
        var onKey = function (e) { if (e.key === 'Escape') close(); };
        box.addEventListener('click', close); document.addEventListener('keydown', onKey);
        document.body.appendChild(box);
    }
    function addPhoto(card, name) {
        var body = card.querySelector('.akt-body'), slug = photoSlug(name);
        if (!slug || !IMG_BASE.length) { body.classList.add('no-photo'); return; }
        var photoPath = (PROG === '38' ? '' : PROG + '/') + slug + (PROG === '44' ? '.png' : '.jpg');
        var src = IMG_BASE + photoPath;
        var fig = document.createElement('div'); fig.className = 'akt-photo'; fig.title = 'Klik untuk memperbesar';
        var img = new Image(); img.alt = 'Foto tool ' + name; img.loading = 'lazy';
        img.onerror = function () {   // foto belum ada: tetap sediakan kotak dengan ukuran sama supaya tata letak tidak berubah
            img.remove(); fig.classList.add('is-empty'); fig.title = '';
            cap.textContent = name + ' · foto belum ada (public/tool-img/' + photoPath + ')';
        };
        img.src = src;
        var cap = document.createElement('div'); cap.className = 'cap'; cap.textContent = name;
        fig.appendChild(img); fig.appendChild(cap);
        fig.addEventListener('click', function () { if (!fig.classList.contains('is-empty')) openLightbox(src, name); });
        body.appendChild(fig);
    }

    // ===== Panel (dipakai untuk detail part NG) =====
    var panel = document.getElementById('aktPanel'), back = document.getElementById('aktBack');
    function esc(s) { return String(s).replace(/[&<>"]/g, function (c) { return {'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;'}[c]; }); }
    function closePanel() { panel.hidden = true; back.hidden = true; }
    back.addEventListener('click', closePanel);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !panel.hidden) closePanel(); });

    function build(data) {
        DATA = data;
        list.innerHTML = '';
        rendered = [];
        var cnt = {1:0, 2:0, 3:0};
        var log = null;
        TOOLS.forEach(function (tool) {
            if (tool.log && tool.log !== log) {
                log = tool.log;
                var heading = document.createElement('h3');
                heading.className = 'akt-name';
                heading.textContent = 'Log ' + log;
                list.appendChild(heading);
            }
            // Count / Count Pass / Count Fail tidak digambar sebagai grafik: satu kartu ringkasan angka
            if (tool.name === 'Count Pass' || tool.name === 'Count Fail') return;
            if (tool.name === 'Count') { list.appendChild(countCard(data)); return; }
            var nG = tool.charts.length; cnt[nG]++;
            var det = null; tool.charts.forEach(function (c) { if (c.kind === 'det') det = c.code; });
            var card = document.createElement('article');
            card.className = 'akt-tool'; card.dataset.n = nG;
            var codes = tool.charts.map(function (c) { return c.code; }).join(' · ');
            card.innerHTML = '<div class="akt-tool-head"><span class="akt-no">' + (tool.number || numOf(tool.name)) + '</span>' +
                '<h3 class="akt-name"></h3>' +
                '<span class="akt-codes">' + codes + '</span></div>' +
                '<div class="akt-body"><div class="akt-left">' + ZBAR + '<div class="akt-row" style="--n:' + nG + '"></div></div></div>';
            card.querySelector('.akt-name').textContent = (PROG === '38' ? (DISPLAY_38[tool.name] || tool.name) : (DISPLAY_NAME[tool.name] || tool.name));
            var row = card.querySelector('.akt-row');
            var zoom = initZoom(card); addPhoto(card, tool.name);
            tool.charts.forEach(function (ch) {
                var st = analyse(data, ch, det);
                var box = document.createElement('div');
                box.className = 'akt-chart';
                var stat = ch.kind === 'det'
                    ? 'Terdeteksi ' + st.vals.filter(function (v) { return v === 1; }).length + ' / ' + st.vals.length
                    : 'Rata-rata ' + fmt(st.mean) + ' · σ ' + fmt(st.sd) +
                      (ch.pass ? ' · Pass ' + data.filter(function (r) { return r[ch.pass] === 1; }).length + ' · Fail ' + data.filter(function (r) { return r[ch.fail] === 1; }).length : '');
                box.innerHTML = '<div class="akt-chart-head"><span class="akt-chart-title"></span><span class="akt-chart-code">' + ch.code + '</span></div>' +
                    '<div class="akt-chart-stat">' + stat + '</div>';
                box.querySelector('.akt-chart-title').textContent = ch.label;
                var zs = document.createElement('div'), zi = document.createElement('div');
                zs.className = 'akt-zs'; zi.className = 'akt-zi'; zs.appendChild(zi); box.appendChild(zs); zoom.add(zs);
                var svg = el('svg', {class:'akt-svg', preserveAspectRatio:'none'}, zi);
                row.appendChild(box);
                ch.tool = tool.name; ch.log = tool.log; ch.st = st;
                rendered.push({svg:svg, st:st, ch:ch});
            });
            list.appendChild(card);
        });
        info.textContent = 'PROG NO ' + PROG + ' · susunan ' + LAYOUT + ' · sumber ' + SOURCE + ' · ' + data.length + ' data (' + (data[0] ? data[0].t : '') + ' – ' +
            (data.length ? data[data.length - 1].t : '') + ') · ' + TOOLS.length + ' tool: ' +
            cnt[3] + ' × 3 grafik, ' + cnt[2] + ' × 2 grafik, ' + cnt[1] + ' × 1 grafik';
        redraw(data);
    }
    function countCard(data) {
        var total = data.length, pass = null, fail = null, none = 0;
        var events = [];
        if (LAYOUT === 'duo') {
            var S = summarize(data);
            events = S.list.filter(function (e) { return !ngChart(e.sides[0].tool) && e.sides[0].tool === 'Not Good'; });
            if (S.cnt) { total = S.cnt.total; pass = S.cnt.good; fail = S.cnt.ng; none = 0; }
            else { pass = S.ok + S.okstar; fail = S.ng; none = total - pass - fail; }
        }
        var card = document.createElement('article');
        card.className = 'akt-tool'; card.dataset.n = '1';
        card.id = 'akt-counter-card';
        var log5 = TOOLS.some(function (tool) { return tool.log === 5; });
        var no = log5 ? '38' : numOf('Count'), last = log5 ? '40' : numOf('Count Fail');
        card.innerHTML = '<div class="akt-tool-head"><span class="akt-no">' + (last !== no && last !== '–' ? no + '–' + last : no) + '</span>' +
            '<h3 class="akt-name">Total Data · Pass · Fail</h3></div><div class="akt-cnt">' +
            '<div class="akt-cnt-t"><div class="k">Total Data</div><div class="v">' + NUM(total) + '</div><div class="s">part masuk pada pilihan ini</div></div>' +
            '<div class="akt-cnt-t"><div class="k">Total Count Pass</div><div class="v" style="color:#4ade80">' + (pass === null ? '–' : NUM(pass)) + '</div><div class="s">' + (pass === null || !total ? '' : pct(pass, total) + ' dari total') + '</div></div>' +
            '<div class="akt-cnt-t"><div class="k">Total Count Fail</div><div class="v" style="color:#ff6b6b">' + (fail === null ? '–' : NUM(fail)) + '</div><div class="s">' + (fail === null || !total ? '' : pct(fail, total) + ' dari total') + '</div></div></div>' +
            (none > 0 ? '<div class="akt-chart-stat" style="margin-top:8px">' + NUM(none) + ' part belum punya hasil AI (tidak masuk pass maupun fail)</div>' : '');
        if (events.length) {
            var actions = document.createElement('div');
            actions.className = 'toolbar';
            actions.style.padding = '0 14px 14px';
            events.forEach(function (event) {
                var button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn sm btn-danger';
                button.dataset.ngRecord = event.i;
                button.textContent = 'No Good · ' + jam(data[event.i].t);
                button.addEventListener('click', function () { openNgPart(event); });
                actions.appendChild(button);
            });
            card.appendChild(actions);
        }
        return card;
    }
    function redraw(data) { rendered.forEach(function (r) { if (r.svg.closest('.akt-tool').style.display !== 'none') draw(r.svg, data, r.st, r.ch); }); }

    var curFilter = 'all', curData = [];
    function applyFilter() {
        list.querySelectorAll('.akt-tool').forEach(function (c) { c.style.display = (curFilter === 'all' || c.dataset.n === curFilter) ? '' : 'none'; });
        redraw(curData);
    }

    // ===== Ringkasan Periode dari CSV (OK / OK* / NG, komposisi SET, hasil sisi FRONT/REAR) =====
    // Ringkasan bawaan diisi dari database, sedangkan data CSV W-register tidak masuk database.
    // Karena itu ringkasan dihitung di sini dari CSV yang sama dengan grafik, dengan aturan routing/OK/OK*/NG dari Diagram Blok.
    var AI_SLOT = {1:'W0050', 2:'W0056', 3:'W005C', 4:'W0062'};   // FRONT 1-4 (Score; Pass = +2; Fail = +4)
    var REAR_AI = 'W0068';                                          // REAR 1
    var RACE_COLS = ['W006E','W0070','W0072','W0074','W0076','W0078','W007A','W007C','W007E','W0080','W0082','W0084'];       // race, hanya terisi saat AI Fail
    // Batas lebar race untuk menentukan Pass. Selama null, AI Fail dihitung NG (OK* butuh batas ini).
    // Isi kalau sudah ada, contoh: {lo:28, hi:32}
    var RACE_LIMIT = null;
    var SUM = null;
    // Alamat AI dan lebar race dibaca dari susunan tool yang aktif, jadi ringkasan OK/NG ikut benar untuk PROG 38 maupun 44.
    function applyRegs() {
        var f = function (n) { for (var i = 0; i < TOOLS.length; i++) if (TOOLS[i].name === n) return TOOLS[i].charts[0].code; return null; };
        for (var k = 1; k <= 4; k++) { var c = f('Front ' + k); if (c) AI_SLOT[k] = c; }
        var r = f('Rear 1'); if (r) REAR_AI = r;
        var rc = TOOLS.filter(function (t) { return /^(Front|Rear) Fail /.test(t.name); }).map(function (t) { return t.charts[0].code; });
        if (rc.length) RACE_COLS = rc;
    }
    function slot(code, off) { return hex(parseInt(code.slice(1), 16) + off); }
    function raceVerdict(r) {      // AI Fail: OK* kalau semua lebar race Pass, selain itu NG
        if (!RACE_LIMIT) return 'NG';
        var v = RACE_COLS.map(function (c) { return r[c]; }).filter(function (x) { return x > 0; });
        return v.length && v.every(function (x) { return x >= RACE_LIMIT.lo && x <= RACE_LIMIT.hi; }) ? 'OK*' : 'NG';
    }
    function summarize(data) {
        var z = function () { return {OK:0, 'OK*':0, NG:0}; };
        var o = {total:data.length, sets:{1:0, 2:0, 3:0, 4:0}, noSet:0, front:z(), rear:z(), ok:0, okstar:0, ng:0, ngFront:0, ngRear:0, list:[]};
        data.forEach(function (r, idx) {
            var set = 0;
            for (var k = 1; k <= 4; k++) { if (r[AI_SLOT[k]] > 0) { set = k; break; } }
            if (set) o.sets[set]++; else o.noSet++;
            var f = null, rr = null;
            if (set) {
                var c = AI_SLOT[set];
                if (r[slot(c, 2)] === 1) f = 'OK';
                else if (r[slot(c, 4)] === 1) f = set === 1 ? raceVerdict(r) : 'NG';
            }
            if (r[slot(REAR_AI, 2)] === 1) rr = 'OK';
            else if (r[slot(REAR_AI, 4)] === 1) rr = raceVerdict(r);
            if (f) o.front[f]++;
            if (rr) o.rear[rr]++;
            if (f === 'NG') o.ngFront++;
            if (rr === 'NG') o.ngRear++;
            if (f === 'NG' || rr === 'NG') {
                o.ng++;
                // catat part NG untuk popup: sisi, tool yang gagal, skor AI, nilai race
                var sides = [];
                if (f === 'NG') sides.push({side:'FRONT', tool:'Front ' + set, score:r[AI_SLOT[set]]});
                if (rr === 'NG') sides.push({side:'REAR', tool:'Rear 1', score:r[REAR_AI]});
                o.list.push({i:idx, set:set, sides:sides,
                    race:RACE_COLS.filter(function (c) { return r[c] > 0; }).map(function (c) { return c + '=' + fmt(r[c]); })});
            }
            else if (f === 'OK*' || rr === 'OK*') o.okstar++;
            else if (f || rr) o.ok++;
        });
        return o;
    }
    var NUM = function (n) { return Number(n || 0).toLocaleString('id-ID'); };
    function kpiHtml(k, v, sub, attr) { return '<div class="kpi csv-sum"' + (attr || '') + '><div class="k">' + k + '</div><div class="v">' + v + '</div><div class="s">' + sub + '</div></div>'; }
    function segHtml(items) {
        return '<div class="segbar csv-sum">' + items.filter(function (i) { return i.v > 0; }).map(function (i) {
            return '<span' + (i.dark ? ' class="dark-text"' : '') + (i.a || '') + ' style="flex:' + i.v + ' 1 0;background:' + i.c + '" title="' + i.l + ' · ' + NUM(i.v) + (i.a ? ' · klik untuk detail' : '') + '">' + i.l + '</span>';
        }).join('') + '</div>';
    }
    function legHtml(items) {
        return '<div class="legend">' + items.map(function (i) {
            return '<span class="key"><i style="display:inline-block;width:10px;height:10px;border-radius:2px;background:' + i.c + '"></i>' + i.l + '</span>';
        }).join('') + '</div>';
    }
    var SETC = ['#3987e5', '#d95926', '#199e70', '#c98500'], GOOD = '#0ca30c', WARN = '#fab219', BAD = '#d03b3b';
    function applySummary() {
        if (!SUM) return;
        var S = SUM.s, kp = document.getElementById('kpis'), sb = document.getElementById('set-bar'), sd = document.getElementById('side-bars');
        if (!kp || !sb || !sd) return;
        var set24 = S.sets[2] + S.sets[3] + S.sets[4], nSet = S.sets[1] + set24;
        var yld = S.total ? ((S.ok + S.okstar) / S.total * 100).toFixed(2).replace('.', ',') + '%' : '–';
        kp.innerHTML =
            kpiHtml('Total part', NUM(S.total), SUM.range) +
            kpiHtml('OK', NUM(S.ok), 'FRONT &amp; REAR OK') +
            kpiHtml('OK*', NUM(S.okstar), RACE_LIMIT ? 'AI fail, race pass' : 'butuh batas race') +
            kpiHtml('NG', NUM(S.ng), NUM(S.ngRear) + ' REAR AI fail · ' + NUM(S.ngFront) + ' FRONT AI fail' + (S.ng ? '<br><u>klik untuk lihat detail NG ▸</u>' : ''),
                    S.ng ? ' data-ng="all" role="button" tabindex="0" title="Klik untuk lihat part NG dan penyebabnya"' : '') +
            kpiHtml('NG Ratio', S.total ? (S.ng / S.total * 100).toFixed(2).replace('.', ',') + '%' : '–',
                    NUM(S.ng) + ' NG / ' + NUM(S.total) + ' part<br>FRONT ' + (S.total ? (S.ngFront / S.total * 100).toFixed(2).replace('.', ',') : '0') +
                    '% · REAR ' + (S.total ? (S.ngRear / S.total * 100).toFixed(2).replace('.', ',') : '0') + '%',
                    S.ng ? ' data-ng="all" role="button" tabindex="0" title="Klik untuk lihat part NG"' : '') +
            kpiHtml('Yield', yld, '(OK + OK*) / total') +
            kpiHtml('SET 2–4', nSet ? (set24 / nSet * 100).toFixed(1).replace('.', ',') + '%' : '–', NUM(set24) + ' part tanpa verifikasi race');
        sb.innerHTML = segHtml([1, 2, 3, 4].map(function (k, i) { return {l:'SET ' + k, v:S.sets[k], c:SETC[i], dark:i === 3}; })) +
            legHtml([1, 2, 3, 4].map(function (k, i) { return {l:'SET ' + k + ' · ' + NUM(S.sets[k]), c:SETC[i]}; }));
        var row = function (n, d) {
            return '<div class="csv-sum" style="display:grid;grid-template-columns:64px 1fr;gap:10px;align-items:center;margin-bottom:8px"><b>' + n + '</b>' +
                segHtml([{l:'OK', v:d.OK, c:GOOD}, {l:'OK*', v:d['OK*'], c:WARN, dark:true}, {l:'NG', v:d.NG, c:BAD, a:' data-ng="' + n + '"'}]) + '</div>';
        };
        sd.innerHTML = row('FRONT', S.front) + row('REAR', S.rear) + legHtml([
            {l:'OK · F ' + NUM(S.front.OK) + ' / R ' + NUM(S.rear.OK), c:GOOD},
            {l:'OK* · F ' + NUM(S.front['OK*']) + ' / R ' + NUM(S.rear['OK*']), c:WARN},
            {l:'NG · F ' + NUM(S.front.NG) + ' / R ' + NUM(S.rear.NG), c:BAD}]);
        var rg = document.getElementById('scope-range'), st = document.getElementById('scope-status');
        if (rg) rg.textContent = 'Data CSV · ' + SUM.label + ' · PROG ' + PROG + ' · ' + (SCOPE_TXT[curScope] || '') + ' · ' + curDate + ' · ' + SUM.range;
        if (st) st.innerHTML = '<span class="csv-sum" style="font-size:12px;opacity:.8">sumber: ' + SUM.src + '</span>';
    }
    function updateSummary(data, ds) {
        if (LAYOUT !== 'duo') { SUM = null; return; }   // aturan ringkasan ini untuk susunan register baru
        SUM = {s:summarize(data), label:ds.label, src:SOURCE,
               range:(data.length ? jam(data[0].t).slice(0, 5) + ' – ' + jam(data[data.length - 1].t).slice(0, 5) : '')};
        applySummary();
    }
    // monitoring.js menulis ulang kartu ringkasan dari database; tulis ulang dengan data CSV kalau itu terjadi
    if (typeof MutationObserver !== 'undefined') {
        var obs = new MutationObserver(function () {
            var kp = document.getElementById('kpis');
            if (SUM && kp && !kp.querySelector('.csv-sum')) applySummary();
        });
        ['kpis', 'set-bar', 'side-bars', 'scope-range'].forEach(function (id) {
            var n = document.getElementById(id);
            if (n) obs.observe(n, {childList:true, characterData:true, subtree:true});
        });
    }

    // ===== Popup NG: klik kartu NG (atau bagian NG di bar FRONT/REAR) di ringkasan =====
    // Menampilkan part NG, tool yang gagal, skor AI, penyebab, grafik lain yang ikut menyimpang di jam yang sama,
    // dan tombol untuk membuka analisa datum atau melompat ke titik merah di grafik.
    var ngBox = document.getElementById('aktNg'), ngBack = document.getElementById('aktNgBack'), ngFilter = 'all', ngShown = [], ngHour = null;
    function closeNg() { ngBox.hidden = true; ngBack.hidden = true; }
    ngBack.addEventListener('click', closeNg);
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !ngBox.hidden) closeNg(); });
    function redMap() {   // jam ke-i → daftar grafik (selain grafik AI) yang menyimpang di jam itu
        var m = {};
        rendered.forEach(function (r) {
            if (r.ch.fail) return;
            r.st.red.forEach(function (i) { (m[i] = m[i] || []).push(r); });
        });
        return m;
    }
    function redName(r) { return r.ch.tool + (r.ch.kind === 'pos' ? ' ' + r.ch.label.replace('Position ', '') : r.ch.kind === 'det' ? ' Detection' : ''); }
    function sideWhy(s, e) {
        if (s.side === 'KAMERA') return 'Kolom Not Good bertambah di jam ini, tetapi AI tidak menilai Fail. Penyebab lain (mis. EDGE atau race); lihat grafik yang menyimpang di samping.' + (e.race.length ? ' · race: ' + e.race.join(', ') : '');
        var rc = e.race.length ? ' · race: ' + e.race.join(', ') : '';
        if (s.side === 'FRONT' && e.set > 1) return s.tool + ': AI menilai Fail (SET ' + e.set + ', tanpa verifikasi race)';
        return s.tool + ': AI menilai Fail' + (RACE_LIMIT ? ', lebar race di luar batas' : '; batas race belum diisi, jadi dihitung NG') + rc;
    }
    function ngMatch(e, f) { return f === 'all' || e.sides.some(function (s) { return s.side === f || s.tool === f; }); }
    function hourHtml(base) {   // NG per jam (mengikuti filter sisi/tool, tidak mengikuti filter jam)
        var order = [], tot = {}, ng = {};
        DATA.forEach(function (r) { var k = jam(r.t).slice(0, 2); if (!(k in tot)) { tot[k] = 0; ng[k] = 0; order.push(k); } tot[k]++; });
        base.forEach(function (e) { ng[jam(DATA[e.i].t).slice(0, 2)]++; });
        var mx = 0, top = null, avg = DATA.length ? base.length / DATA.length : 0;
        order.forEach(function (k) { if (ng[k] > mx || (ng[k] === mx && ng[k] && ng[k] / tot[k] > ng[top] / tot[top])) { mx = ng[k]; top = k; } });
        var h = '<div class="akt-p-label">NG per jam · klik batang untuk menyaring daftar</div><div class="akt-hr">';
        order.forEach(function (k) {
            var n = ng[k], rate = n / tot[k], hot = n >= 2 && avg > 0 && rate >= 2 * avg;
            h += '<div class="akt-hr-c' + (ngHour === k ? ' is-on' : '') + '" data-h="' + k + '" title="' + k + ':00 · NG ' + n + ' dari ' + tot[k] + ' part (' + (rate * 100).toFixed(1).replace('.', ',') + '%)">' +
                 '<span class="akt-hr-n">' + (n || '') + '</span><div class="akt-hr-bar' + (hot ? ' hot' : '') + '" style="height:' + (mx ? Math.max(n ? 4 : 1, Math.round(n / mx * 80)) : 1) + 'px"></div><span class="akt-hr-h">' + k + '</span></div>';
        });
        h += '</div>';
        if (ngHour !== null) h += '<div class="akt-p-chips"><button type="button" class="akt-p-chip" data-h="">Tampilkan semua jam (sekarang jam ' + esc(ngHour) + ')</button></div>';
        if (top && mx) {
            h += '<div class="akt-p-note">' + (base.length >= 3 && mx / base.length >= 0.5
                ? 'NG <b>bergerombol di jam ' + top + ':00</b> (' + mx + ' dari ' + base.length + ' NG, ' + Math.round(mx / base.length * 100) + '%). Cek kejadian di jam itu: ganti part, cahaya, suhu, atau kamera. Batang merah terang = jam dengan laju NG lebih dari 2× rata-rata.'
                : 'NG relatif <b>tersebar</b>. Jam terbanyak ' + top + ':00 (' + mx + ' NG, ' + (ng[top] / tot[top] * 100).toFixed(1).replace('.', ',') + '% dari part di jam itu). Kalau tersebar, penyebabnya lebih mungkin acak atau di tool AI, bukan kejadian di jam tertentu.') + '</div>';
        }
        return h;
    }
    // Tabel_Keputusan (Konfigurasi_Tool_Kamera_Thrust.xlsx): kesimpulan, penyebab fisik, tindakan
    var VERDICT = {
        V1:{c:'Datum utama bergeser; semua tool di bawahnya ikut bergeser', p:'Posisi part: centering, dudukan part di jig, jig aus atau kotor, miss handling', a:'Cek centering dan dudukan part, cek jig (per nomor jig bila ada). Jangan ubah datasheet AI.'},
        V2:{c:'Tepi lokal tidak tertangkap stabil; tool di bawahnya ikut terdampak', p:'Tetesan oli, kerak, pantulan cahaya, variasi part di area tepi; JIG EDGE: kondisi jig', a:'Bersihkan area, cek lighting, perbaiki ROI / threshold tool edge.'},
        V3:{c:'Datum sumbu race bergeser; hasil race tidak bisa dipercaya', p:'Sama seperti V2, pada area tool sumbu (X-AXIS / Y-AXIS)', a:'Perbaiki tool X-AXIS / Y-AXIS. Jangan pakai race sebagai pembanding sampai normal.'},
        V4:{c:'Part kemungkinan masuk set yang salah, sehingga AI yang salah dijalankan', p:'Nilai PART 1 / PART 2 / SWASH TO JIG dekat ambang; variasi celah part', a:'Review ambang PART 1 / PART 2 / SWASH TO JIG; cek FRONT EDGE 1 / 2 dan JIG EDGE.'},
        V8:{c:'Gangguan umum, bukan satu tool', p:'Lighting berubah, lensa kotor atau kabut oli, kamera bergeser, getaran', a:'Cek kebersihan lensa dan lighting, cek dudukan kamera.'},
        V5:{c:'AI miss-judgment (false reject)', p:'Datasheet AI belum mewakili kondisi ini', a:'Simpan gambar sebagai kandidat datasheet, review model AI.'},
        V6:{c:'NG nyata', p:'Susunan race / roller salah (roller paling depan atau paling belakang), miss handling', a:'Konfirmasi fisik, proses sebagai NG.'}
    };
    function verdictOf(t) {
        if (t === E) return 'V1';
        if (/^(X-Axis|Y-Axis)/.test(t)) return 'V3';
        if (/Edge/.test(t)) return 'V2';
        if (/^(Swash to Jig|Part [12])/.test(t)) return 'V4';   // Part Range bukan tool routing
        return null;
    }
    function causeHint(t) {
        var v = verdictOf(t);
        if (v) return v + ': ' + VERDICT[v].p;
        if (RACE_RE.test(t)) return 'Lebar race di luar kebiasaan: cek susunan race atau roller (V6)';
        return 'Cek tool ini dan datumnya';
    }
    function causeNote(rows, nA) {   // urutan cek mengikuti Tabel_Keputusan: V1/V2/V3, V4, V8, lalu V5/V6
        var st = rows.filter(function (x) { return x.d >= 0.2; });
        var nTools = rendered.filter(function (r) { return !r.ch.fail; }).length;
        var pick = function (fn) { return st.filter(function (x) { return fn(x.t); }); };
        var g1 = pick(function (t) { return t === E; }), g2 = pick(function (t) { return t !== E && /Edge/.test(t); }),
            g3 = pick(function (t) { return /^(X-Axis|Y-Axis)/.test(t); }), g4 = pick(function (t) { return /^(Swash to Jig|Part [12])/.test(t); });
        var v = null, who = [];
        if (g1.length) { v = 'V1'; who = g1; } else if (g2.length) { v = 'V2'; who = g2; } else if (g3.length) { v = 'V3'; who = g3; }
        else if (g4.length) { v = 'V4'; who = g4; } else if (nTools && st.length / nTools >= 0.3) { v = 'V8'; who = st; }
        var t;
        if (v) {
            var names = who.slice(0, 3).map(function (x) { return esc(x.n); }).join(', ');
            t = '<b>' + v + ' · ' + esc(VERDICT[v].c) + '.</b> Kemungkinan penyebab: ' + esc(VERDICT[v].p) + '. Tindakan: ' + esc(VERDICT[v].a) +
                ' <small>(grafik yang ikut menyimpang: ' + names + ')</small>';
        } else {
            t = '<b>V5 atau V6.</b> Datum dan routing tampak normal saat NG, jadi bedakan lewat race. Race OK = <b>V5 · ' + esc(VERDICT.V5.c) + '</b> (' + esc(VERDICT.V5.a) + '). ' +
                'Race NG = <b>V6 · ' + esc(VERDICT.V6.c) + '</b> (' + esc(VERDICT.V6.p) + '; ' + esc(VERDICT.V6.a) + ').' +
                (RACE_LIMIT ? '' : ' Selama batas race belum diisi, pembeda ini belum bisa dihitung.');
        }
        return '<div class="akt-p-note" style="border-left:3px solid var(--akt-red)">' + t +
               '<br><small>Dugaan dari korelasi dengan penyimpangan grafik (Tabel_Keputusan), belum status ABNORMAL dari aturan R1–R15.' + (nA < 5 ? ' Sampel NG sedikit.' : '') + '</small></div>';
    }
    function corrHtml(base) {   // grafik mana yang sering menyimpang saat NG
        var nA = base.length; if (!nA) return '';
        var aIdx = {}; base.forEach(function (e) { aIdx[e.i] = 1; });
        var rest = DATA.length - nA, rows = [];
        rendered.forEach(function (r) {
            if (r.ch.fail || !r.st.red.length) return;
            var a = 0; r.st.red.forEach(function (i) { if (aIdx[i]) a++; });
            if (!a) return;
            var pn = a / nA, po = rest > 0 ? (r.st.red.length - a) / rest : 0;
            rows.push({n:redName(r), t:r.ch.tool, a:a, pn:pn, po:po, d:pn - po});
        });
        rows.sort(function (x, y) { return y.d - x.d; });
        var h = '<div class="akt-p-label">Grafik yang berhubungan dengan NG</div>', pc = function (x) { return Math.round(x * 100) + '%'; };
        if (!rows.length) return h + '<div class="akt-p-note">Tidak ada grafik lain yang menyimpang bersamaan dengan NG.</div>' + causeNote([], nA);
        h += '<div class="akt-p-wrap"><table class="akt-p-table"><thead><tr><th>Grafik</th><th class="r">Menyimpang saat NG</th><th class="r">Menyimpang saat bukan NG</th><th class="r">Selisih</th><th>Indikasi</th><th>Kemungkinan penyebab</th></tr></thead><tbody>';
        rows.slice(0, 8).forEach(function (x) {
            var cls = x.d >= 0.4 ? 'is-far' : x.d >= 0.2 ? 'is-mid' : 'is-ok', tx = x.d >= 0.4 ? 'kuat' : x.d >= 0.2 ? 'sedang' : 'lemah';
            h += '<tr><td>' + esc(x.n) + '</td><td class="r">' + x.a + ' / ' + nA + ' (' + pc(x.pn) + ')</td><td class="r">' + pc(x.po) + '</td>' +
                 '<td class="r">' + (x.d >= 0 ? '+' : '−') + Math.round(Math.abs(x.d) * 100) + ' poin</td><td class="' + cls + '">' + tx + '</td><td style="font-size:13px;color:#d3dde7;min-width:220px">' + esc((tx === 'lemah' ? '(lemah, bisa kebetulan) ' : '') + causeHint(x.t)) + '</td></tr>';
        });
        h += '</tbody></table></div>' + causeNote(rows, nA) + '<div class="akt-p-note">Cara baca: kalau sebuah grafik menyimpang di ' + pc(rows[0].pn) + ' kejadian NG tetapi hanya ' + pc(rows[0].po) +
             ' saat bukan NG, grafik itu patut dicek lebih dulu. ' + (nA < 5 ? '<b>Sampel NG baru ' + nA + ' part, jadi ini baru indikasi.</b> ' : '') +
             'Ini korelasi, bukan bukti sebab-akibat.</div>';
        return h;
    }
    function openNg(f, keepHour) {
        if (!SUM) return;
        ngFilter = f || 'all'; if (!keepHour) ngHour = null;
        var S = SUM.s, L = S.list, rm = redMap(), tools = {}, order = [];
        L.forEach(function (e) { e.sides.forEach(function (s) { if (!(s.tool in tools)) { tools[s.tool] = 0; order.push(s.tool); } tools[s.tool]++; }); });
        order.sort();
        var base = L.filter(function (e) { return ngMatch(e, ngFilter); });
        var rt = function (n) { return S.total ? (n / S.total * 100).toFixed(2).replace('.', ',') + '%' : '–'; };
        ngShown = base.filter(function (e) { return ngHour === null || jam(DATA[e.i].t).slice(0, 2) === ngHour; });
        var h = '<div class="akt-p-head"><div><h3 class="akt-p-title" id="aktNgTitle">Part NG · ' + esc(SUM.label) + '</h3>' +
            '<div class="akt-p-sub">' + NUM(S.ng) + ' part NG dari ' + NUM(S.total) + ' · ' + esc(SCOPE_TXT[curScope] || '') + ' · ' + esc(curDate) +
            ' · NG Ratio ' + rt(S.ng) + ' · ' + NUM(S.ngFront) + ' FRONT AI fail, ' + NUM(S.ngRear) + ' REAR AI fail</div></div>' +
            '<button type="button" class="akt-p-close" data-act="close" aria-label="Tutup">✕</button></div>';
        h += '<div class="akt-p-label">NG per tool · klik untuk menyaring</div><div class="akt-p-chips">';
        var chip = function (v, txt) { return '<button type="button" class="akt-p-chip' + (ngFilter === v ? ' is-on' : '') + '" data-f="' + esc(v) + '">' + esc(txt) + '</button>'; };
        h += chip('all', 'Semua · ' + NUM(S.ng) + ' · ratio ' + rt(S.ng));
        if (S.ngFront) h += chip('FRONT', 'FRONT · ' + NUM(S.ngFront) + ' · ratio ' + rt(S.ngFront));
        if (S.ngRear) h += chip('REAR', 'REAR · ' + NUM(S.ngRear) + ' · ratio ' + rt(S.ngRear));
        order.forEach(function (t) { h += chip(t, (t === 'Not Good' ? 'Counter Not Good' : t.toUpperCase() + ' AI Fail') + ' · ' + NUM(tools[t]) + ' · ratio ' + rt(tools[t])); });
        h += '</div>' + hourHtml(base) + corrHtml(base) + '<div class="akt-ng-bar"><span class="akt-p-sub">Menampilkan ' + NUM(ngShown.length) + ' part' +
            (ngShown.length > 300 ? ' (300 pertama; unduh CSV untuk semuanya)' : '') + '</span><span class="sp"></span>' +
            '<button type="button" class="akt-ng-btn" data-act="csv">⬇ Unduh daftar NG (CSV)</button></div>';
        if (!ngShown.length) {
            h += '<div class="akt-p-note">Tidak ada part NG pada pilihan ini.</div>';
        } else {
            h += '<div class="akt-p-wrap"><table class="akt-p-table akt-ng-table"><thead><tr><th>#</th><th>Jam</th><th>SET</th><th>Sisi · tool</th>' +
                '<th class="r">Skor AI</th><th>Penyebab</th><th>Grafik lain yang menyimpang di jam ini</th><th></th></tr></thead><tbody>';
            ngShown.slice(0, 300).forEach(function (e, n) {
                var others = [], seen = {};
                (rm[e.i] || []).forEach(function (r) { var nm = redName(r); if (!seen[nm]) { seen[nm] = 1; others.push(nm); } });
                var oh = others.length
                    ? others.slice(0, 8).map(function (x) { return '<span>' + esc(x) + '</span>'; }).join('') + (others.length > 8 ? '<span>+' + (others.length - 8) + ' lainnya</span>' : '')
                    : '<small>tidak ada grafik lain yang menyimpang</small>';
                h += '<tr><td>' + (n + 1) + '</td><td>' + esc(jam(DATA[e.i].t)) + '</td><td>' + (e.set || '–') + '</td>' +
                    '<td>' + e.sides.map(function (s) { return esc(s.side + ' · ' + s.tool); }).join('<br>') + '</td>' +
                    '<td class="r">' + e.sides.map(function (s) { return fmt(s.score); }).join(' / ') + '</td>' +
                    '<td class="why">' + e.sides.map(function (s) { return esc(sideWhy(s, e)); }).join('<br>') + '</td>' +
                    '<td><div class="akt-ng-others">' + oh + '</div></td><td><div class="akt-ng-act">' +
                    e.sides.map(function (s) {
                        var tl = e.sides.length > 1 ? ' ' + esc(s.tool) : '';
                        return '<button type="button" data-act="an" data-i="' + e.i + '" data-tool="' + esc(s.tool) + '">Analisa' + tl + '</button>' +
                               (s.side === 'KAMERA' ? '' : '<button type="button" data-act="go" data-i="' + e.i + '" data-tool="' + esc(s.tool) + '">Lihat grafik' + tl + '</button>');
                    }).join('') + '</div></td></tr>';
            });
            h += '</tbody></table></div>';
        }
        h += '<div class="akt-p-note">Jumlah NG mengikuti kolom Not Good di CSV (bila ada); baris "KAMERA · Not Good" berarti AI tidak menilai Fail di jam itu. Tanpa kolom itu, NG dihitung dari AI Fail. ' +
             '"Analisa" membuka panel datum untuk part NG tersebut, sedangkan "Lihat grafik" menggulir ke grafik AI tool itu dan menyorot titik merahnya. ' +
             'NG Ratio = jumlah NG dibagi total part; garis merah putus-putus di grafik menandai jam part NG.</div>';
        ngBox.innerHTML = h; ngBox.hidden = false; ngBack.hidden = false;
        ngBox.querySelector('.akt-p-close').focus();
    }
    function ngChart(tool) { for (var i = 0; i < rendered.length; i++) { if (rendered[i].ch.tool === tool && rendered[i].ch.fail) return rendered[i]; } return null; }
    function ngCsv() {
        var q = function (s) { return '"' + String(s).replace(/"/g, '""') + '"'; };
        var lines = [['TANGGAL_PRODUKSI', 'SHIFT', 'WAKTU', 'SET', 'SISI', 'TOOL', 'SKOR_AI', 'PENYEBAB', 'GRAFIK_MENYIMPANG_LAIN'].join(',')], rm = redMap();
        ngShown.forEach(function (e) {
            var r = DATA[e.i], others = [], seen = {};
            (rm[e.i] || []).forEach(function (x) { var nm = redName(x); if (!seen[nm]) { seen[nm] = 1; others.push(nm); } });
            e.sides.forEach(function (s) {
                lines.push([r._d, r._s, jam(r.t), e.set || '', s.side, s.tool, s.score, q(sideWhy(s, e)), q(others.join('; '))].join(','));
            });
        });
        var a = document.createElement('a');
        a.href = URL.createObjectURL(new Blob([lines.join('\n')], {type:'text/csv;charset=utf-8'}));
        a.download = 'part_NG_' + curDate + '_' + curScope + '_PROG' + PROG + '.csv';
        document.body.appendChild(a); a.click(); a.remove();
    }
    ngBox.addEventListener('click', function (e) {
        var b = e.target.closest ? e.target.closest('[data-act],[data-f],[data-h]') : null; if (!b) return;
        var act = b.getAttribute('data-act');
        if (b.hasAttribute('data-h')) { var hv = b.getAttribute('data-h'); ngHour = (hv === '' || ngHour === hv) ? null : hv; openNg(ngFilter, true); return; }
        if (!act) { openNg(b.getAttribute('data-f'), true); return; }
        if (act === 'close') { closeNg(); return; }
        if (act === 'csv') { ngCsv(); return; }
        var r = ngChart(b.getAttribute('data-tool')), i = +b.getAttribute('data-i');
        if (act === 'an') {
            closeNg();
            var ent = SUM && SUM.s.list.filter(function (x) { return x.i === i; })[0];
            if (ent) openNgPart(ent);
            return;
        }
        if (!r) return;
        closeNg();
        // act === 'go': tampilkan grafiknya (reset filter jumlah grafik kalau tersembunyi), gulir, sorot titik merahnya
        if (r.svg.closest('.akt-tool').style.display === 'none') {
            var all = root.querySelector('#aktCount .akt-chip[data-f="all"]'); if (all) all.click();
        }
        var box = r.svg.closest('.akt-chart');
        box.scrollIntoView({behavior:'smooth', block:'center'});
        box.classList.add('akt-flash');
        var dot = r.svg.querySelector('.akt-ngdot[data-i="' + i + '"]');
        if (dot) dot.classList.add('akt-pulse');
        setTimeout(function () { box.classList.remove('akt-flash'); if (dot) dot.classList.remove('akt-pulse'); }, 4500);
    });
    // kartu NG di ringkasan (di luar section ini, diisi ulang oleh applySummary) → delegasi di document
    document.addEventListener('click', function (e) {
        var b = e.target && e.target.closest ? e.target.closest('[data-ng]') : null;
        if (b && SUM) openNg(b.getAttribute('data-ng'));
    });
    document.addEventListener('keydown', function (e) {
        if ((e.key === 'Enter' || e.key === ' ') && e.target && e.target.getAttribute && e.target.getAttribute('data-ng') && SUM) {
            e.preventDefault(); openNg(e.target.getAttribute('data-ng'));
        }
    });

    // ===== Terhubung ke filter di atas: Tanggal produksi, Periode (Shift), Export CSV =====
    // Tanggal produksi = 07.30 sampai 07.30 hari berikutnya. Shift 1 07.30-20.00, Shift 2 20.00-07.30.
    var STORE = [], ALL_DATES = {}, curDS = 0, curDate = '', curScope = 'day', curProg = '38';
    var fLine = document.getElementById('f-line'), curLine = '';
    var summaryPanel = document.getElementById('monitoring-summary');
    function inLine(i) { return (DATASETS[i]?.line || '') === curLine; }
    function progOf(i) { return DATASETS[i].prog || '38'; }
    // Daftar tanggal mencakup semua program. Data grafik tetap mengikuti program aktif.
    function calcDates() {
        ALL_DATES = {};
        STORE.forEach(function (st, i) {
            if (!st.rows || !inLine(i)) return;
            Object.keys(st.dates).forEach(function (d) {
                (ALL_DATES[d] ||= new Set()).add(progOf(i));
            });
        });
    }
    function programsOn(date) {
        return Array.from(ALL_DATES[date] || []).sort(function (a, b) { return a.localeCompare(b, undefined, {numeric:true}); });
    }
    function onProg(p) {
        if (!ALL_DATES[curDate]?.has(p)) return;
        curProg = p;
        onDate(curDate);
    }
    var progBtns = [], onCls = ['is-on'], progGroupEl = null;
    var topPlaced = false;
    function markProg() {
        progBtns.forEach(function (x) {
            var on = x.p === curProg;
            onCls.forEach(function (c) { x.b.classList.toggle(c, on); });
            x.b.setAttribute('aria-pressed', on ? 'true' : 'false');
            if (topPlaced) {   // warna aktif diberikan langsung supaya tidak bergantung pada class halaman induk
                x.b.style.background = on ? '#2457d6' : 'transparent';
                x.b.style.color = on ? '#fff' : '';
                x.b.style.fontWeight = on ? '700' : '';
                x.b.style.boxShadow = on ? '0 0 0 1px #5b8cff inset' : 'none';
            }
        });
    }
    // Tombol PROG NO dipasang di bar filter atas (di sebelah Periode) dengan meniru tampilan tombol Periode.
    // Kalau bar filter atas tidak ditemukan, tombol tetap muncul di bagian Grafik per Tool.
    function buildProgChips() {
        var ps = programsOn(curDate);
        if (progBtns.length) {
            if (progBtns.map(function (x) { return x.p; }).join('|') === ps.join('|')) { markProg(); return; }
            // ada PROG baru (atau PROG hilang) setelah upload/hapus: bangun ulang tombolnya
            if (progGroupEl && progGroupEl.parentNode) progGroupEl.parentNode.removeChild(progGroupEl);
            progGroupEl = null; progBtns = []; topPlaced = false; onCls = ['is-on'];
        }
        if (!ps.length) {
            document.getElementById('aktProg').replaceChildren();
            return;
        }
        var scope = document.getElementById('f-scope'), wrap = scope && scope.parentNode, placed = false;
        if (scope && wrap && wrap.children.length > 1 && scope.querySelector('button')) {
            try {
                var bs = [].slice.call(scope.querySelectorAll('button')), sg = bs.map(function (b) { return b.className.split(/\s+/).filter(Boolean); });
                var common = sg[0].filter(function (c) { return sg.every(function (a) { return a.indexOf(c) >= 0; }); });
                var act = [];
                sg.forEach(function (a) { a.forEach(function (c) { if (common.indexOf(c) < 0 && act.indexOf(c) < 0 && sg.filter(function (x) { return x.indexOf(c) >= 0; }).length === 1) act.push(c); }); });
                var g = wrap.cloneNode(true), gs = g.querySelector('#f-scope');
                var lab = [].filter.call(g.children, function (c) { return !c.contains(gs); })[0];
                [].forEach.call(g.querySelectorAll('[id]'), function (n) { n.removeAttribute('id'); });
                g.removeAttribute('id'); gs.innerHTML = '';
                ps.forEach(function (p) {
                    var b = bs[0].cloneNode(true), k = b.children;
                    b.removeAttribute('data-scope'); b.className = common.join(' '); b.type = 'button';
                    if (k.length >= 2) { k[0].textContent = 'PROG ' + p; k[1].remove(); }
                    else if (k.length === 1) {   // teks utama berupa text node di samping elemen kecil (mis. 'Shift 1' + jam): buang elemen kecilnya
                        [].slice.call(b.childNodes).forEach(function (n) { b.removeChild(n); });
                        b.appendChild(document.createTextNode('PROG ' + p));
                    } else b.textContent = 'PROG ' + p;
                    b.addEventListener('click', function (e) { e.stopPropagation(); onProg(p); });
                    gs.appendChild(b); progBtns.push({b:b, p:p});
                });
                if (lab) lab.textContent = 'PROG NO';
                wrap.parentNode.insertBefore(g, wrap); progGroupEl = g;
                if (act.length) onCls = act;
                placed = true; topPlaced = true;
            } catch (e) { progBtns = []; }
        }
        if (!placed) {
            var box = document.getElementById('aktProg'); box.innerHTML = ''; onCls = ['is-on'];
            ps.forEach(function (p) {
                var b = document.createElement('button'); b.type = 'button'; b.className = 'akt-chip'; b.textContent = 'PROG NO ' + p;
                b.addEventListener('click', function () { onProg(p); }); box.appendChild(b); progBtns.push({b:b, p:p});
            });
        }
        markProg();
    }
    var SCOPE_TXT = {shift1:'Shift 1 · 07.30–20.00', shift2:'Shift 2 · 20.00–07.30', day:'Harian · 2 shift'};
    var fDate = document.getElementById('f-date');
    function annotate(rows, ds) {
        rows.forEach(function (r) {
            r._source = ds.csv || '';
            var m = /(\d{4})[\/-](\d{1,2})[\/-](\d{1,2})/.exec(r.t), d = null;
            if (m) d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3]));
            else if (ds.date) { var q = ds.date.split('-'); d = new Date(Date.UTC(+q[0], +q[1] - 1, +q[2])); }
            var tm = /(\d{1,2}):(\d{2})/.exec(jam(r.t)), mins = tm ? (+tm[1]) * 60 + (+tm[2]) : 0;
            if (!d) { r._d = ''; r._s = 0; return; }
            if (mins < 450) d = new Date(d.getTime() - 86400000);   // sebelum 07.30 = masih tanggal produksi kemarin
            r._d = d.toISOString().slice(0, 10);
            r._s = (mins >= 450 && mins < 1200) ? 1 : 2;
        });
    }
    function dayLabel(d) {
        var t = new Date(d + 'T00:00:00');
        return t.toLocaleDateString('id-ID', {weekday:'short', day:'2-digit', month:'short', year:'numeric'});
    }
    function datesOf(i) { return (STORE[i] && STORE[i].rows && inLine(i)) ? STORE[i].dates : {}; }
    function fillDateSelect() {
        if (!fDate) return;
        var keys = Object.keys(ALL_DATES).sort().reverse();
        fDate.disabled = !keys.length;
        if (!keys.length) {
            fDate.replaceChildren(new Option('Belum ada tanggal produksi', ''));
            return;
        }
        fDate.innerHTML = keys.map(function (d) {
            return '<option value="' + d + '">' + dayLabel(d) + ' · ' + NUM(ALL_DATES[d].size) + ' PROG</option>';
        }).join('');
        fDate.value = curDate;
    }
    function fillDatasetSelect() {
        sel.innerHTML = '';
        DATASETS.forEach(function (ds, i) {
            if (!datesOf(i)[curDate] || progOf(i) !== curProg) return;
            var o = document.createElement('option');
            o.value = i; o.textContent = ds.label;
            sel.appendChild(o);
        });
        sel.value = curDS;
    }
    function render() {
        var st = STORE[curDS], ds = DATASETS[curDS];
        closePanel(); closeNg(); tip.hidden = true;
        if (!st || !st.rows) {
            list.innerHTML = '<div class="akt-empty">Data ' + esc(ds ? ds.label : '') + ' belum bisa dimuat: ' + esc(st ? st.err : '') + '</div>';
            return;
        }
        var duo = allRows().filter(function (r) { return r._d === curDate; });
        LAYOUT = st.layout === 'duo' || duo.some(hasLog5) ? 'duo' : st.layout;
        var rows = (LAYOUT === 'duo' ? duo : allRows(curProg, LAYOUT).filter(function (r) { return r._d === curDate; }))
            .sort(function (a, b) { return tkey(a).localeCompare(tkey(b)); });
        PROG = ds.prog || '38'; SOURCE = 'file pada periode terpilih';
        var config = toolsFor(PROG, LAYOUT, rows.some(hasLog5));
        ORDER = config.order; TOOLS = config.tools;
        if (LAYOUT === 'duo') applyRegs();
        curData = rows;
        if (!rows.length) {
            rendered = [];
            list.innerHTML = '<div class="akt-empty">Tidak ada data ' + esc(ds.label) + ' untuk ' + esc(dayLabel(curDate)) + ' · ' + esc(SCOPE_TXT[curScope]) + '.</div>';
            info.hidden = false; info.textContent = 'PROG NO ' + PROG + ' · ' + SOURCE + ' · 0 data pada pilihan ini';
            SUM = {s:summarize([]), label:ds.label, src:SOURCE, range:''};
            if (LAYOUT === 'duo') applySummary();
            return;
        }
        info.hidden = false;
        build(rows);
        info.textContent += ' · ' + ds.label + ' · ' + SCOPE_TXT[curScope] + ' · tampilan v30';
        info.textContent += diagRegs(rows);
        updateSummary(rows, ds);   // dihitung sebelum grafik digambar ulang supaya penanda NG ikut tampil
        applyFilter();
    }
    function selectLine(line) {
        curLine = line;
        if (fLine) fLine.value = line;
        curDS = -1;
        calcDates();
        var latest = Object.keys(ALL_DATES).sort().pop();
        if (latest) {
            onDate(ALL_DATES[curDate] ? curDate : latest);
            return;
        }
        curDate = '';
        SUM = null;
        rendered = []; curData = [];
        closePanel(); closeNg(); tip.hidden = true;
        recapBox.hidden = true; rankBox.hidden = true;
        info.hidden = true;
        if (summaryPanel) summaryPanel.hidden = true;
        list.innerHTML = '<div class="akt-empty">Belum ada data CSV untuk Line yang dipilih.</div>';
        buildProgChips(); fillDateSelect(); fillDatasetSelect();
    }
    // Cek per tanggal: kolom W yang dipakai grafik tapi kosong di CSV, dan kolom W di CSV yang belum dipakai grafik mana pun.
    function diagRegs(rows) {
        var used = {}, has = {};
        TOOLS.forEach(function (t) { t.charts.forEach(function (c) { [c.code, c.pass, c.fail].forEach(function (k) { if (k && !/^Count/.test(t.name)) used[k] = t.name; }); }); });
        rows.forEach(function (r) { Object.keys(r).forEach(function (k) { if (isW(k) && r[k]) has[k] = 1; }); });
        var empty = Object.keys(used).filter(function (k) { return !has[k] && !/\?/.test(k); }).sort();
        var spare = Object.keys(has).filter(function (k) { return !used[k]; }).sort();
        return ' · Kolom terpakai tapi kosong di tanggal ini: ' + (empty.length ? empty.map(function (k) { return k + ' (' + used[k] + ')'; }).join(', ') : 'tidak ada') +
            ' · Kolom di CSV yang belum dipakai: ' + (spare.length ? spare.join(', ') : 'tidak ada');
    }
    function onDate(v) {
        if (!ALL_DATES[v]) return;
        if (summaryPanel) summaryPanel.hidden = false;
        recapBox.hidden = false; rankBox.hidden = false;
        curDate = v;
        if (!ALL_DATES[v].has(curProg)) curProg = programsOn(v)[0];
        if (!datesOf(curDS)[v] || progOf(curDS) !== curProg) {
            curDS = DATASETS.findIndex(function (_, i) { return datesOf(i)[v] && progOf(i) === curProg; });
        }
        buildProgChips(); fillDateSelect(); fillDatasetSelect(); render();
    }
    function onDataset(i) {
        curDS = i;
        var ds = datesOf(i);
        if (!ds[curDate]) {
            curDate = Object.keys(ds).sort().reverse()[0] || curDate;
            if (fDate) fDate.value = curDate;
            fillDatasetSelect();
        }
        render();
    }
    var excelSelect = document.getElementById('monitoring-excel');
    var excelButton = document.getElementById('monitoring-excel-export');
    if (excelSelect && excelButton) excelSelect.addEventListener('change', function () {
        excelButton.classList.toggle('hidden', !excelSelect.value);
        document.getElementById('monitoring-excel-status').textContent = '';
    });
    if (excelSelect && excelButton) excelButton.addEventListener('click', async function () {
        var program = excelSelect.value;
        if (!program) return;
        var status = document.getElementById('monitoring-excel-status');
        excelSelect.disabled = true;
        excelButton.disabled = true;
        status.textContent = 'Membuat Excel PROG ' + program + '?';
        try {
            var rows = allRows(program, 'duo').filter(function (r) { return r._d === curDate; });
            var layout = 'duo';
            if (!rows.length) {
                rows = allRows(program, 'tri').filter(function (r) { return r._d === curDate; });
                layout = 'tri';
            }
            if (!rows.length) throw new Error('PROG ' + program + ' belum punya data pada periode ini.');
            rows.sort(function (a, b) { return tkey(a).localeCompare(tkey(b)); });
            var registers = Array.from(new Set(rows.flatMap(function (r) {
                return Object.keys(r).filter(function (code) { return isW(code) && CNT.indexOf(code) < 0; });
            }))).sort();
            var tools = toolsFor(program, layout, rows.some(hasLog5)).tools;
            var charts = tools.filter(function (t) { return !/^Count/.test(t.name); }).flatMap(function (t) {
                return t.charts.filter(function (c) { return rows.some(function (r) { return r[c.code] != null && r[c.code] !== 0; }); })
                    .map(function (c) { return {register:c.code, title:t.name, metric:c.label, pass:c.pass, fail:c.fail,
                        group:c.pass && c.fail ? 'AI' : c.kind === 'pos' ? 'Posisi' : 'Ukuran'}; });
            });
            var previous = {prog:PROG, curProg:curProg, tools:TOOLS, ai:AI_SLOT, rear:REAR_AI, race:RACE_COLS};
            var report, parts;
            try {
                PROG = curProg = program; TOOLS = tools; AI_SLOT = {};
                applyRegs();
                report = summarize(rows);
                var ng = new Map(report.list.map(function (entry) { return [entry.i, entry]; }));
                parts = rows.map(function (row, i) {
                    var part = summarizeBase([row]), event = ng.get(i);
                    var verdict = function (s) { return Object.keys(s).find(function (k) { return s[k]; }) || null; };
                    return {set:[1, 2, 3, 4].find(function (k) { return part.sets[k]; }) || null,
                        front:verdict(part.front), rear:verdict(part.rear),
                        result:event ? 'NG' : report.cnt ? null : part.okstar ? 'OK*' : part.ok ? 'OK' : null,
                        reason:event ? event.sides.map(function (s) {
                            return s.tool + (s.score == null ? '' : ' (' + fmt(s.score) + ')');
                        }).join(', ') : null};
                });
            } finally {
                PROG = previous.prog; curProg = previous.curProg; TOOLS = previous.tools;
                AI_SLOT = previous.ai; REAR_AI = previous.rear; RACE_COLS = previous.race;
            }
            var payload = {program:program, date:curDate, scope:curScope, line:curLine || null,
                registers:registers, charts:charts, parts:parts,
                totals:{total:report.total, good:report.cnt ? report.cnt.good : report.ok + report.okstar,
                    ng:report.cnt ? report.cnt.ng : report.ng, okstar:report.okstar},
                rows:rows.map(function (r) { return [r.t].concat(registers.map(function (k) { return r[k] ?? null; })); })};
            var res = await fetch(excelSelect.dataset.url, {method:'POST', headers:{
                'X-CSRF-TOKEN':document.querySelector('meta[name="csrf-token"]').content,
                'Accept':'application/json', 'Content-Type':'application/json'
            }, body:JSON.stringify(payload)});
            if (!res.ok) {
                var detail = await res.json().catch(function () { return {}; });
                throw new Error(detail.message || 'HTTP ' + res.status);
            }
            var a = document.createElement('a');
            a.href = URL.createObjectURL(await res.blob());
            a.download = 'Laporan_Kamera_' + (payload.line ? 'L' + payload.line + '_' : '') + 'PROG' + program + '_' + payload.date + '_' + payload.scope + '.xlsx';
            document.body.appendChild(a); a.click(); a.remove();
            setTimeout(function () { URL.revokeObjectURL(a.href); }, 1000);
            status.textContent = 'Excel PROG ' + program + ' siap.';
        } catch (error) {
            status.textContent = error.message;
        } finally {
            excelSelect.disabled = false;
            excelButton.disabled = false;
        }
    });

    var dates = document.getElementById('aktDates');
    var sel = document.createElement('select');
    sel.className = 'akt-date-select';
    sel.setAttribute('aria-label', 'Pilih data (file CSV)');
    sel.addEventListener('change', function () { onDataset(+sel.value); });
    dates.appendChild(sel);
    sel.style.display = 'none';      // grafik sudah gabungan semua file per tanggal, pilihan file tidak dipakai
    root.querySelectorAll('#aktCount .akt-chip').forEach(function (b) {
        b.addEventListener('click', function () {
            root.querySelectorAll('#aktCount .akt-chip').forEach(function (x) { x.classList.toggle('is-on', x === b); });
            curFilter = b.dataset.f; applyFilter();
        });
    });
    var to; window.addEventListener('resize', function () { clearTimeout(to); to = setTimeout(function () { redraw(curData); }, 150); });

    // filter atas
    if (fDate) {
        fDate.addEventListener('change', function () { onDate(fDate.value); });
        ['f-prev', 'f-next'].forEach(function (id) {
            var b = document.getElementById(id);
            if (b) b.addEventListener('click', function () { setTimeout(function () { onDate(fDate.value); }, 0); });
        });
    }
    document.querySelectorAll('#f-scope button').forEach(function (b) {
        b.addEventListener('click', function () { if (SCOPE_TXT[b.dataset.scope]) { curScope = b.dataset.scope; if (curDS >= 0) render(); } });
    });

    // ===== TAMBAHAN v16: titik NG, 2 model analisa, NG Ratio hari/minggu/bulan, urutan upper/lower =====

    // Batas resmi (isi setelah angka dari QC ada). Format: PROG -> kode register -> {lo, hi}
    // Contoh: {'38': {'W0016': {lo:100, hi:200}}}
    var LIMITS = {'38': {}, '44': {}};
    var NGC = '#ff3b3b';                       // warna titik NG (merah)
    var recapMode = 'day', rankKey = 'sig';

    var css = document.createElement('style');
    css.textContent =
        '.akt-ngdot{cursor:pointer}.akt-ngdot:hover circle:last-child{stroke:#fff;stroke-width:2}' +
        '.akt-x{background:var(--akt-card);border:1px solid var(--akt-line);border-radius:12px;padding:10px 14px;margin-bottom:12px}' +
        '.akt-x>summary{cursor:pointer;font-weight:800;font-size:15px}' +
        '.akt-x details>summary{cursor:pointer;padding:8px 10px;border-bottom:1px solid var(--akt-line);font-size:14px}' +
        '.akt-x .akt-p-wrap{max-height:360px;overflow:auto}' +
        '.akt-x tr[data-go]{cursor:pointer}.akt-x tr[data-go]:hover{background:#1a2430}';
    document.head.appendChild(css);

    var recapBox = document.createElement('details'), rankBox = document.createElement('details');
    recapBox.className = rankBox.className = 'akt-x';
    var head = root.querySelector('.akt-head');      // panel di atas judul "Grafik per Tool"
    head.parentNode.insertBefore(recapBox, head);
    head.parentNode.insertBefore(rankBox, head);

    function pct(n, t) { return t ? (n / t * 100).toFixed(2).replace('.', ',') + '%' : '–'; }
    function limitOf(code) { return (LIMITS[PROG] || {})[code] || null; }
    function chartName(ch) { return ch.tool + (ch.kind === 'pos' ? ' · ' + ch.label.replace('Position ', '') : ''); }

    // Status satu nilai ukur: pakai batas resmi kalau ada, kalau tidak hanya indikasi ±2σ
    function judge(ch, i) {
        var v = ch.st.vals[i], lim = limitOf(ch.code);
        if (v === null || v === undefined) return {v:null, bad:false, txt:'tidak ada data', cls:''};
        if (lim) {
            var out = v < lim.lo || v > lim.hi;
            return {v:v, bad:out, txt:out ? 'NG (di luar ' + fmt(lim.lo) + '–' + fmt(lim.hi) + ')' : 'OK', cls:out ? 'is-far' : 'is-ok'};
        }
        var z = ch.st.sd ? (v - ch.st.mean) / ch.st.sd : 0, far = Math.abs(z) > 2;
        return {v:v, bad:far, txt:far ? (z > 0 ? '▲ menyimpang atas' : '▼ menyimpang bawah') : 'normal', cls:far ? 'is-far' : 'is-ok'};
    }
    function measureCharts() {
        return rendered.filter(function (r) { return !r.ch.fail && r.ch.kind !== 'det' && !RACE_RE.test(r.ch.tool); });
    }
    function measurementIndex(ch, i) {
        if (ch.st.vals[i] != null || !DATA[i]) return i;
        var time = tkey(DATA[i]);
        var match = DATA.findIndex(function (row, j) { return ch.st.vals[j] != null && tkey(row) === time; });
        return match < 0 ? i : match;
    }
    function ngTarget(e, tool) {
        var named = ngChart(tool) || e.sides.map(function (s) { return ngChart(s.tool); }).find(Boolean);
        if (named) return named;
        var candidates = measureCharts().map(function (r) {
            var value = judge(r.ch, measurementIndex(r.ch, e.i));
            var z = r.st.sd && value.v !== null ? Math.abs(value.v - r.st.mean) / r.st.sd : 0;
            return {chart:r, value:value, rank:value.bad ? (limitOf(r.ch.code) ? 1000 : 10) + z : 0};
        }).filter(function (entry) { return entry.value.v !== null; });
        candidates.sort(function (a, b) { return b.rank - a.rank; });
        return (candidates[0]?.rank ? candidates[0] :
            candidates.find(function (entry) { return entry.chart.ch.code === 'W0094'; }) || candidates[0])?.chart;
    }

    // ===== Klik titik NG: langsung tampil datumnya =====
    // Klik baris datum di panel Part NG -> lompat ke grafiknya + titik berdenyut di jam part NG
    function jumpToDatum(code, i) {
        var r = rendered.filter(function (x) { return x.ch.code === code && !x.ch.fail; })[0];
        if (!r) return;
        closePanel();
        tip.hidden = true;
        if (r.svg.closest('.akt-tool').style.display === 'none') {
            var all = root.querySelector('#aktCount .akt-chip[data-f="all"]'); if (all) all.click();
        }
        var box = r.svg.closest('.akt-chart');
        box.scrollIntoView({behavior:'smooth', block:'center'});
        box.classList.add('akt-flash');
        i = measurementIndex(r.ch, i);
        var vals = r.st.vals, v = vals[i], marker = null;
        var ok = vals.filter(function (x) { return x !== null; });
        if (v !== null && v !== undefined && ok.length) {
            var W = r.svg.clientWidth || 300, H = 170, L = 44, R = 6, T = 8, B = 20, n = vals.length;
            var lo = Math.min.apply(null, ok), hi = Math.max.apply(null, ok);
            if (lo === hi) { lo -= 1; hi += 1; }
            var pad = (hi - lo) * 0.08; lo -= pad; hi += pad;
            var cx = L + (n <= 1 ? 0 : i * (W - L - R) / (n - 1));
            var cy = T + (hi - v) * (H - T - B) / (hi - lo);
            marker = el('g', {class:'akt-pulse'}, r.svg);
            el('circle', {cx:cx, cy:cy, r:9, fill:'transparent'}, marker);
            el('circle', {cx:cx, cy:cy, r:5, fill:NGC}, marker);
            var zs = r.svg.closest('.akt-zs');
            if (zs && zs.scrollWidth > zs.clientWidth + 2) zs.scrollLeft = cx - zs.clientWidth / 2;
        }
        setTimeout(function () {
            box.classList.remove('akt-flash');
            if (marker && marker.parentNode) marker.parentNode.removeChild(marker);
        }, 4500);
    }

    function openNgPart(e) {
        var i = e.i, failed = e.sides.map(function (s) { return s.tool; });
        var related = {};
        failed.forEach(function (t) { related[t] = 1; (DATUM[t] || []).forEach(function (d) { related[d] = 1; }); });
        var all = measureCharts();
        var target = ngTarget(e);
        var assessment = function (r) { return judge(r.ch, measurementIndex(r.ch, i)); };
        var rows = all.filter(function (r) { return r === target || related[r.ch.tool] || assessment(r).bad; });
        var nBad = all.filter(function (r) { return assessment(r).bad; }).length;
        var official = all.some(function (r) { return limitOf(r.ch.code); });
        var h = '<div class="akt-p-head"><div><h3 class="akt-p-title" id="aktPTitle">Part NG · jam ' + esc(jam(DATA[i].t)) + '</h3>' +
            '<div class="akt-p-sub">SET ' + (e.set || '–') + ' · PROG ' + esc(PROG) + '</div></div>' +
            '<button type="button" class="akt-p-close" aria-label="Tutup">✕</button></div>' +
            '<div class="akt-p-label">Model 1 · AI Classification</div><div class="akt-p-main">' +
            e.sides.map(function (s) {
                return s.tool === 'Not Good'
                    ? '<div><b>Kamera · No Good</b>: counter NG bertambah. Penyebab belum terkonfirmasi.' +
                        (target ? ' Grafik untuk ditinjau: <b>' + esc(chartName(target.ch)) + ' (' + esc(target.ch.code) + ')</b>.' : '') + '</div>'
                    : '<div><b>' + esc(s.side + ' · ' + s.tool) + '</b>: NG, skor AI ' + fmt(s.score) + '</div>';
            }).join('') + '</div>' +
            '<div class="akt-p-label">Model 2 · Pengukuran part</div><div class="akt-p-note">' +
            (nBad ? nBad + ' datum ' + (official ? 'di luar batas / menyimpang' : 'menyimpang dari rata-rata ± 2σ') : 'Tidak ada datum yang menyimpang di jam ini') +
            (official ? '' : '. Batas resmi belum diisi, jadi ini indikasi, bukan keputusan NG.') + '</div>' +
            '<div class="akt-p-wrap"><table class="akt-p-table"><thead><tr><th>Datum</th><th class="r">Nilai</th><th class="r">Rata-rata</th><th>Status</th></tr></thead><tbody>' +
            rows.map(function (r) {
                var j = assessment(r);
                return '<tr data-code="' + r.ch.code + '" tabindex="0" style="cursor:pointer" title="Klik untuk lompat ke grafik"><td>' + esc(chartName(r.ch)) + ' <small>' + r.ch.code + '</small></td><td class="r">' + fmt(j.v) +
                    '</td><td class="r">' + fmt(r.st.mean) + '</td><td class="' + j.cls + '">' + j.txt + '</td></tr>';
            }).join('') + '</tbody></table></div>';
        panel.innerHTML = h; panel.hidden = false; back.hidden = false;
        panel.querySelector('.akt-p-close').addEventListener('click', closePanel);
        panel.querySelectorAll('tr[data-code]').forEach(function (tr) {
            var go = function () { jumpToDatum(tr.getAttribute('data-code'), e.i); };
            tr.addEventListener('click', go);
            tr.addEventListener('keydown', function (k) { if (k.key === 'Enter') go(); });
        });
    }

    // ===== Klik garis merah putus-putus: lompat ke grafik tool yang NG + jelaskan dengan bahasa sederhana =====
    var jumpBox = document.createElement('div');
    jumpBox.className = 'akt-jump'; jumpBox.hidden = true; jumpBox.setAttribute('role', 'status');
    document.body.appendChild(jumpBox);
    var jumpTimer;
    function hideJump() { jumpBox.hidden = true; clearTimeout(jumpTimer); }
    document.addEventListener('keydown', function (k) { if (k.key === 'Escape' && !jumpBox.hidden) hideJump(); });
    function goToNg(e, tool) {
        tip.hidden = true;
        var r = ngTarget(e, tool);
        if (!r) { openNgPart(e); return; }
        if (r) {
            if (r.svg.closest('.akt-tool').style.display === 'none') {
                var all = root.querySelector('#aktCount .akt-chip[data-f="all"]'); if (all) all.click();
            }
            var box = r.svg.closest('.akt-chart');
            box.scrollIntoView({behavior:'smooth', block:'center'});
            var dot = r.svg.querySelector('.akt-ngdot[data-i="' + e.i + '"]');
            var zs = r.svg.closest('.akt-zs');             // kalau grafik sedang di-zoom, geser ke titik NG
            if (dot && zs && zs.scrollWidth > zs.clientWidth + 2) {
                zs.scrollLeft = (+dot.querySelector('circle').getAttribute('cx')) - zs.clientWidth / 2;
            }
            box.classList.add('akt-flash');
            if (dot) { dot.classList.add('akt-pulse'); dot.focus({preventScroll:true}); }
            setTimeout(function () { box.classList.remove('akt-flash'); if (dot) dot.classList.remove('akt-pulse'); }, 4500);
        }
        return;
    }
    jumpBox.addEventListener('click', function (ev) {
        var b = ev.target.closest ? ev.target.closest('[data-j]') : null; if (!b) return;
        var a = b.getAttribute('data-j');
        if (a === 'x') hideJump();
        else if (a === 'go') goToNg(jumpBox._e, b.getAttribute('data-tool'));
        else if (a === 'an') { hideJump(); openNgPart(jumpBox._e); }
    });
    function showNgLineTip(ev, e) {
        tip.innerHTML = '<b>Part NG · ' + esc(jam(DATA[e.i].t)) + '</b><br>' +
            e.sides.map(function (s) { return esc(s.side + ' · ' + s.tool) + ' NG'; }).join('<br>') +
            '<br><u>' + (e.sides.some(function (s) { return ngChart(s.tool); })
                ? 'Klik untuk lompat ke tool NG'
                : 'Klik untuk membuka grafik yang bisa ditinjau') + '</u>';
        tip.hidden = false;
        var tx = ev.clientX + 14, ty = ev.clientY + 14;
        if (tx + tip.offsetWidth > window.innerWidth - 8) tx = ev.clientX - tip.offsetWidth - 14;
        tip.style.left = tx + 'px'; tip.style.top = ty + 'px';
    }

    // ===== Titik NG (merah) di grafik AI milik tool yang menilai part NG =====
    var drawBase = draw;
    draw = function (svg, data, st, ch) {
        drawBase(svg, data, st, ch);
        if (SUM && SUM.s && SUM.s.list && SUM.s.list.length) {       // area klik di garis merah putus-putus
            var cw = svg.clientWidth || 300, cn = st.vals.length;
            SUM.s.list.forEach(function (e) {
                if (e.i >= cn) return;
                var xx = 44 + (cn <= 1 ? 0 : e.i * (cw - 44 - 6) / (cn - 1));
                var ln = el('line', {class:'akt-ngline', 'data-i':e.i, x1:xx, x2:xx, y1:8, y2:150}, svg);
                ln.addEventListener('mousemove', function (ev) { showNgLineTip(ev, e); });
                ln.addEventListener('mouseleave', function () { tip.hidden = true; });
                ln.addEventListener('click', function () { goToNg(e); });
                var marker = el('g', {class:'akt-ng-marker', 'data-i':e.i, tabindex:0, role:'button',
                    'aria-label':'No Good jam ' + jam(data[e.i].t)}, svg);
                var mx = Math.max(64, Math.min(cw - 27, xx));
                el('rect', {x:mx - 23, y:4, width:46, height:15, rx:4, fill:'#a42432'}, marker);
                el('text', {x:mx, y:14.5, 'text-anchor':'middle', style:'fill:#fff;font-size:8px;font-weight:900'}, marker).textContent = 'No Good';
                marker.style.cursor = 'pointer';
                var activate = function () {
                    if (ngTarget(e)?.ch === ch) openNgPart(e);
                    else goToNg(e);
                };
                marker.addEventListener('click', activate);
                marker.addEventListener('keydown', function (event) {
                    if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); activate(); }
                });
            });
        }
        if (!SUM || !SUM.s || LAYOUT !== 'duo') return;
        var ok = st.vals.filter(function (v) { return v !== null; });
        var W = svg.clientWidth || 300, H = 170, L = 44, R = 6, T = 8, B = 20;
        var lo = ok.length ? Math.min.apply(null, ok) : 0, hi = ok.length ? Math.max.apply(null, ok) : 1;
        if (ch.kind === 'det') { lo = 0; hi = 1; } else if (lo === hi) { lo -= 1; hi += 1; }
        var pad = (hi - lo) * 0.08; lo -= pad; hi += pad;
        var n = st.vals.length;
        SUM.s.list.forEach(function (e) {
            if (e.i >= n) return;
            var i = measurementIndex(ch, e.i), v = st.vals[i];
            if (v == null) return;
            var cx = L + (n <= 1 ? 0 : i * (W - L - R) / (n - 1));
            var cy = T + (hi - v) * (H - T - B) / (hi - lo);
            var g = el('g', {class:'akt-ngdot', 'data-i':e.i, tabindex:0, role:'button', 'aria-label':'Part NG jam ' + data[e.i].t}, svg);
            el('title', {}, g).textContent = 'NG · ' + jam(data[e.i].t) + ' · klik untuk lihat datum';
            el('circle', {cx:cx, cy:cy, r:9, fill:'transparent'}, g);
            el('circle', {cx:cx, cy:cy, r:4.5, fill:NGC, stroke:'#111820', 'stroke-width':1}, g);
            g.addEventListener('click', function () { tip.hidden = true; openNgPart(e); });
            g.addEventListener('keydown', function (k) { if (k.key === 'Enter' || k.key === ' ') { k.preventDefault(); openNgPart(e); } });
        });
    };

    // ===== NG Ratio per hari / minggu / bulan =====
    function allRows(prog, layout) {   // gabungan semua file untuk PROG yang dipilih, baris kembar dibuang
        var seen = {}, out = [], want = curScope === 'shift1' ? 1 : curScope === 'shift2' ? 2 : 0;
        STORE.forEach(function (s, i) {
            if (!s || !s.rows || !inLine(i) || s.layout !== (layout || 'duo') || progOf(i) !== (prog || curProg)) return;
            var mine = {};                       // baris kembar hanya dibuang antar file, bukan di dalam satu file
            s.rows.forEach(function (r) {
                if (!r._d || (want && r._s !== want)) return;
                var k = hasLog5(r) && !hasLog4(r)
                    ? [r._d, tkey(r), r.W0096, r.W0098, r.W009A].join('|')
                    : [r._d, tkey(r), r.W0016, r.W0018, r.W0050, r.W0068].join('|');
                if (!seen[k]) { mine[k] = 1; out.push(r); }
            });
            Object.assign(seen, mine);
        });
        return out;
    }
    function periodKey(d, mode) {
        if (mode === 'month') return d.slice(0, 7);
        if (mode === 'day') return d;
        var t = new Date(d + 'T00:00:00Z');
        t.setUTCDate(t.getUTCDate() - (t.getUTCDay() + 6) % 7);     // mundur ke hari Senin
        return t.toISOString().slice(0, 10);
    }
    function groupBy(rows, mode) {
        var g = {};
        rows.forEach(function (r) { var k = periodKey(r._d, mode); (g[k] = g[k] || []).push(r); });
        return g;
    }
    function ratioLine(label, rows) {
        var s = summarize(rows);
        return '<b>' + esc(label) + '</b> · ' + NUM(s.total) + ' part · NG ' + NUM(s.ng) + ' · <b style="color:' + NGC + '">NG Ratio ' + pct(s.ng, s.total) +
            '</b> · FRONT ' + pct(s.ngFront, s.total) + ' · REAR ' + pct(s.ngRear, s.total);
    }
    function recap() {
        var rows = allRows(), g = groupBy(rows, recapMode), keys = Object.keys(g).sort().reverse();
        var h = '<summary>NG Ratio per hari / minggu / bulan · PROG ' + esc(curProg) + '</summary><div class="akt-filter" style="margin:10px 0">' +
            [['day', 'Harian'], ['week', 'Mingguan'], ['month', 'Bulanan']].map(function (m) {
                return '<button type="button" class="akt-chip' + (recapMode === m[0] ? ' is-on' : '') + '" data-m="' + m[0] + '">' + m[1] + '</button>';
            }).join('') + '</div><div class="akt-p-sub">' + esc(SCOPE_TXT[curScope] || '') + (recapMode === 'day' ? '' : ' · klik baris untuk membuka per hari') + '</div>';
        if (!rows.length) h += '<div class="akt-p-note">Belum ada data.</div>';
        keys.forEach(function (k) {
            if (recapMode === 'day') { h += '<div style="padding:8px 10px;border-bottom:1px solid var(--akt-line);font-size:14px">' + ratioLine(dayLabel(k), g[k]) + '</div>'; return; }
            var days = groupBy(g[k], 'day'), n = Object.keys(days).length;
            var label = (recapMode === 'week' ? 'Minggu mulai ' + dayLabel(k) : 'Bulan ' + k) + ' (' + n + ' hari data)';
            h += '<details><summary>' + ratioLine(label, g[k]) + '</summary>' + Object.keys(days).sort().map(function (d) {
                return '<div style="padding:6px 26px;font-size:13px">' + ratioLine(dayLabel(d), days[d]) + '</div>';
            }).join('') + '</details>';
        });
        recapBox.innerHTML = h;
    }
    recapBox.addEventListener('click', function (e) {
        var m = e.target.getAttribute && e.target.getAttribute('data-m');
        if (m) { recapMode = m; recap(); }
    });

    // ===== Urutan grafik: upper tertinggi / lower terbawah =====
    function rank() {
        var ng = (SUM && SUM.s && LAYOUT === 'duo') ? SUM.s.list : [];
        var rows = measureCharts().map(function (r) {
            var v = r.st.vals.filter(function (x) { return x !== null; });
            if (!v.length) return null;
            var max = Math.max.apply(null, v), min = Math.min.apply(null, v), sd = r.st.sd;
            var up = sd ? (max - r.st.mean) / sd : 0, down = sd ? (r.st.mean - min) / sd : 0;
            return {r:r, max:max, min:min, up:up, down:down, sig:Math.max(up, down),
                    ng:ng.filter(function (e) { return judge(r.ch, e.i).bad; }).length};
        }).filter(Boolean);
        rows.sort(function (a, b) { return b[rankKey] - a[rankKey]; });
        var f1 = function (n) { return n.toFixed(1).replace('.', ',') + 'σ'; };
        rankBox.innerHTML = '<summary>Urutan grafik: upper tertinggi dan lower terbawah</summary><div class="akt-filter" style="margin:10px 0">' +
            [['sig', 'Paling jauh'], ['up', 'Upper tertinggi'], ['down', 'Lower terbawah'], ['ng', 'Paling sering saat NG']].map(function (m) {
                return '<button type="button" class="akt-chip' + (rankKey === m[0] ? ' is-on' : '') + '" data-k="' + m[0] + '">' + m[1] + '</button>';
            }).join('') + '</div><div class="akt-p-sub">Jarak dihitung dalam σ supaya grafik dengan skala berbeda bisa dibandingkan. Klik baris untuk ke grafiknya.</div>' +
            '<div class="akt-p-wrap"><table class="akt-p-table"><thead><tr><th>Grafik</th><th class="r">Max</th><th class="r">Min</th><th class="r">Upper</th><th class="r">Lower</th><th class="r">Menyimpang saat NG</th></tr></thead><tbody>' +
            rows.map(function (x) {
                return '<tr data-go="' + x.r.ch.code + '"><td>' + esc(chartName(x.r.ch)) + ' <small>' + x.r.ch.code + '</small></td><td class="r">' + fmt(x.max) +
                    '</td><td class="r">' + fmt(x.min) + '</td><td class="r">+' + f1(x.up) + '</td><td class="r">−' + f1(x.down) + '</td><td class="r">' + x.ng + ' / ' + ng.length + '</td></tr>';
            }).join('') + '</tbody></table></div>';
    }
    rankBox.addEventListener('click', function (e) {
        var k = e.target.getAttribute && e.target.getAttribute('data-k');
        if (k) { rankKey = k; rank(); return; }
        var tr = e.target.closest ? e.target.closest('tr[data-go]') : null;
        if (!tr) return;
        rendered.some(function (r) {
            if (r.ch.code !== tr.getAttribute('data-go')) return false;
            if (r.svg.closest('.akt-tool').style.display === 'none') root.querySelector('#aktCount .akt-chip[data-f="all"]').click();
            var box = r.svg.closest('.akt-chart');
            box.scrollIntoView({behavior:'smooth', block:'center'});
            box.classList.add('akt-flash');
            setTimeout(function () { box.classList.remove('akt-flash'); }, 3000);
            return true;
        });
    });

    var renderBase = render;
    render = function () {
        renderBase();
        recap();
        rank();
    };

    // ===== UPLOAD CSV: dikonversi ke 32-bit saat disimpan, diproses satu per satu, lalu DISIMPAN di server (public/data + datasets.json) =====
    var UQ = [], upBusy = false, upId = 0, upSkipped = 0, upReady = false;
    var upSum = document.getElementById('aktUpSum'), upDrop = document.getElementById('aktUpDrop');
    var upFiles = document.getElementById('aktUpFiles'), upDir = document.getElementById('aktUpDir');
    var URL_LIST = ROOT_EL.getAttribute('data-list'), CSRF = ROOT_EL.getAttribute('data-csrf');
    function upTick(ms) { return new Promise(function (r) { setTimeout(r, ms || 30); }); }
    // daftar file yang sudah tersimpan di server → masuk DATASETS (muncul di dropdown)
    function fetchManifest() {
        return fetch(URL_LIST, {cache:'no-store', credentials:'same-origin', headers:{'Accept':'application/json'}}).then(function (res) {
            return res.ok ? res.json() : [];
        }).then(function (rows) {
            (Array.isArray(rows) ? rows : []).forEach(function (m) {
                var p = String(m.prog);
                if (!m.csv || DATASETS.some(function (d) { return d.csv === m.csv && d.prog === p; })) return;
                var line = String(m.line ?? '');
                DATASETS.push({label:m.label || m.csv, csv:m.csv, prog:p, line:/^[1-4]$/.test(line) ? line : '', saved:true});
            });
        }).catch(function () {});
    }
    function serverCall(method, body) {
        var h = {'X-CSRF-TOKEN':CSRF, 'Accept':'application/json'}, o = {method:method, headers:h, credentials:'same-origin'};
        if (body instanceof FormData) o.body = body; else if (body) { h['Content-Type'] = 'application/json'; o.body = JSON.stringify(body); }
        return fetch(URL_LIST, o).then(function (res) {
            return res.text().then(function (t) {
                var j = null; try { j = JSON.parse(t); } catch (e) {}
                if (!res.ok) {
                    var m = j && (j.message || (j.errors && (function () { var k = Object.keys(j.errors)[0]; return k && j.errors[k][0]; })())) || ('HTTP ' + res.status);
                    if (res.status === 404) m = 'route upload belum dipasang di server (HTTP 404)';
                    if (res.status === 419) m = 'sesi / CSRF kedaluwarsa, muat ulang halaman (HTTP 419)';
                    if (res.status === 413) m = 'file terlalu besar untuk server (HTTP 413), naikkan upload_max_filesize / post_max_size';
                    throw new Error(m);
                }
                return j;
            });
        });
    }
    function upShow(r) {   // tampilkan data file yang baru selesai di grafik
        curProg = r.p;
        curDate = Object.keys(r.dates).sort().reverse()[0];
        selectLine(DATASETS[r.idx].line);
    }
    var BLN = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    function shortDate(iso) { var q = iso.split('-'); return (+q[2]) + ' ' + BLN[+q[1] - 1] + ' ' + q[0]; }
    async function upProcess(it) {
        var text = await it.file.text();
        var raw = parseCSV(text), ps = [], seen = {};
        if (!raw.length) throw new Error('file kosong atau tidak punya baris data');
        if (!raw.length || !Object.keys(raw[0]).some(isW)) throw new Error('kolom W-register (W0016, dst) tidak ditemukan');
        raw.forEach(function (r) {
            var v = pick(r, ['progno', 'prog', 'program', 'noprogram', 'programno']);
            if (v === undefined || v === null || v === '') return;
            var p = isNaN(parseFloat(v)) ? String(v).trim() : String(parseFloat(v));
            if (!seen[p]) { seen[p] = 1; ps.push(p); }
        });
        var noProg = !ps.length; if (noProg) ps = [curProg];
        var plan = ps.map(function (p) {
            var rows = normalize(raw, p);
            if (!rows.length) throw new Error('tidak ada baris data untuk PROG NO ' + p);
            annotate(rows, {});
            var dts = {}, cal = {};
            rows.forEach(function (r) {
                if (r._d) dts[r._d] = (dts[r._d] || 0) + 1;
                var m = /(\d{4})[\/-](\d{1,2})[\/-](\d{1,2})/.exec(r.t);
                if (m) cal[m[1] + '-' + ('0' + m[2]).slice(-2) + '-' + ('0' + m[3]).slice(-2)] = 1;
            });
            if (!Object.keys(dts).length) throw new Error('kolom tanggal (DATE) tidak ditemukan');
            var ck = Object.keys(cal).sort(); if (!ck.length) ck = Object.keys(dts).sort();
            return {p:p, rows:rows, dts:dts, ck:ck};
        });
        var allD = {}, allC = {};
        plan.forEach(function (pl) {
            Object.keys(pl.dts).forEach(function (d) { allD[d] = (allD[d] || 0) + pl.dts[d]; });
            pl.ck.forEach(function (c) { allC[c] = 1; });
        });
        var cks = Object.keys(allC).sort();
        // nama baru otomatis dari no program + tanggal isi CSV
        var registers = Object.keys(raw[0]).filter(isW);
        var split = registers.some(function (k) { return k.toUpperCase() === 'W0094'; })
            ? (registers.some(function (k) { return wNum(k) < 0x94; }) ? '_log4-5' : '_log5')
            : '_log4';
        var out = 'PROG' + ps.join('-') + '_' + cks[0] + (cks.length > 1 ? '_' + cks[cks.length - 1] : '') + split + '_32bit.csv';
        plan.forEach(function (pl) {   // nama di dropdown, mis. "1 Des 2026 (38)"
            var base = (pl.ck.length === 1 ? shortDate(pl.ck[0]) : shortDate(pl.ck[0]) + ' – ' + shortDate(pl.ck[pl.ck.length - 1])) + ' (' + pl.p + ')';
            var label = base, k = 1;
            while (DATASETS.some(function (d) { return !(d.csv === out && d.prog === pl.p) && d.label === label; })) label = base + ' · ' + (++k);
            pl.label = label;
        });
        // simpan ke server (file 32 bit + daftar dropdown)
        it.status = 'menyimpan'; upRender(); await upTick();
        var fd = new FormData();
        fd.append('file', new Blob([text], {type:'text/csv;charset=utf-8'}), out);
        fd.append('meta', JSON.stringify(plan.map(function (pl) { return {prog:pl.p, label:pl.label}; })));
        fd.append('versioned', '1');
        fd.append('line', it.line);
        var saved = await serverCall('POST', fd);
        out = saved.csv;
        // Isi file yang identik memakai nama yang sama, file baru tetap tersimpan.
        for (var i = DATASETS.length - 1; i >= 0; i--) {
            if (DATASETS[i].csv === out) { DATASETS.splice(i, 1); STORE.splice(i, 1); }
        }
        var last = null;
        plan.forEach(function (pl) {
            pl.rows.forEach(function (r) { r._source = out; });
            var idx = DATASETS.push({label:pl.label, csv:out, prog:pl.p, line:it.line, _src:out, saved:true}) - 1;
            STORE[idx] = {rows:pl.rows, dates:pl.dts, layout:detectLayout(pl.rows)};
            last = {idx:idx, p:pl.p, dates:pl.dts};
        });
        it.out = out;
        it.info = NUM(raw.length) + ' baris · PROG ' + ps.join('/') + (noProg ? ' (file tanpa kolom PROG, memakai PROG terpilih)' : '') + ' · ' +
            (saved.changed ? NUM(saved.changed) + ' nilai register dikonversi ke 32-bit (contoh ' + saved.sample + ')' : 'tidak ada nilai register yang perlu dikonversi');
        it.info2 = 'Disimpan sebagai ' + out + ' · Dropdown: ' + plan.map(function (pl) { return pl.label; }).join(', ') + ' · Tanggal produksi: ' +
            Object.keys(allD).sort().map(function (d) { return dayLabel(d) + ' (' + NUM(allD[d]) + ' part)'; }).join(', ');
        upShow(last);
    }
    async function upRun() {
        if (upBusy) return; upBusy = true;
        try {
            while (!upReady) await upTick(200);
            for (;;) {   // satu file selesai dulu, baru file berikutnya
                await upPair();      // gabungkan file log berpasangan yang baru masuk
                var it = UQ.filter(function (x) { return x.status === 'menunggu'; })[0]; if (!it) break;
                it.status = 'mengubah'; upRender(); await upTick();
                try { await upProcess(it); it.status = 'selesai'; } catch (e) { it.status = 'gagal'; it.msg = e.message || String(e); }
                upRender(); await upTick();
            }
        } finally { upBusy = false; upRender(); }
    }
    function upRender() {
        var saved = {}, order = [];
        DATASETS.forEach(function (d, i) { if (!d.saved || !inLine(i)) return; if (!saved[d.csv]) { saved[d.csv] = []; order.push(d.csv); } saved[d.csv].push(d.label); });
        if (!UQ.length && !upSkipped && !order.length) { upSum.innerHTML = '<div class="akt-up-ph">Setelah file dipilih, di sini tampil status tiap file: menunggu, mengubah ke 32 bit, menyimpan, selesai, atau gagal. File yang sudah tersimpan juga terdaftar di sini.</div>'; return; }
        var n = {menunggu:0, mengubah:0, menyimpan:0, selesai:0, gagal:0};
        UQ.forEach(function (x) { n[x.status]++; });
        var lab = {menunggu:'Menunggu', mengubah:'Mengubah ke 32 bit…', menyimpan:'Menyimpan…', selesai:'Selesai', gagal:'Gagal'}, h = '';
        if (UQ.length) {
            h += '<div class="akt-up-stat"><b>' + UQ.length + '</b> file · ' + n.selesai + ' selesai · ' + (n.mengubah + n.menyimpan) + ' diproses · ' + n.menunggu + ' menunggu · ' + n.gagal + ' gagal' +
                (upSkipped ? ' · ' + upSkipped + ' dilewati (bukan .csv/.txt)' : '') + '</div><div class="akt-up-list">';
            UQ.forEach(function (x) {
                h += '<div class="akt-up-it"><span class="akt-up-bd s-' + x.status + '">' + lab[x.status] + '</span><b>' + esc(x.name) + '</b><small>Line ' + esc(x.line) + '</small>' +
                    (x.pre ? '<small>' + esc(x.pre) + '</small>' : '') +
                    (x.warn && x.warn.length ? x.warn.map(function (w) { return '<small style="color:#fbbf24">⚠ ' + esc(w) + '</small>'; }).join('') : '') +
                    (x.status === 'selesai' ? '<small>' + esc(x.info) + '</small><small>' + esc(x.info2) + '</small>' : '') +
                    (x.status === 'gagal' ? '<small>' + esc(x.msg) + '</small><button type="button" data-retry="' + x.id + '">Ulangi</button>' : '') +
                    (x.status === 'selesai' || x.status === 'gagal' ? '<button type="button" data-hide="' + x.id + '" style="color:#8b98a5">Sembunyikan</button>' : '') + '</div>';
            });
            h += '</div>';
        }
        if (order.length) {
            h += '<div class="akt-up-sec">Tersimpan di server · ' + order.length + ' file</div><div class="akt-up-list">';
            order.forEach(function (c) {
                h += '<div class="akt-up-it"><b>' + esc(c) + '</b><small>' + esc(saved[c].join(', ')) + '</small>' +
                    '<a href="' + esc(BASE + '/' + c) + '" download>⬇ Unduh</a>' +
                    (upBusy ? '' : '<button type="button" data-delsrv="' + esc(c) + '" style="color:#ff6b6b">Hapus</button>') + '</div>';
            });
            h += '</div>';
        }
        upSum.innerHTML = h;
    }
    function afterRemove(cur) {   // pilih ulang data yang tampil setelah ada file dihapus
        curDS = DATASETS.indexOf(cur);
        calcDates();
        var keys = Object.keys(ALL_DATES).sort().reverse();
        if (!keys.length) { selectLine(curLine); return; }
        onDate(ALL_DATES[curDate] ? curDate : keys[0]);
    }
    async function upDeleteSaved(csv) {
        if (!confirm('Hapus ' + csv + ' dari server? Grafik dari file ini ikut hilang.')) return;
        try { await serverCall('DELETE', {csv:csv}); } catch (e) { alert('Gagal menghapus: ' + (e.message || e)); return; }
        var cur = DATASETS[curDS];
        for (var i = DATASETS.length - 1; i >= 0; i--) { if (DATASETS[i].saved && DATASETS[i].csv === csv) { DATASETS.splice(i, 1); STORE.splice(i, 1); } }
        upRender(); afterRemove(cur);
    }
    var uploadDialog = document.getElementById('aktUploadLineDialog');
    var uploadLine = document.getElementById('aktUploadLine'), pendingUpload = null, uploadBatch = 0;
    var uploadContinue = document.getElementById('aktUploadLineContinue');
    function askUploadLine(pending, label) {
        if (uploadDialog.open) return;
        pendingUpload = pending;
        uploadContinue.textContent = label;
        uploadLine.value = '';
        uploadDialog.returnValue = '';
        uploadDialog.showModal();
    }
    function queueUpload(files, fromFolder, line) {
        var batch = ++uploadBatch;
        files.forEach(function (f) {
            UQ.push({id:++upId, file:f, name:f.webkitRelativePath || f.name, line:line, batch:batch,
                fromFolder:fromFolder || Boolean(f.webkitRelativePath), status:'menunggu'});
        });
        upRender(); upRun();
    }
    function upAdd(files, fromFolder = false, line = '') {
        if (uploadDialog.open) return;
        var accepted = Array.from(files).filter(function (f) { return /\.(csv|txt)$/i.test(f.name); });
        upSkipped += files.length - accepted.length;
        if (!accepted.length) { upRender(); return; }
        if (line) queueUpload(accepted, fromFolder, line);
        else askUploadLine({files:accepted, fromFolder:fromFolder}, 'Mulai upload');
    }
    uploadDialog.querySelector('form').addEventListener('submit', function (event) {
        if (event.submitter?.value !== 'upload' || !pendingUpload?.input) return;
        event.preventDefault();
        var input = pendingUpload.input;
        input.dataset.line = uploadLine.value;
        pendingUpload = null;
        uploadDialog.close();
        input.click();
    });
    uploadDialog.addEventListener('close', function () {
        var pending = pendingUpload;
        pendingUpload = null;
        if (!pending || uploadDialog.returnValue !== 'upload' || !/^[1-4]$/.test(uploadLine.value)) return;
        queueUpload(pending.files, pending.fromFolder, uploadLine.value);
    });
    function upEntryFiles(entry, out) {   // telusuri folder yang di-drop
        return new Promise(function (res) {
            if (entry.isFile) { entry.file(function (f) { out.push(f); res(); }, res); return; }
            var rd = entry.createReader(), all = [];
            (function more() {
                rd.readEntries(function (es) {
                    if (es.length) { all = all.concat([].slice.call(es)); more(); }
                    else Promise.all(all.map(function (e2) { return upEntryFiles(e2, out); })).then(res);
                }, res);
            })();
        });
    }
    document.getElementById('aktUpFileBtn').addEventListener('click', function () { askUploadLine({input:upFiles}, 'Lanjut pilih file'); });
    document.getElementById('aktUpDirBtn').addEventListener('click', function () { askUploadLine({input:upDir}, 'Lanjut pilih folder'); });
    [upFiles, upDir].forEach(function (inp) {
        inp.addEventListener('change', function () {
            upAdd(inp.files, inp === upDir, inp.dataset.line);
            inp.value = '';
            delete inp.dataset.line;
        });
    });
    ['dragenter', 'dragover'].forEach(function (ev) { upDrop.addEventListener(ev, function (e) { e.preventDefault(); upDrop.classList.add('is-over'); }); });
    ['dragleave', 'drop'].forEach(function (ev) { upDrop.addEventListener(ev, function (e) { e.preventDefault(); upDrop.classList.remove('is-over'); }); });
    upDrop.addEventListener('drop', function (e) {
        var items = e.dataTransfer && e.dataTransfer.items, ents = [];
        if (items && items.length && items[0].webkitGetAsEntry) {
            for (var i = 0; i < items.length; i++) { var en = items[i].webkitGetAsEntry(); if (en) ents.push(en); }
            var out = []; Promise.all(ents.map(function (en) { return upEntryFiles(en, out); })).then(function () {
                upAdd(out, ents.some(function (en) { return en.isDirectory; }));
            });
        } else if (e.dataTransfer) upAdd(e.dataTransfer.files);
    });
    upSum.addEventListener('click', function (e) {
        var g = function (a) { return e.target.getAttribute && e.target.getAttribute(a); };
        var r = g('data-retry');
        if (r) { UQ.forEach(function (x) { if (x.id === +r) { x.status = 'menunggu'; x.msg = ''; } }); upRender(); upRun(); return; }
        var hd = g('data-hide');
        if (hd) { UQ = UQ.filter(function (x) { return x.id !== +hd; }); upRender(); return; }
        var ds = g('data-delsrv');
        if (ds) upDeleteSaved(ds);
    });
    upRender();

    // ===== GABUNG OTOMATIS: file log berpasangan (mis. log027 + log000) disambung ke samping =====
    // PAIR-BEGIN
    var PAIR_MIN_ROWS = 5, PAIR_MIN_MIN = 5;     // rentang kosong dilaporkan kalau >= 5 baris atau >= 5 menit
    var PAIR_ROLES = {date:['date','tanggal','tgl'], time:['time','jam','waktu','timestamp'], prog:['progno','prog','program','noprogram','programno']};
    function roleOfCol(c) { var k = key(c); for (var r in PAIR_ROLES) { if (PAIR_ROLES[r].indexOf(k) >= 0) return r; } return null; }
    function rowKey(o) {
        var p = String(pick(o, PAIR_ROLES.prog) || '').trim(); if (p !== '' && !isNaN(parseFloat(p))) p = String(parseFloat(p));
        return [String(pick(o, PAIR_ROLES.date) || '').trim(), String(pick(o, PAIR_ROLES.time) || '').trim(), p].join('|');
    }
    function wNum(c) { return parseInt(String(c).slice(1), 16); }
    function wMin(f) { return Math.min.apply(null, f.w.map(wNum)); }
    function wMax(f) { return Math.max.apply(null, f.w.map(wNum)); }
    function wRange(f) { return hex(wMin(f)) + '–' + hex(wMax(f)); }
    function keysetOf(rows) { var m = {}; rows.forEach(function (x) { m[x.k] = 1; }); return m; }
    function sideMerge(a, b) {
        var aLeft = wMin(a) < wMin(b) || (wMin(a) === wMin(b) && a.w.length >= b.w.length);
        var L = aLeft ? a : b, R = aLeft ? b : a, rmap = {};
        R.rows.forEach(function (x) { if (!(x.k in rmap)) rmap[x.k] = x; });
        var used = {}, out = [], match = 0, onlyL = 0, onlyR = 0;
        L.rows.forEach(function (x) {
            var y = rmap[x.k], o = {};
            L.idc.forEach(function (c) { o[c] = x.o[c] === undefined ? '' : x.o[c]; });
            L.w.forEach(function (c) { o[c] = x.o[c] === undefined ? '' : x.o[c]; });
            R.w.forEach(function (c) { o[c] = (y && y.o[c] !== undefined) ? y.o[c] : ''; });
            if (y) { used[x.k] = 1; match++; } else onlyL++;
            out.push({o:o, k:x.k, f:x.f, s:y ? 'B' : 'L'});
        });
        R.rows.forEach(function (y) {
            if (used[y.k]) return;
            var o = {};
            L.idc.forEach(function (c) { var r = roleOfCol(c); o[c] = r ? (pick(y.o, PAIR_ROLES[r]) || '') : (y.o[c] === undefined ? '' : y.o[c]); });
            L.w.forEach(function (c) { o[c] = ''; });
            R.w.forEach(function (c) { o[c] = y.o[c] === undefined ? '' : y.o[c]; });
            onlyR++; out.push({o:o, k:y.k, f:y.f, s:'R'});
        });
        var nm = function (f) { return f.items.map(function (x) { return x.name; }).join(', '); };
        var note = 'kiri ' + wRange(L) + ' (' + nm(L) + ') + kanan ' + wRange(R) + ' (' + nm(R) + '): ' + NUM(match) + ' baris cocok, ' + NUM(onlyL) + ' hanya di kiri, ' + NUM(onlyR) + ' hanya di kanan';
        // peringatan: rentang jam yang salah satu sisinya kosong (mis. file log pasangan tidak lengkap)
        var tk = function (o) { return String(pick(o, PAIR_ROLES.date) || '') + ' ' + jam(String(pick(o, PAIR_ROLES.time) || '')); };
        var srt = out.slice().sort(function (x, y) { var p = tk(x.o), q = tk(y.o); return p < q ? -1 : p > q ? 1 : 0; });
        var mins = function (o) { var m = /(\d+):(\d+)/.exec(jam(String(pick(o, PAIR_ROLES.time) || ''))); return m ? (+m[1]) * 60 + (+m[2]) : 0; };
        var warns = [], cur = null;
        var close = function () {
            if (!cur) return;
            var dur = Math.abs(mins(cur.last) - mins(cur.first));
            if (cur.n >= PAIR_MIN_ROWS || dur >= PAIR_MIN_MIN) {
                var who = cur.s === 'L' ? 'kolom kanan ' + wRange(R) + ' kosong (file pasangan kanan tidak ada atau belum lengkap)' : 'kolom kiri ' + wRange(L) + ' kosong (file pasangan kiri tidak ada atau belum lengkap)';
                warns.push(String(pick(cur.first, PAIR_ROLES.date) || '') + ' ' + jam(String(pick(cur.first, PAIR_ROLES.time) || '')).slice(0, 8) + '–' + jam(String(pick(cur.last, PAIR_ROLES.time) || '')).slice(0, 8) + ': ' + who + ', ' + NUM(cur.n) + ' baris');
            }
            cur = null;
        };
        srt.forEach(function (x) {
            if (x.s === 'B') { close(); return; }
            if (cur && cur.s !== x.s) close();
            if (!cur) cur = {s:x.s, first:x.o, last:x.o, n:0};
            cur.last = x.o; cur.n++;
        });
        close();
        return {w:L.w.concat(R.w), idc:L.idc, rows:out, items:a.items.concat(b.items), keyset:keysetOf(out), sep:L.sep,
                notes:(a.notes || []).concat(b.notes || [], [note]), warns:(a.warns || []).concat(b.warns || [], warns), merged:true};
    }
    function findPair(list) {
        for (var i = 0; i < list.length; i++) for (var j = i + 1; j < list.length; j++) {
            var a = list[i], b = list[j];
            if (!a.w.every(function (c) { return b.w.indexOf(c) < 0; })) continue;     // kolom W harus saling melengkapi
            var small = Object.keys(a.keyset).length <= Object.keys(b.keyset).length ? a : b, big = small === a ? b : a, ks = Object.keys(small.keyset), hit = 0;
            ks.forEach(function (k) { if (big.keyset[k]) hit++; });
            if (ks.length && hit / ks.length >= 0.5) return [i, j];                     // jam + PROG sama di minimal separuh baris
        }
        return null;
    }
    function famText(f) {
        var sep = f.sep, cols = f.idc.concat(f.w);
        var tk = function (o) { return String(pick(o, PAIR_ROLES.date) || '') + ' ' + jam(String(pick(o, PAIR_ROLES.time) || '')); };
        var rows = f.rows.slice().sort(function (x, y) { var a = tk(x.o), b = tk(y.o); return a < b ? -1 : a > b ? 1 : 0; });
        var clean = function (v) { var value = String(v ?? ''); return value.includes(sep) || /["\r\n]/.test(value) ? '"' + value.replace(/"/g, '""') + '"' : value; };
        return [cols.join(sep)].concat(rows.map(function (x) { return cols.map(function (c) { return clean(x.o[c]); }).join(sep); })).join('\r\n');
    }
    async function upPair() {
        var wait = UQ.filter(function (x) { return x.status === 'menunggu' && !x.paired && !x.fromFolder; });
        if (!wait.length) return;
        wait = wait.filter(function (x, i, items) { return x.batch === items[0].batch; });
        wait.forEach(function (x) { x.paired = true; });
        if (wait.length < 2) return;
        var fams = {};
        for (var i = 0; i < wait.length; i++) {
            var it = wait[i], rows, txt;
            try { txt = await it.file.text(); rows = parseCSVBase(txt); } catch (e) { continue; }
            if (!rows.length) continue;
            var ks = Object.keys(rows[0]).filter(function (k) { return k.trim() !== ''; });
            var w = ks.filter(isW), idc = ks.filter(function (k) { return !isW(k); });
            if (!w.length) continue;
            var sig = w.join('|'), F = fams[sig] || (fams[sig] = {w:w, idc:idc, rows:[], items:[], seen:{}, sep:csvSeparator(txt)});
            F.items.push(it);
            rows.forEach(function (o) {
                var k = rowKey(o);
                if (F.seen[k] !== undefined && F.seen[k] !== i) return;     // baris kembar antar file dihitung sekali
                F.seen[k] = i; F.rows.push({o:o, k:k, f:i});
            });
        }
        var list = Object.keys(fams).map(function (s) { var F = fams[s]; F.keyset = keysetOf(F.rows); return F; });
        if (list.length < 2) return;
        for (var guard = 0; guard < 10; guard++) {
            var p = findPair(list); if (!p) break;
            var m = sideMerge(list[p[0]], list[p[1]]);
            list = list.filter(function (x, n) { return n !== p[0] && n !== p[1]; }); list.push(m);
        }
        list.filter(function (f) { return f.merged; }).forEach(function (f) {
            var at = UQ.indexOf(f.items[0]);
            var nf = new File([famText(f)], 'gabungan_' + f.items.length + 'file.csv', {type:'text/csv'});
            var merged = {id:++upId, file:nf, name:'Gabungan ' + f.items.length + ' file: ' + f.items.map(function (x) { return x.name; }).join(' + '),
                          line:f.items[0].line, batch:f.items[0].batch, status:'menunggu', paired:true, pre:'Digabung otomatis · ' + f.notes.join(' | '), warn:f.warns.slice(0, 6).concat(f.warns.length > 6 ? ['+' + (f.warns.length - 6) + ' peringatan lain'] : [])};
            UQ = UQ.filter(function (x) { return f.items.indexOf(x) < 0; });
            UQ.splice(Math.min(at < 0 ? 0 : at, UQ.length), 0, merged);
        });
        upRender();
    }
    // PAIR-END

    // ===== 3 kolom paling kanan = Total, Good, Not Good (penentu NG & NG Ratio) =====
    // Dibaca berdasarkan POSISI (nama kolom beda tiap file). Disimpan sebagai WFFF1, WFFF2, WFFF3.
    var CNT = ['WFFF1', 'WFFF2', 'WFFF3'];
    // STANDAR: 3 kolom berurutan Total, Good, NG, dan semua kolom sesudahnya 0. Nama dan posisi kolom tidak dipakai.
    // NG = kolom terakhir yang berisi. Kalau NG masih 0 semua, kolom terakhir yang berisi adalah Good.
    function counterCols(rows) {
        var keys = Object.keys(rows[0]).filter(isW);
        var val = function (x) { return num(x) ?? NaN; };
        var last = keys.length - 1;
        while (last >= 0 && !rows.some(function (r) { var n = val(r[keys[last]]); return !isNaN(n) && n !== 0; })) last--;
        var ends = [last, last + 1];
        for (var e = 0; e < ends.length; e++) {
            if (ends[e] < 2 || ends[e] >= keys.length) continue;
            var k = keys.slice(ends[e] - 2, ends[e] + 1), act = 0, fit = 0, top = 0, good = 0;
            rows.forEach(function (r) {
                var v = k.map(function (c) { return val(r[c]); });
                if (v.some(isNaN) || v.every(function (x) { return x === 0; })) return;   // sel kosong / belum menghitung
                act++; top = Math.max(top, v[0]); good = Math.max(good, v[1]);
                var d = v[0] - v[1] - v[2];                       // 1 = part terakhir masih diproses
                if (v.every(function (x) { return x >= 0 && x === Math.floor(x); }) && (d === 0 || d === 1)) fit++;
            });
            if (top >= 5 && good >= 3 && fit >= act * 0.9) return k;
        }
        return null;
    }
    var parseCSVBase = parseCSV;
    parseCSV = function (text) {
        var rows = parseCSVBase(text), g = {};
        rows.forEach(function (r) {
            var p = pick(r, ['progno', 'prog', 'program', 'noprogram', 'programno']);
            p = String(parseFloat(p));
            (g[p] = g[p] || []).push(r);
        });
        Object.keys(g).forEach(function (p) {
            var registers = Object.keys(g[p][0]).map(function (key) { return key.toUpperCase(); });
            var log5 = ['W0096','W0098','W009A'];
            var k = log5.every(function (code) { return registers.indexOf(code) >= 0; }) ? log5 : counterCols(g[p]);
            if (k) g[p].forEach(function (r) { CNT.forEach(function (c, j) { r[c] = r[k[j]]; }); });
        });
        return rows;
    };

    // hitung jumlah part per baris: mendukung penanda 0/1 maupun hitungan berjalan
    function countParts(rows) {
        var get = function (r) { return CNT.map(function (k) { return r[k]; }); };
        var valid = function (v) { return v.every(function (x) { return typeof x === 'number' && x >= 0; }); };
        rows.forEach(function (r) { r._n = null; r._raw = null; r._mode = null; });
        var ok = rows.map(get).filter(valid);
        if (!ok.length) return;
        // pengaman: Total harus = Good + NG di minimal 90% baris
        if (ok.filter(function (v) { var d = v[0] - v[1] - v[2]; return d === 0 || d === 1; }).length / ok.length < 0.9) return;
        var flag = ok.every(function (v) { return v.every(function (x) { return x <= 1; }); });
        var prev = null;
        rows.forEach(function (r) {
            var v = get(r);
            if (!valid(v)) { r._n = [0, 0, 0]; return; }
            r._raw = v; r._mode = flag ? 'flag' : 'run';
            if (flag) r._n = v;
            else if (!prev) r._n = v[0] <= 1 ? v : [0, 0, 0];        // baris pertama = titik awal hitungan
            else if (v[0] < prev[0]) r._n = v;                       // counter di-reset
            else r._n = v.map(function (x, k) { return Math.max(0, x - prev[k]); });
            prev = v;
        });
        // tidak ada satu part pun terhitung (kolom 0 semua / angka tidak berubah): jangan tampilkan 0
        if (!rows.some(function (r) { return r._n[0] > 0 || (hasLog5(r) && r._raw && r._raw[0] > 0); })) {
            rows.forEach(function (r) { r._n = null; r._raw = null; r._mode = null; });
        }
    }
    var annotateBase = annotate;
    annotate = function (rows, ds) { annotateBase(rows, ds); countParts(rows); };

    // ===== Angka AKHIR counter (seperti di kamera), memperhatikan jam =====
    // Satu "segmen" = satu rangkaian counter tanpa reset (urut jam). Nilai periode = angka counter di jam terakhir periode itu
    // dikurangi angka counter di jam terakhir periode sebelumnya (kalau segmen yang sama berlanjut dari periode sebelumnya).
    // Segmen yang baru mulai di periode ini dihitung dari 0, jadi log yang baru direkam pada 11:33 tetap menghitung part sebelumnya.
    var SEGC = {key:'', rows:[]};
    function tkey(r) {
        var m = /(\d{4})[\/-](\d{1,2})[\/-](\d{1,2})/.exec(r.t);
        return (m ? m[1] + '-' + m[2].padStart(2, '0') + '-' + m[3].padStart(2, '0') : '') + ' ' + jam(r.t);
    }
    function hasLog4(r) { return r.W0016 != null || r.W0018 != null; }
    function hasLog5(r) { return ['W0094','W0096','W0098','W009A'].some(function (k) { return r[k] != null; }); }

    // Pada timestamp yang sama, data di Log 4 dan Log 5 dapat berasal dari part yang sama.
    function sharedPartCount(rows) {
        var times = new Map();
        rows.forEach(function (r) {
            var key = tkey(r);
            var sources = times.get(key) || new Map();
            sources.set(r._source, (sources.get(r._source) || 0) + 1);
            times.set(key, sources);
        });
        return Array.from(times.values()).reduce(function (sum, sources) {
            return sum + Math.max.apply(null, Array.from(sources.values()));
        }, 0);
    }
    function segFull() {
        var key = curLine + '|' + curProg + '|' + DATASETS.map(function (d, i) { return d.csv + ':' + (STORE[i] && STORE[i].rows ? STORE[i].rows.length : 0); }).join(',');
        if (SEGC.key === key) return SEGC.rows;
        var sv = curScope, rows; curScope = 'day';
        try { rows = allRows(); } finally { curScope = sv; }
        var datesWithLog5 = new Set(rows.filter(hasLog5).map(function (r) { return r._d; }));
        rows = rows.filter(function (r) {
            return r._raw && r._mode === 'run' && (!datesWithLog5.has(r._d) || (hasLog5(r) && r._raw[0] > 0));
        });
        rows.sort(function (a, b) { var x = tkey(a), y = tkey(b); return x < y ? -1 : x > y ? 1 : 0; });
        var seg = 0, prev = null;
        rows.forEach(function (r, i) {
            if (prev && (r._raw[0] < prev._raw[0] ||
                (hasLog5(r) && r._d !== prev._d && r._source !== prev._source))) seg++;
            r._seg = seg; r._ord = i; prev = r;
        });
        SEGC = {key:key, rows:rows};
        return rows;
    }
    function finalCount(data, retried) {
        var full = segFull(), by = {}, any = false, stale = false;
        data.forEach(function (r) {
            if (!r._raw || r._mode !== 'run') return;
            if (r._seg === undefined) { stale = true; return; }
            var s = by[r._seg] || (by[r._seg] = {lo:r, hi:r});
            if (r._ord < s.lo._ord) s.lo = r;
            if (r._ord > s.hi._ord) s.hi = r;
            any = true;
        });
        if (stale && !retried) { SEGC.key = ''; return finalCount(data, true); }
        if (!any) return null;
        var c = {total:0, good:0, ng:0};
        Object.keys(by).forEach(function (k) {
            var s = by[k], b = full[s.lo._ord - 1], base = (b && b._seg === s.lo._seg) ? b._raw : [0, 0, 0];
            c.total += Math.max(0, s.hi._raw[0] - base[0]);
            c.good += Math.max(0, s.hi._raw[1] - base[1]);
            c.ng += Math.max(0, s.hi._raw[2] - base[2]);
        });
        return c.total ? c : null;
    }

    var summarizeBase = summarize;
    summarize = function (data) {
        var o = summarizeBase(data);
        o.cnt = null; o.aiNg = o.ng;
        var splitLogs = data.some(hasLog5);
        var log4Counters = {
            '38': splitLogs ? ['W0086','W0088','W008A'] : null,
            '49': ['W006C','W006E','W0070'],
            '50': ['W005C','W005E','W0060']
        }[PROG];
        if (splitLogs || log4Counters) {
            o.total = sharedPartCount(data);
            var readings = new Map();
            function readCounters(columns) {
                readings.clear();
                data.forEach(function (r, i) {
                    var values = columns.map(function (k) { return r[k]; });
                    if (values.every(function (v) { return Number.isInteger(v) && v >= 0; }) &&
                        [0, 1].includes(values[0] - values[1] - values[2])) {
                        var time = tkey(r);
                        if (values[0] || !readings.has(time)) readings.set(time, {index:i, values:values});
                    }
                });
                return Array.from(readings.values()).some(function (r) { return r.values[0] > 0; });
            }
            var source = 'Log 5';
            var available = readCounters(['W0096','W0098','W009A']);
            if (!available && log4Counters) {
                source = 'Log 4';
                available = readCounters(log4Counters);
            }
            if (!available) {
                o.cnt = {total:o.total, good:null, ng:null};
                o.list = [];
                return o;
            }
            if (readings.size) {
                var good = 0, ng = 0, prev = null, confirmedNg = [];
                var ai = new Map(o.list.map(function (entry) { return [tkey(data[entry.i]), entry]; }));
                var details = new Map();
                data.forEach(function (row, i) { if (hasLog4(row)) details.set(tkey(row), i); });
                Array.from(readings.keys()).sort().forEach(function (time) {
                    var entry = readings.get(time), v = entry.values, before = prev;
                    prev = v;
                    // Hitungan awal hanya acuan. Reset dan lompatan tidak mengonfirmasi hasil satu part.
                    if (!before || v[0] < before[0]) return;
                    var pass = v[1] - before[1], fail = v[2] - before[2];
                    if (pass < 0 || fail < 0 || pass + fail !== 1) return;
                    good += pass; ng += fail;
                    if (fail) confirmedNg.push(ai.get(time) || {i:details.get(time) ?? entry.index, set:0,
                        sides:[{side:'KAMERA', tool:'Not Good', score:null}], race:[]});
                });
                o.cnt = {total:o.total, good:good, ng:ng, observed:true, source:source};
                o.ng = ng;
                o.list = confirmedNg;
            }
            return o;
        }
        if (data.length && data.every(function (r) { return r._n; })) {
            var c = {total:0, good:0, ng:0};
            data.forEach(function (r) { c.total += r._n[0]; c.good += r._n[1]; c.ng += r._n[2]; });
            var fc = finalCount(data); if (fc) c = fc;      // angka akhir counter (seperti kamera); selisih hanya cadangan
            if (c.total) {      // kalau tidak ada hitungan, jangan tampilkan 0
                o.cnt = c;
                var byI = {}; o.list.forEach(function (e) { byI[e.i] = e; });
                var merged = [];
                data.forEach(function (r, i) {
                    if (!(r._n[2] > 0)) return;
                    var e = byI[i];
                    if (!e) {
                        var set = 0;
                        for (var k = 1; k <= 4; k++) { if (r[AI_SLOT[k]] > 0) { set = k; break; } }
                        e = {i:i, set:set, sides:[{side:'KAMERA', tool:'Not Good', score:null}],
                             race:RACE_COLS.filter(function (x) { return r[x] > 0; }).map(function (x) { return x + '=' + fmt(r[x]); })};
                    }
                    merged.push(e);
                });
                o.list = merged; o.ng = c.ng; o.total = c.total;   // NG dan total mengikuti kolom CSV
            }
        }
        return o;
    };

    // kartu ringkasan: Total, Good, NG, NG Ratio, Yield diambil dari 3 kolom
    var applySummaryBase = applySummary;
    applySummary = function () {
        applySummaryBase();
        var kp = document.getElementById('kpis');
        if (!SUM || !kp) return;
        var c = SUM.s.cnt, cards = kp.querySelectorAll('.kpi.csv-sum');
        if (cards.length < 6) return;
        var set = function (i, v, sub) {
            cards[i].querySelector('.v').textContent = v;
            if (i === 1) cards[i].querySelector('.k').textContent = 'Good';
            if (sub !== undefined) cards[i].querySelector('.s').innerHTML = sub;
        };
        if (!c) { cards[4].querySelector('.s').innerHTML += '<br><b>dari flag AI</b> (kolom Total/Good/NG tidak ada)'; return; }
        set(0, NUM(c.total));
        if (c.good === null || c.ng === null) {
            set(1, '–', 'Counter Good belum tersedia');
            set(3, '–', 'Counter NG belum tersedia');
            set(4, '–', 'Counter hasil belum tersedia');
            set(5, '–', 'Counter hasil belum tersedia');
            return;
        }
        set(1, NUM(c.good), c.observed ? 'Good teramati dari counter ' + c.source : 'Good (angka akhir counter)');
        set(3, NUM(c.ng), (c.observed ? 'NG teramati dari counter ' + c.source : 'Not Good (angka akhir counter)') + '<br>AI Fail: ' + NUM(SUM.s.aiNg) + (c.ng ? ' · <u>klik detail ▸</u>' : '') +
            (SUM.s.list.length < c.ng ? '<br><small>' + NUM(SUM.s.list.length) + ' punya jam, sisanya tercatat sebelum log mulai</small>' : ''));
        set(4, pct(c.ng, c.total), NUM(c.ng) + ' NG / ' + NUM(c.total) + ' part');
        set(5, pct(c.good, c.total), 'Good / Total' + (c.observed && c.total > c.good + c.ng
            ? '<br>' + NUM(c.total - c.good - c.ng) + ' part tanpa hasil terkonfirmasi' : ''));
    };

    // rekap harian / mingguan / bulanan
    var ratioLineBase = ratioLine;
    ratioLine = function (label, rows) {
        var c = summarize(rows).cnt;
        if (!c) return ratioLineBase(label, rows) + ' <small>(flag AI)</small>';
        if (c.good === null || c.ng === null) return '<b>' + esc(label) + '</b> · ' + NUM(c.total) + ' part · Counter hasil belum tersedia';
        return '<b>' + esc(label) + '</b> · ' + NUM(c.total) + ' part · Good ' + NUM(c.good) + ' · NG ' + NUM(c.ng) +
            ' · <b style="color:' + NGC + '">NG Ratio ' + pct(c.ng, c.total) + '</b>';
    };

    // ===== Ringkasan per TANGGAL: gabungan semua file (baris kembar dibuang), sinkron dengan dropdown tanggal =====
    function dayRows(d) {
        return allRows().filter(function (r) { return r._d === d; })
            .sort(function (a, b) { return a.t < b.t ? -1 : a.t > b.t ? 1 : 0; });
    }
    var applyFileSummary = applySummary;
    applySummary = function () {
        if (!SUM) return;
        var keep = SUM.s, range = SUM.range, src = SUM.src, label = SUM.label;
        SUM.s = summarize(dayRows(curDate)); SUM.range = 'periode terpilih'; SUM.src = 'data kamera';
        SUM.label = (curLine ? 'Line ' + curLine : 'Line belum ditentukan') + ' · ' + dayLabel(curDate);
        try { applyFileSummary(); } finally { SUM.s = keep; SUM.range = range; SUM.src = src; SUM.label = label; }
    };
    var fillDateBase = fillDateSelect;
    fillDateSelect = function () {
        fillDateBase();
        if (!fDate) return;
        var scope = curScope, rowsByDate = {};
        curScope = 'day';
        allRows().forEach(function (r) { (rowsByDate[r._d] = rowsByDate[r._d] || []).push(r); });
        curScope = scope;
        [].forEach.call(fDate.options, function (o) {
            var rows = rowsByDate[o.value];
            if (rows) o.textContent = dayLabel(o.value) + ' · ' +
                NUM(rows.some(hasLog5) ? sharedPartCount(rows) : rows.length) + ' rekaman (CSV)';
        });
    };

    // muat semua CSV sekali, lalu tentukan tanggal & data yang tampil
    if (fLine) fLine.addEventListener('change', function () { if (upReady) selectLine(fLine.value); upRender(); });
    info.hidden = false; info.textContent = 'Memuat semua data CSV…';
    fetchManifest().then(function () { return Promise.all(DATASETS.map(function (ds, i) {
        return load(ds).then(function (rows) {
            annotate(rows, ds);
            var dts = {}; rows.forEach(function (r) { if (r._d) dts[r._d] = (dts[r._d] || 0) + 1; });
            STORE[i] = {rows:rows, dates:dts, layout:detectLayout(rows)};
        }).catch(function (err) { STORE[i] = {err:err.message}; });
    })); }).then(function () {
        var cfg = {}; try { cfg = JSON.parse(document.getElementById('monitoring-config').textContent); } catch (e) {}
        if (cfg.scope && SCOPE_TXT[cfg.scope]) curScope = cfg.scope;
        curDate = cfg.date || '';
        var available = STORE.findIndex(function (st) { return st.rows?.length; });
        var initialLine = fLine ? fLine.value : '';
        if (!initialLine && !STORE.some(function (st, i) { return st.rows?.length && inLine(i); }) && available >= 0) {
            initialLine = DATASETS[available].line;
        }
        selectLine(initialLine);
        upReady = true; upRender();
    });
})();
</script>
@endverbatim
