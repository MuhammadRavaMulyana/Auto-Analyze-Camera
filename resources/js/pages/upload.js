import '../../css/trace.css';
import { getJSON, postForm, postNDJSON, sendJSON } from '../lib/api.js';
import { $, $$, append, clear, el, icon } from '../lib/dom.js';
import { fmtBytes, fmtDT, fmtInt } from '../lib/format.js';
import { closeModal, confirmDialog, openModal, toast } from '../lib/ui.js';
import { initChecksheet } from './checksheet.js';
import { downloadFile } from './download.js';
import { buildTrackingTable, kindLegend, notFoundNote, openBetweenPopup, qLegend, renderFlow, stdFileLink, weightPanel } from './trace-view.js';

const ALLOWED = ['csv', 'txt', 'xlsx', 'xlsm'];
const CHUNK_FILES = 15;
const CHUNK_BYTES = 30 * 1024 * 1024;
const POS_CLASS = { W1: 'p1', W2: 'p2', CBT: 'p3', PRV: 'p4', EW: 'p5' };
const FILE_STATUS = {
    ok: ['chip-ok', 'Masuk'], tanpa_serial: ['chip-okstar', 'Tanpa serial'], butuh_pos: ['chip-ng', 'Pilih pos'],
    gagal: ['chip-ng', 'Gagal'], diabaikan: ['chip-muted', 'Dilewati'], uploaded: ['chip-muted', 'Antri'],
};

/** Panel yang boleh tampil (config/camera.php -> ui.panels). Disembunyikan untuk presentasi, kodenya tetap ada. */
const PANELS = typeof window !== 'undefined' && window.TRACE_PANELS ? window.TRACE_PANELS : {};
const showPanel = (key) => PANELS[key] !== false;

let META = { positions: [], stations: [], dates: [], counts: {} };
let busy = false;
const pad2 = (n) => String(n).padStart(2, '0');
const dmy = (d) => (d ? `${d.slice(8, 10)}-${d.slice(5, 7)}-${d.slice(0, 4)}` : '–');
const posName = (k) => META.positions.find((p) => p.key === k)?.name || k;
const station = (code) => META.stations.find((s) => s.code === Number(code));

function codeBadge(code, posKey, title) {
    if (code === null || code === undefined) return el('span', { class: 'code-badge muted' }, '–');
    const s = station(code);
    return el('span', { class: `code-badge ${POS_CLASS[posKey || s?.pos_key] || ''}`, title: title || (s ? `${s.pos} · ${s.log_label}` : '') }, String(code));
}

function statusChip(status) {
    const [cls, txt] = FILE_STATUS[status] || ['chip-muted', status];
    return el('span', { class: `chip ${cls}` }, txt);
}

/* ======================================================================= META (kode, tanggal) */
async function loadMeta(date) {
    META = await getJSON('/api/trace/meta', date ? { date } : {});
    // legenda kode
    const leg = clear($('#code-legend'));
    for (const p of META.positions) {
        append(leg, el('span', {}, el('b', {}, `${p.name}: `), [0, 1, 2, 3].map((n) => `${p.base + n} `).join(''), '(log 0 Barcode · 1 Request · 2 Completed · 3 Proses)'));
    }
    leg.append(el('div', { style: { width: '100%', marginTop: '6px' } }, el('b', {}, 'Warna kotak kode:'), qLegend()),
        el('div', { style: { width: '100%', marginTop: '6px' } }, el('b', {}, 'Kalau kotak kosong, ada 3 kemungkinan:'), kindLegend()));
    const notes = META.stations.filter((s) => s.availability && s.availability !== 'aktif');
    if (notes.length) leg.append(el('div', { style: { width: '100%', marginTop: '6px' } }, el('b', {}, 'Status log di mesin: '),
        [...new Map(notes.map((s) => [s.availability_note, s])).values()].map((s) => el('div', { class: 'note' }, `• kode ${notes.filter((x) => x.availability_note === s.availability_note).map((x) => x.code).join(', ')}: ${s.availability_note}`))));
    fillDates();
}

// hanya "Drill per kode" yang masih punya dropdown tanggal; tracing & tabel cukup ketik serial
function fillDates() {
    const sel = $('#drill-date');
    const keep = sel.value;
    clear(sel);
    if (!META.dates.length) sel.append(el('option', { value: '' }, 'Belum ada data'));
    META.dates.forEach((d) => sel.append(el('option', { value: d.date }, `${dmy(d.date)} · ${fmtInt(d.serials)} serial`)));
    if (keep && [...sel.options].some((o) => o.value === keep)) sel.value = keep;
}

/* ======================================================================= 01 UPLOAD */
const consoleEl = () => $('#console');
function logLine(level, msg, ts) {
    const c = consoleEl();
    c.querySelector('.console-empty')?.remove();
    const tag = { info: 'INFO', ok: 'OK', warn: 'WARN', error: 'ERROR' }[level] || 'INFO';
    const t = ts || new Date().toTimeString().slice(0, 8);
    c.append(el('div', { class: 'ln' }, el('span', { class: 't' }, t), el('span', { class: `lv lv-${level}` }, `[${tag}]`), el('span', { class: 'm' }, msg)));
    c.scrollTop = c.scrollHeight;
}

function progress(stage, pct, count) {
    $('#upload-progress').classList.remove('hidden');
    if (stage) $('#up-stage').textContent = stage;
    if (pct !== null && pct !== undefined) $('#up-bar').style.width = `${Math.max(0, Math.min(100, pct))}%`;
    if (count !== undefined) $('#up-count').textContent = count;
}

/** Kumpulkan file dari drag & drop. Entry harus diambil sinkron di event drop. */
async function walkEntries(entries) {
    const files = [];
    const emptyDirs = [];
    async function walk(entry, prefix) {
        if (entry.isFile) {
            const f = await new Promise((res, rej) => entry.file(res, rej));
            files.push({ file: f, path: prefix + f.name });
            return;
        }
        if (!entry.isDirectory) return;
        const reader = entry.createReader();
        const children = [];
        for (;;) {
            const batch = await new Promise((res, rej) => reader.readEntries(res, rej));
            if (!batch.length) break;
            children.push(...batch);
        }
        if (!children.length) emptyDirs.push(prefix + entry.name);
        for (const c of children) await walk(c, `${prefix}${entry.name}/`);
    }
    for (const e of entries) await walk(e, '');
    return { files, emptyDirs };
}

function chunked(list) {
    const out = [];
    let cur = [];
    let bytes = 0;
    for (const it of list) {
        if (cur.length && (cur.length >= CHUNK_FILES || bytes + it.file.size > CHUNK_BYTES)) {
            out.push(cur);
            cur = [];
            bytes = 0;
        }
        cur.push(it);
        bytes += it.file.size;
    }
    if (cur.length) out.push(cur);
    return out;
}

async function startUpload(items, emptyDirs = []) {
    if (busy) {
        toast('Tunggu upload sebelumnya selesai dulu.', 'warn');
        return;
    }
    const list = items.filter((it) => ALLOWED.includes((it.file.name.split('.').pop() || '').toLowerCase()));
    const skipped = items.length - list.length;
    if (!list.length) {
        toast(skipped ? `Tidak ada file log (.csv/.txt/.xlsx/.xlsm) — ${skipped} file lain dilewati.` : 'Tidak ada file.', 'warn');
        return;
    }
    busy = true;
    const isFolder = list.some((it) => it.path.includes('/'));
    const tops = [...new Set(list.map((it) => it.path.split('/')[0]))];
    const label = isFolder ? (tops.length <= 3 ? tops.join(', ') : `${tops.length} folder`) : list.length === 1 ? list[0].file.name : `${list.length} file`;
    const mode = isFolder ? (list.some((it) => !it.path.includes('/')) ? 'campuran' : 'folder') : 'file';
    const totalBytes = list.reduce((a, it) => a + it.file.size, 0);
    clear(consoleEl());
    clear($('#file-results'));
    logLine('info', `Upload "${label}": ${fmtInt(list.length)} file (${fmtBytes(totalBytes)})${skipped ? `, ${skipped} file non-log dilewati` : ''}${emptyDirs.length ? `, ${emptyDirs.length} folder kosong` : ''}.`);
    progress('Membuat sesi upload…', 1, '');
    let batchId = null;
    try {
        ({ batch_id: batchId } = await sendJSON('POST', '/api/trace/batches', { label, mode, empty_dirs: emptyDirs.slice(0, 500) }));
        const chunks = chunked(list);
        let sentBytes = 0;
        let sentFiles = 0;
        for (const ch of chunks) {
            const fd = new FormData();
            for (const it of ch) {
                fd.append('files[]', it.file, it.file.name);
                fd.append('paths[]', it.path);
            }
            const base = sentBytes;
            const url = `/api/trace/batches/${batchId}/files`;
            const onProgress = (loaded) => {
                progress('Mengupload file ke server…', 40 * ((base + loaded) / Math.max(1, totalBytes)), `${fmtInt(sentFiles)} / ${fmtInt(list.length)} file`);
            };
            for (let attempt = 1; ; attempt++) {
                try {
                    await postForm(url, fd, onProgress);
                    break;
                } catch (error) {
                    if (!error.retryable || attempt >= 3) throw error;
                    const message = `Koneksi terputus. Mengulang potongan upload (${attempt}/2)…`;
                    logLine('warn', message);
                    progress(message, 40 * (base / Math.max(1, totalBytes)), '');
                    await new Promise(resolve => setTimeout(resolve, attempt * 1000));
                }
            }
            sentBytes += ch.reduce((a, it) => a + it.file.size, 0);
            sentFiles += ch.length;
            progress(null, 40 * (sentBytes / Math.max(1, totalBytes)), `${fmtInt(sentFiles)} / ${fmtInt(list.length)} file`);
        }
        logLine('ok', `${fmtInt(list.length)} file terkirim (upload #${batchId}). Engine Python mulai membaca & menstandarkan…`);
        progress('Membaca, mengenali pos/log, rename & simpan ke database…', 40, '');
        let result = null;
        await postNDJSON(`/api/trace/batches/${batchId}/process`, (m) => {
            if (m.type === 'log') logLine(m.level, m.msg, m.ts);
            else if (m.type === 'progress') progress(m.stage ? `Engine: ${m.stage}` : null, 40 + (m.pct || 0) * 0.6);
            else if (m.type === 'result') result = m;
        });
        if (!result?.ok) throw new Error(result?.error || 'Engine tidak mengembalikan hasil.');
        progress('Selesai', 100, '');
        const c = result.summary.counts;
        toast(`Upload #${batchId}: ${fmtInt(c.ok)} file masuk, ${fmtInt(c.events)} catatan serial baru${c.need_pos ? `, ${c.need_pos} file perlu pilih pos` : ''}.`, c.need_pos || c.failed ? 'warn' : 'ok', 7000);
        await afterBatch(batchId);
    } catch (e) {
        logLine('error', e.message);
        progress('Gagal', null, '');
        toast(`Upload gagal: ${e.message}`, 'err', 8000);
        if (batchId) loadHistory(1);
    } finally {
        busy = false;
    }
}

async function afterBatch(batchId) {
    const b = await getJSON(`/api/trace/batches/${batchId}`);
    renderBatch(b);
    const latest = b.summary?.per_date?.[0]?.date || b.part_date_to;
    await loadMeta(latest);
    if (latest) $('#drill-date').value = latest;
    loadTable(1);
    renderDrillGrid();
    loadHistory(1);
}

function initDropzone() {
    const dz = $('#dropzone');
    const inFiles = $('#input-files');
    const inFolder = $('#input-folder');
    $('#pick-files').addEventListener('click', (e) => {
        e.stopPropagation();
        inFiles.click();
    });
    $('#pick-folder').addEventListener('click', (e) => {
        e.stopPropagation();
        inFolder.click();
    });
    dz.addEventListener('click', () => inFolder.click());
    dz.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            inFolder.click();
        }
    });
    inFiles.addEventListener('change', () => {
        startUpload([...inFiles.files].map((f) => ({ file: f, path: f.name })));
        inFiles.value = '';
    });
    inFolder.addEventListener('change', () => {
        startUpload([...inFolder.files].map((f) => ({ file: f, path: f.webkitRelativePath || f.name })));
        inFolder.value = '';
    });
    let depth = 0;
    const hasFiles = (e) => [...(e.dataTransfer?.types || [])].includes('Files');
    window.addEventListener('dragenter', (e) => {
        if (!hasFiles(e)) return;
        e.preventDefault();
        depth++;
        dz.classList.add('drag');
    });
    window.addEventListener('dragover', (e) => {
        if (!hasFiles(e)) return;
        e.preventDefault();
        e.dataTransfer.dropEffect = 'copy';
    });
    window.addEventListener('dragleave', (e) => {
        if (!hasFiles(e)) return;
        depth = Math.max(0, depth - 1);
        if (!depth) dz.classList.remove('drag');
    });
    window.addEventListener('drop', async (e) => {
        if (!hasFiles(e)) return;
        e.preventDefault();
        depth = 0;
        dz.classList.remove('drag');
        const entries = [...(e.dataTransfer.items || [])].map((i) => (i.kind === 'file' && i.webkitGetAsEntry ? i.webkitGetAsEntry() : null)).filter(Boolean);
        const plain = [...(e.dataTransfer.files || [])];
        let collected;
        if (entries.length) {
            progress('Membaca isi folder…', 0, '');
            collected = await walkEntries(entries);
        } else {
            collected = { files: plain.map((f) => ({ file: f, path: f.name })), emptyDirs: [] };
        }
        startUpload(collected.files, collected.emptyDirs);
    });
}

/* ------------------------------------------------------------------ ringkasan batch */
function renderBatch(b) {
    const s = b.summary || {};
    const c = s.counts || {};
    const card = clear($('#batch-summary'));
    const kv = (k, v) => el('div', {}, el('div', { class: 'k' }, k), el('div', { class: 'v' }, v));
    card.append(
        el('div', { class: 'card-head' }, el('div', {},
            el('div', { class: 'card-title' }, icon('layers', 16), b.label),
            el('div', { class: 'card-sub' }, `Upload #${b.id} · ${fmtDT(b.created_at)}${b.duration_ms ? ` · ${(b.duration_ms / 1000).toFixed(1)} dtk` : ''}`))),
        el('div', { class: 'kv' },
            kv('File masuk', `${fmtInt(c.ok)} / ${fmtInt(c.files)}`),
            kv('Catatan serial baru', fmtInt(c.events)),
            kv('Tanpa kolom serial', fmtInt(c.no_serial)),
            kv('Perlu pilih pos', fmtInt(c.need_pos)),
            kv('Duplikat dilewati', fmtInt(c.duplicate)),
            kv('Dilewati · gagal', `${fmtInt(c.ignored)} · ${fmtInt(c.failed)}`)),
        el('div', { class: 'note', style: { marginTop: '10px' } }, 'Detail kode yang terbaca, peringatan data & serial per tanggal ada di bawah.'),
    );
    // kode terbaca, peringatan & serial per tanggal: lebar penuh di bawah, berdampingan (tidak ada ruang kosong di samping)
    const detail = clear($('#batch-detail'));
    detail.append(el('div', { class: 'card' }, el('div', { class: 'card-sub', style: { marginBottom: '6px' } }, 'Pos & log yang terbaca (kode standar)'), coverageGrid(s)));
    const known = new Set(META.stations.filter((x) => x.availability && x.availability !== 'aktif').map((x) => x.code));
    if (s.alerts?.length && showPanel('data_alerts')) {
        const real = s.alerts.filter((a) => !(a.code && known.has(a.code)));
        const info = s.alerts.filter((a) => a.code && known.has(a.code));
        detail.append(el('div', { class: 'card' }, el('div', { class: 'card-sub', style: { marginBottom: '6px' } }, `Peringatan data (${real.length})`),
            el('div', { class: 'alerts-scroll' }, alertList(real.map((a) => ({ ...a, tag: a.code ? `kode ${a.code}` : null }))),
                info.length ? el('details', { class: 'rules', style: { marginTop: '8px' } }, el('summary', { class: 'note' }, `${info.length} catatan status log mesin (perbaikan / belum aktif / tanpa serial by design)`),
                    alertList(info.map((a) => ({ ...a, level: 'muted', tag: `kode ${a.code}` })))) : null)));
    }
    if (s.per_date?.length && showPanel('serial_per_date')) {
        detail.append(el('div', { class: 'card' }, el('div', { class: 'card-sub', style: { marginBottom: '6px' } }, 'Serial per tanggal QR (klik untuk buka tabel)'),
            el('div', { class: 'table-wrap', style: { maxHeight: '320px' } }, el('table', { class: 'tbl' },
                el('thead', {}, el('tr', {}, el('th', {}, 'Tanggal QR'), el('th', { class: 'r' }, 'Serial'), el('th', { class: 'r' }, 'Shift 1'), el('th', { class: 'r' }, 'Shift 2'))),
                el('tbody', {}, s.per_date.map((d) => {
                    const tr = el('tr', { class: 'clickable' }, el('td', {}, el('b', {}, dmy(d.date))), el('td', { class: 'r' }, fmtInt(d.serials)),
                        el('td', { class: 'r' }, fmtInt(d.shift1)), el('td', { class: 'r' }, fmtInt(d.shift2)));
                    tr.addEventListener('click', () => {
                        $('#logging').scrollIntoView({ behavior: 'smooth' });
                    });
                    return tr;
                }))))));
    }
    detail.classList.toggle('two', detail.children.length === 2);
    detail.classList.toggle('three', detail.children.length === 3);
    renderFiles(b);
    // log tersimpan
    if (b.log?.length && consoleEl().querySelector('.console-empty')) {
        clear(consoleEl());
        b.log.forEach((l) => logLine(l.level, l.msg, l.ts));
    }
}

function coverageGrid(s) {
    const grid = el('div', { class: 'cov-grid' }, el('div', {}), ...[0, 1, 2, 3].map((n) => el('div', { class: 'h' }, `Log ${n}`)));
    const cells = Object.fromEntries((s.matrix || []).map((m) => [m.code, m]));
    for (const p of META.positions) {
        const inScope = (s.in_scope || []).includes(p.key);
        grid.append(el('div', { class: 'p' }, p.name));
        for (let n = 0; n < 4; n++) {
            const m = cells[p.base + n] || { files: 0, events: 0 };
            let cls = 'cov-cell';
            let sub = 'tidak ada file';
            if (!inScope) {
                cls += ' out';
                sub = '–';
            } else if (m.files && m.no_serial === m.files) {
                cls += ' noserial';
                sub = `${m.files} file · tanpa serial`;
            } else if (m.files) {
                cls += ' ok';
                sub = `${m.files} file · ${fmtInt(m.events)} baru`;
            } else {
                cls += ' empty';
                sub = m.empty_dir ? 'folder kosong' : 'tidak ada file';
            }
            grid.append(el('div', { class: cls, title: (m.names || []).join('\n') }, el('b', {}, String(p.base + n)), el('small', {}, sub)));
        }
    }
    return grid;
}

function alertList(alerts) {
    return el('div', { class: 'alerts' }, alerts.map((a) => el('div', { class: `alert ${a.level || 'info'}` },
        el('span', { class: 'tag' }, a.tag || a.type || (a.level === 'error' ? 'PENTING' : 'INFO')),
        el('div', {}, el('b', {}, a.title), a.msg))));
}

let fileFilter = 'action';
function renderFiles(b) {
    const box = clear($('#file-results'));
    const files = b.files || [];
    const action = files.filter((f) => ['butuh_pos', 'gagal'].includes(f.status));
    const used = files.filter((f) => ['ok', 'tanpa_serial'].includes(f.status));
    const ignored = files.filter((f) => f.status === 'diabaikan');
    // panel disembunyikan untuk presentasi, tetapi tetap muncul kalau ada file yang perlu tindakan
    // (pilih pos / gagal) supaya tidak ada pekerjaan yang tersembunyi.
    box.classList.toggle('hidden', !showPanel('file_results') && !action.length);
    if (!showPanel('file_results') && action.length) fileFilter = 'action';
    if (!action.length && fileFilter === 'action') fileFilter = 'used';
    const tabs = el('div', { class: 'tabs' },
        [['action', `Perlu tindakan (${action.length})`], ['used', `File masuk (${used.length})`], ['ignored', `Dilewati (${ignored.length})`]].map(([k, t]) => {
            const btn = el('button', { type: 'button', class: fileFilter === k ? 'active' : '' }, t);
            btn.addEventListener('click', () => {
                fileFilter = k;
                renderFiles(b);
            });
            return btn;
        }));
    box.append(el('div', { class: 'toolbar', style: { justifyContent: 'space-between', marginBottom: '8px' } },
        el('div', { class: 'card-title' }, icon('file-text', 16), 'Hasil per file'), tabs));
    const needPos = files.filter((f) => f.status === 'butuh_pos');
    if (fileFilter === 'action' && needPos.length) box.append(bulkAssignPanel(needPos, b));
    const list = fileFilter === 'action' ? action : fileFilter === 'ignored' ? ignored : used;
    if (!list.length) {
        box.append(el('div', { class: 'note' }, fileFilter === 'action' ? 'Tidak ada file yang perlu tindakan.' : 'Tidak ada file.'));
        return;
    }
    let limit = 60;
    const tbody = el('tbody', {});
    const draw = () => {
        clear(tbody);
        for (const f of list.slice(0, limit)) tbody.append(fileRow(f, b));
        more.classList.toggle('hidden', list.length <= limit);
    };
    const more = el('button', { class: 'btn sm', type: 'button', style: { marginTop: '8px' } }, `Tampilkan semua (${fmtInt(list.length)})`);
    more.addEventListener('click', () => {
        limit = list.length;
        draw();
    });
    box.append(el('div', { class: 'table-wrap', style: { maxHeight: '420px' } }, el('table', { class: 'tbl' },
        el('thead', {}, el('tr', {}, ...['Status', 'Kode', 'Nama standar / nama asli', 'Dikenali dari', 'Baris baru', 'Tanggal QR', 'Catatan'].map((h) => el('th', {}, h)))),
        tbody)), more);
    draw();
}

/** Kelompokkan file "perlu pilih pos" per folder + jenis log, supaya bisa ditetapkan sekaligus. */
function posGroups(files) {
    const map = new Map();
    for (const f of files) {
        const rel = f.relative_path || f.original_name || '';
        const dir = rel.includes('/') ? rel.slice(0, rel.lastIndexOf('/')) : '';
        const key = `${dir}::${f.log_no ?? ''}`;
        if (!map.has(key)) map.set(key, { dir, log_no: f.log_no ?? null, files: [] });
        map.get(key).files.push(f);
    }
    return [...map.values()].sort((a, b) => a.dir.localeCompare(b.dir) || (a.log_no ?? 9) - (b.log_no ?? 9));
}

function bulkAssignPanel(files, b) {
    const groups = posGroups(files);
    const box = el('div', { class: 'card bulk-assign' });
    const sels = [];
    const rows = el('div', { class: 'bulk-rows' });
    for (const g of groups) {
        const sel = el('select', { class: 'select sm' }, el('option', { value: '' }, 'Pilih pos…'),
            META.positions.map((p) => el('option', { value: p.key }, `${p.name}${g.log_no === null ? '' : ` (kode ${p.base + g.log_no})`}`)));
        sels.push({ g, sel });
        rows.append(el('div', { class: `bulk-row${!g.dir && g.files.length > 1 ? ' warn' : ''}` },
            el('div', { class: 'bulk-name' },
                el('b', { title: g.dir || 'file tidak berada di dalam folder' }, g.dir || '(tanpa folder)'),
                el('small', {}, `${g.log_no === null ? 'log belum dikenal' : `log ${g.log_no}`} · ${fmtInt(g.files.length)} file · ${g.files.slice(0, 3).map((f) => f.original_name).join(', ')}${g.files.length > 3 ? ' …' : ''}`),
                !g.dir && g.files.length > 1
                    ? el('small', { class: 'bulk-warn' }, icon('alert-triangle', 12),
                        ' Tidak ada folder pos — pastikan semua file ini memang dari pos yang sama; kalau campur, pilih satu per satu di tabel bawah.')
                    : null),
            sel));
    }
    const all = el('select', { class: 'select sm' }, el('option', { value: '' }, 'Samakan semua ke…'),
        META.positions.map((p) => el('option', { value: p.key }, p.name)));
    all.addEventListener('change', () => {
        if (!all.value) return;
        for (const { sel } of sels) sel.value = all.value;
    });
    const go = el('button', { class: 'btn sm btn-primary', type: 'button' }, icon('check-circle', 14), 'Terapkan ke semua grup terpilih');
    go.addEventListener('click', async () => {
        const picked = sels.filter(({ sel }) => sel.value);
        if (!picked.length) return toast('Pilih pos dulu, minimal satu grup.', 'warn');
        const total = picked.reduce((n, { g }) => n + g.files.length, 0);
        const risky = picked.filter(({ g }) => !g.dir && g.files.length > 1);
        if (risky.length) {
            const n = risky.reduce((x, { g }) => x + g.files.length, 0);
            const lanjut = await confirmDialog('File tanpa folder pos',
                `${fmtInt(n)} file tidak berada di dalam folder pos, jadi sistem tidak bisa memastikan posnya — semuanya akan `
                + 'ditetapkan ke pos yang Anda pilih. Lanjutkan hanya bila file-file itu memang dari pos yang sama.',
                { okText: 'Ya, tetapkan' });
            if (!lanjut) return;
        }
        go.disabled = true;
        busy = true;
        let done = 0;
        let okFiles = 0;
        let events = 0;
        const failed = [];
        try {
            progress('Menetapkan pos…', 1, `0 / ${fmtInt(total)} file`);
            for (const { g, sel } of picked) {
                const label = `${g.dir || '(tanpa folder)'} → ${posName(sel.value)}`;
                progress(`Menetapkan pos: ${label}`, 2 + (97 * done) / total, `${fmtInt(done)} / ${fmtInt(total)} file`);
                const r = await sendJSON('POST', '/api/trace/files/assign-bulk', { pos: sel.value, ids: g.files.map((f) => f.id) });
                okFiles += r.assigned || 0;
                events += r.events_inserted || 0;
                if (r.failed?.length) failed.push(...r.failed);
                done += g.files.length;
                progress(`Menetapkan pos: ${label}`, 2 + (97 * done) / total, `${fmtInt(done)} / ${fmtInt(total)} file`);
                logLine(r.failed?.length ? 'warn' : 'ok', `${label}: ${fmtInt(r.assigned || 0)} file masuk, ${fmtInt(r.events_inserted || 0)} catatan serial baru.`);
            }
            progress('Selesai menetapkan pos', 100, `${fmtInt(done)} / ${fmtInt(total)} file`);
            toast(`${fmtInt(okFiles)} file ditetapkan posnya, ${fmtInt(events)} catatan serial baru${failed.length ? `, ${fmtInt(failed.length)} file gagal` : ''}.`,
                failed.length ? 'warn' : 'ok', 8000);
            await afterBatch(b.id);
        } catch (e) {
            toast(e.message, 'err');
            go.disabled = false;
        } finally {
            busy = false;
            setTimeout(() => $('#upload-progress').classList.add('hidden'), 2500);
        }
    });
    box.append(el('div', { class: 'card-head' },
        el('div', {}, el('div', { class: 'card-title' }, icon('layers', 16), `Tetapkan pos sekaligus (${fmtInt(groups.length)} grup, ${fmtInt(files.length)} file)`),
            el('div', { class: 'card-sub' }, 'Isi log 0 / 1 / 2 ditulis mesin sama persis di semua pos (judul & kolomnya identik), jadi posnya tidak bisa ditebak dari nama atau isi file — cukup pilih pos per folder di sini, satu kali untuk semua filenya.')),
        el('div', { class: 'card-tools' }, all, go)));
    box.append(rows);
    return box;
}

function fileRow(f, b) {
    const notes = (f.issues || []).filter((i) => i.level !== 'info').map((i) => i.msg);
    const noteCell = el('td', { class: 'wrap note' }, f.status === 'butuh_pos' || f.status === 'gagal' || f.status === 'diabaikan' ? f.detect_note || '' : notes.join(' · '));
    if (f.status === 'butuh_pos') {
        const sel = el('select', { class: 'select sm' }, el('option', { value: '' }, 'Pilih pos…'), META.positions.map((p) => el('option', { value: p.key }, `${p.name} (kode ${p.base + (f.log_no ?? 0)})`)));
        const btn = el('button', { class: 'btn sm btn-primary', type: 'button' }, 'Simpan');
        btn.addEventListener('click', async () => {
            if (!sel.value) return toast('Pilih pos dulu.', 'warn');
            btn.disabled = true;
            try {
                const r = await sendJSON('POST', `/api/trace/files/${f.id}/assign`, { pos: sel.value });
                toast(`${f.original_name} → ${r.file.standard_name} (kode ${r.file.code}).`);
                await afterBatch(b.id);
            } catch (e) {
                toast(e.message, 'err');
                btn.disabled = false;
            }
        });
        noteCell.append(el('div', { style: { display: 'flex', gap: '6px', marginTop: '6px' } }, sel, btn));
    }
    const name = el('td', {}, f.standard_name ? el('div', { class: 'std-name' }, f.standard_name) : null, el('div', { class: 'orig-name', title: f.relative_path || '' }, f.relative_path || f.original_name));
    if (f.standard_name) {
        name.append(el('a', { class: 'note', href: `/api/trace/files/${f.id}/download`, title: 'Unduh file standar (sudah di-rename + kolom kode)' }, ' ⤓ unduh'));
    }
    return el('tr', {},
        el('td', {}, statusChip(f.status)),
        el('td', {}, codeBadge(f.station_code, f.pos_key)),
        name,
        el('td', { class: 'note' }, f.detect_method || '–'),
        el('td', { class: 'r' }, f.status === 'ok' ? `${fmtInt(f.rows_inserted)}${f.rows_duplicate ? ` (+${fmtInt(f.rows_duplicate)} dup)` : ''}` : '–'),
        el('td', { class: 'note' }, f.part_date_from ? (f.part_date_from === f.part_date_to ? dmy(f.part_date_from) : `${dmy(f.part_date_from)} – ${dmy(f.part_date_to)}`) : '–'),
        noteCell);
}

/* ======================================================================= 02 TRACING */
async function runTrace(q, date) {
    q = (q ?? $('#trace-q').value).trim();
    const box = clear($('#trace-result'));
    if (!q) return toast('Ketik serial number dulu.', 'warn');
    box.append(el('div', { class: 'note' }, el('span', { class: 'spinner' }), ' Mencari…'));
    try {
        const isDc = /^dc\s*[:=]?\s*\d+$/i.test(q);
        if (isDc) {
            // DC code bisa milik banyak serial -> tampilkan daftarnya dulu
            const { data } = await getJSON('/api/trace/search', { q });
            clear(box);
            if (!data.length) return box.append(el('div', { class: 'callout' }, icon('info', 16), `"${q}" tidak ditemukan di database.`));
            if (data.length === 1) return renderTrace(await getJSON('/api/trace/serial', { date: data[0].date, serial: data[0].serial }));
            box.append(el('div', { class: 'card-sub', style: { marginBottom: '8px' } }, `${data.length} serial memakai ${q} — pilih salah satu:`), choiceTable(data));
            return;
        }
        renderTrace(await getJSON('/api/trace/serial', date ? { date, serial: q } : { serial: q }));
    } catch (e) {
        clear(box).append(el('div', { class: 'callout' }, icon('alert-octagon', 16), e.message));
    }
}

/* Kartu "kunjungan": 1 serial bisa jalan di banyak tanggal (nomor 4 digit mengulang tiap hari). */
function visitCards(t) {
    if (!t.visits?.length) return null;
    const wrap = el('div', { class: 'visits' });
    t.visits.forEach((v, i) => {
        const active = v.date === t.date;
        const card = el('button', { type: 'button', class: `visit${active ? ' on' : ''}`, 'aria-pressed': String(active) },
            el('div', { class: 'v-top' }, el('b', {}, dmy(v.date)), i === 0 ? el('span', { class: 'chip chip-info' }, 'terbaru') : null,
                v.split ? el('span', { class: 'chip chip-set' }, 'lewat tengah malam') : null),
            el('div', { class: 'v-sub' }, `Shift ${v.shift ?? '–'} · ${v.first_at ? v.first_at.slice(11, 19) : '–'}`),
            el('div', { class: 'v-sub note' }, `${v.codes} kode · ${fmtInt(v.events)} catatan${v.dc_codes?.length ? ` · DC ${v.dc_codes.join('/')}` : ''}`));
        if (!active) card.addEventListener('click', () => openTrace(v.date, t.serial));
        wrap.append(card);
    });
    return el('div', { class: 'visits-wrap' },
        el('div', { class: 'card-sub' }, t.visits.length > 1
            ? `Serial ${t.serial} tercatat di ${t.visits.length} tanggal (nomor 4 digit mengulang tiap hari). Yang terbuka: ${dmy(t.date)} — klik kartu lain untuk tanggal lain.`
            : `Serial ${t.serial} hanya tercatat di 1 tanggal: ${dmy(t.date)}.`),
        wrap);
}

function choiceTable(data) {
    return el('div', { class: 'table-wrap' }, el('table', { class: 'tbl' },
        el('thead', {}, el('tr', {}, ...['Tanggal QR', 'Serial', 'DC code', 'Shift', 'Jam pertama'].map((h) => el('th', {}, h)), el('th', { class: 'r' }, 'Kode tercatat'), el('th', { class: 'r' }, 'Jumlah catatan'))),
        el('tbody', {}, data.map((d) => {
            const tr = el('tr', { class: 'clickable' }, el('td', {}, el('b', {}, dmy(d.date))), el('td', {}, el('b', {}, d.serial)), el('td', {}, d.dc_code ?? '–'),
                el('td', {}, d.shift ? `Shift ${d.shift}` : '–'), el('td', {}, d.first_at ? d.first_at.slice(11, 19) : '–'), el('td', { class: 'r' }, fmtInt(d.codes)), el('td', { class: 'r' }, fmtInt(d.events)));
            tr.addEventListener('click', () => openTrace(d.date, d.serial));
            return tr;
        }))));
}

export async function openTrace(date, serial) {
    $('#trace-q').value = serial;
    $('#tracing').scrollIntoView({ behavior: 'smooth', block: 'start' });
    const box = clear($('#trace-result'));
    box.append(el('div', { class: 'note' }, el('span', { class: 'spinner' }), ' Memuat…'));
    try {
        renderTrace(await getJSON('/api/trace/serial', date ? { date, serial } : { serial }));
    } catch (e) {
        clear(box).append(el('div', { class: 'callout' }, e.message));
    }
}

const ALERT_TAG = { A: 'TIDAK LEWAT', B: 'DATA TIDAK ADA', NG: 'DIULANG', NGULANG: 'NG → DIULANG', NGLOLOS: 'NG LOLOS', DC: 'DC', JAM: 'JAM', QR: 'QR JANGGAL' };

async function renderTrace(t) {
    const box = clear($('#trace-result'));
    if (!t.found) {
        box.append(el('div', { class: 'callout' }, icon('info', 16), `Serial ${t.serial} tidak ditemukan di database sama sekali. Pastikan log tanggalnya sudah diupload.`));
        if (t.other_dates?.length) box.append(el('div', { class: 'card-sub', style: { margin: '10px 0 6px' } }, 'Serial yang sama di tanggal lain:'), choiceTable(t.other_dates));
        return;
    }
    append(box, [visitCards(t)]);
    const q = t.analysis?.overall?.quality || 'none';
    box.append(el('div', { class: `trace-summary q-${q}` }, icon('git-branch', 18), ' ', t.summary));
    // alur pos: kotak berwarna + panah (selisih antar pos), kotak kode & pos bisa diklik
    const betweenBtn = el('button', { class: 'btn sm btn-primary', type: 'button' }, icon('activity', 14), 'Selisih antar pos & resume lengkap');
    betweenBtn.addEventListener('click', () => openBetweenPopup(t));
    box.append(el('div', { class: 'flow-wrap' }, renderFlow(t)),
        el('div', { class: 'flow-foot' },
            el('span', { class: 'note' }, `DC code: ${t.dc_codes.join(', ') || '–'} · Shift ${t.shift ?? '–'} · ${fmtInt(t.events_total)} catatan · `,
                `total ${t.analysis?.between?.total != null ? Math.round(t.analysis.between.total / 6) / 10 : '–'} menit · `,
                el('b', {}, 'arahkan kursor ke kotak untuk ringkasan, klik untuk detail')),
            betweenBtn),
        qLegend(), kindLegend());
    // selisih timbangan final W1 log 3 & W2 log 3 (antar cycle & W2 − W1)
    append(box, [weightPanel(t)]);
    // penjelasan & peringatan (status log mesin yang sudah diketahui dipisah, tidak mengganggu)
    const real = t.alerts.filter((a) => !a.known);
    const known = t.alerts.filter((a) => a.known);
    if (real.length) {
        box.append(el('div', { class: 'card-sub', style: { margin: '10px 0 6px' } }, 'Penjelasan & peringatan'),
            alertList(real.map((a) => ({ ...a, tag: ALERT_TAG[a.type] || a.type }))));
    }
    if (known.length) {
        box.append(el('details', { class: 'rules', style: { marginTop: '8px' } }, el('summary', { class: 'note' }, `${known.length} catatan status log di mesin (perbaikan / belum aktif / tanpa serial by design)`),
            alertList(known.map((a) => ({ ...a, tag: a.type })))));
    }
    // tabel format Data Logging (Tracking) untuk serial ini
    const trkBox = el('div', { class: 'table-wrap' }, el('div', { class: 'note' }, el('span', { class: 'spinner' }), ' Memuat tabel…'));
    box.append(el('div', { class: 'card-sub', style: { margin: '14px 0 6px' } },
        `Tabel tracking serial ${t.serial} (format Data Logging) · tanggal QR ${dmy(t.date)} · Shift ${t.shift ?? '–'}`), trkBox);
    getJSON('/api/trace/table', { date: t.date, q: t.serial, per_page: 10 })
        .then((d) => {
            clear(trkBox).append(buildTrackingTable(d, { positions: META.positions, onSerial: openTrace }));
        })
        .catch((e) => clear(trkBox).append(el('div', { class: 'note' }, e.message)));
    // tabel detail per kode
    const rows = t.codes.map((c) => {
        const times = el('div', { class: 'times' }, c.events.length ? c.events.map((e) => el('span', { class: `time-chip ${!e.clock_ok ? 'bad' : e.judgement === 'NG' ? 'ng' : ''}`, title: e.clock_ok ? e.at : `${e.at} (jam mesin salah)` }, e.clock_ok ? e.time : `${e.at.slice(0, 10)} ${e.time}`)) : '–');
        const meas = c.events.filter((e) => e.value !== null && e.value !== undefined)
            .map((e) => `${e.value}${e.upper !== null && e.upper !== undefined ? ` (${e.lower}–${e.upper}) ${e.judgement}` : ''}`).join(', ');
        const seen = new Set();
        const files = c.events.filter((e) => e.file && !seen.has(e.file) && seen.add(e.file))
            .map((e, i) => [i ? ' ' : null, stdFileLink(e.file, e.file_id)]);
        return el('tr', { class: c.events.length ? '' : 'dim' },
            el('td', {}, el('span', { class: `qbox q-${c.n ? c.quality : 'none'}` }, String(c.code))), el('td', {}, el('b', {}, c.pos)), el('td', {}, c.log_label), el('td', {}, times),
            el('td', {}, [...new Set(c.events.map((e) => e.dc).filter((v) => v !== null && v !== undefined))].join(', ') || '–'),
            el('td', { class: 'note' }, meas || '–'), el('td', {}, files.length ? files : '–'),
            el('td', { class: 'wrap note', style: { whiteSpace: 'normal', minWidth: '260px' } }, c.explain || c.reason || ''));
    });
    box.append(el('details', { class: 'rules', style: { marginTop: '12px' } }, el('summary', {}, icon('table', 15), ' Detail per kode pos & log mesin'),
        el('div', { class: 'table-wrap', style: { marginTop: '8px' } }, el('table', { class: 'tbl' },
            el('thead', {}, el('tr', {}, ...['Kode', 'Pos', 'Log mesin', 'Jam', 'DC', 'Nilai (batas) hasil', 'File standar', 'Penjelasan'].map((h) => el('th', {}, h)))),
            el('tbody', {}, rows)))));
}

/* ------------------------------------------------------------------ drill */
let drillState = { code: null, shift: '', mode: 'ada', page: 1 };
function renderDrillGrid() {
    const grid = clear($('#drill-grid'));
    grid.append(el('div', {}), ...[0, 1, 2, 3].map((n) => el('div', { class: 'h' }, ['Barcode', 'Request', 'Completed', 'Proses'][n] + ` (Log ${n})`)));
    for (const p of META.positions) {
        grid.append(el('div', { class: 'p' }, p.name));
        for (let n = 0; n < 4; n++) {
            const code = p.base + n;
            const st = station(code);
            const cnt = META.counts?.[code];
            const noData = !st || (st.files_serial === 0);
            const btn = el('button', { type: 'button', class: `drill-btn ${drillState.code === code ? 'active' : ''} ${noData ? 'nodata' : ''}`, title: st?.description || '' },
                el('b', {}, String(code)), el('small', {}, noData ? (st?.files_no_serial ? 'tanpa serial' : 'tidak ada log') : `${fmtInt(cnt ?? 0)} serial`));
            btn.addEventListener('click', () => {
                drillState = { ...drillState, code, page: 1 };
                renderDrillGrid();
                loadDrill();
            });
            grid.append(btn);
        }
    }
}

async function loadDrill() {
    const box = clear($('#drill-result'));
    if (!drillState.code) return;
    const st = station(drillState.code);
    if (st && st.files_serial === 0 && drillState.mode === 'ada') {
        box.append(el('div', { class: 'callout' }, icon('info', 16), st.files_no_serial
            ? `Kode ${st.code} (${st.pos} ${st.log_label}): file lognya ada (${st.files_no_serial} file) tetapi tidak punya kolom serial${st.description ? ` — ${st.description}` : ''}. Tidak ada serial yang bisa ditampilkan.`
            : `Kode ${st.code} (${st.pos} ${st.log_label}): belum ada file log yang diupload / folder kosong.`));
        return;
    }
    box.append(el('div', { class: 'note' }, el('span', { class: 'spinner' }), ' Memuat…'));
    try {
        const d = await getJSON('/api/trace/drill', { code: drillState.code, date: $('#drill-date').value, shift: drillState.shift, mode: drillState.mode, page: drillState.page, per_page: 50 });
        clear(box);
        box.append(el('div', { class: 'toolbar', style: { justifyContent: 'space-between', marginBottom: '8px' } },
            el('div', {}, codeBadge(d.code), ' ', el('b', {}, `${st?.pos} · ${st?.log_label}`), el('span', { class: 'note' }, ` — ${fmtInt(d.total)} serial ${d.mode === 'tidak' ? 'TIDAK tercatat' : 'tercatat'} di kode ini, tanggal QR ${dmy(d.date)}`))));
        box.append(el('div', { class: 'table-wrap', style: { maxHeight: '380px' } }, el('table', { class: 'tbl' },
            el('thead', {}, el('tr', {}, ...['#', 'Serial', 'DC code', 'Shift', 'Jam pertama', 'Jam terakhir', 'Jumlah catatan'].map((h) => el('th', {}, h)))),
            el('tbody', {}, d.rows.length ? d.rows.map((r, i) => {
                const tr = el('tr', { class: 'clickable', title: 'Klik untuk tracing serial ini' },
                    el('td', { class: 'muted' }, String((d.page - 1) * 50 + i + 1)), el('td', {}, el('b', {}, r.serial)), el('td', {}, r.dc_code ?? '–'),
                    el('td', {}, r.shift ? `Shift ${r.shift}` : '–'), el('td', {}, r.first_at ? r.first_at.slice(11, 19) : '–'),
                    el('td', {}, r.last_at ? r.last_at.slice(11, 19) : '–'),
                    el('td', {}, String(r.count), r.count > 1 ? el('span', { class: 'rep-badge' }, 'diulang') : null));
                tr.addEventListener('click', () => openTrace(d.date, r.serial));
                return tr;
            }) : el('tr', {}, el('td', { colspan: 7, class: 'tbl-empty' }, 'Tidak ada serial.'))))));
        const prev = el('button', { class: 'btn sm', type: 'button', disabled: d.page <= 1 }, icon('chevron-left', 14));
        const next = el('button', { class: 'btn sm', type: 'button', disabled: d.page >= d.last_page }, icon('chevron-right', 14));
        prev.addEventListener('click', () => { drillState.page--; loadDrill(); });
        next.addEventListener('click', () => { drillState.page++; loadDrill(); });
        box.append(el('div', { class: 'pager' }, el('span', {}, `Halaman ${d.page} / ${d.last_page}`), el('div', { class: 'btns' }, prev, next)));
    } catch (e) {
        clear(box).append(el('div', { class: 'callout' }, e.message));
    }
}

function initTracing() {
    $('#trace-go').addEventListener('click', () => runTrace());
    $('#trace-q').addEventListener('keydown', (e) => e.key === 'Enter' && runTrace());
    $('#drill-date').addEventListener('change', async () => {
        await loadMeta($('#drill-date').value);
        renderDrillGrid();
        loadDrill();
    });
    const segs = (id, key) => $$(`${id} button`).forEach((b) => b.addEventListener('click', () => {
        $$(`${id} button`).forEach((x) => x.classList.toggle('active', x === b));
        drillState = { ...drillState, [key]: b.dataset.v, page: 1 };
        loadDrill();
    }));
    segs('#drill-shift', 'shift');
    segs('#drill-mode', 'mode');
}

/* ======================================================================= 03 TABEL TRACKING */
const hiddenPos = new Set();
let trkPage = 1;
let trkTimer = null;
let trkSeq = 0;                           // nomor permintaan: hasil yang datang terlambat diabaikan
/** null = ikuti default server (tanggal terakhir yang ada datanya), 'all' = semua tanggal, selain itu = tanggal pilihan. */
let trkDate = null;

// tanpa dropdown: kosong = tanggal terakhir; ada serial = tanggal terakhir serial itu, tanggal lain lewat kartu
function trkParams() {
    const p = { q: $('#trk-q').value.trim(), sort: 'first' };
    if (trkDate === 'all') p.all_dates = '1';
    else if (trkDate) p.date = trkDate;
    return p;
}

async function loadTable(page = trkPage) {
    trkPage = page;
    const seq = ++trkSeq;
    const wrap = $('#trk-table');
    wrap.classList.add('chart-loading');
    try {
        const d = await getJSON('/api/trace/table', { ...trkParams(), page, per_page: 50 });
        if (seq !== trkSeq) return;       // sudah ada klik/ketikan yang lebih baru
        renderTableSummary(d);
        renderTrkDates(d);
        renderTable(d);
    } catch (e) {
        if (seq === trkSeq) toast(`Tabel gagal dimuat: ${e.message}`, 'err');
    } finally {
        if (seq === trkSeq) wrap.classList.remove('chart-loading');
    }
}

function renderTableSummary(d) {
    const s = d.summary;
    const box = clear($('#trk-summary'));
    append(box, [
        el('span', { class: 'chip chip-muted' }, `${fmtInt(s.serials)} serial · ${d.date ? `tanggal QR ${dmy(d.date)}` : `semua tanggal sekaligus (${s.dates} tanggal QR)`}`),
        el('span', { class: 'chip chip-info' }, `Shift 1: ${fmtInt(s.shift1)}`),
        el('span', { class: 'chip chip-info' }, `Shift 2: ${fmtInt(s.shift2)}`),
        s.ng ? el('span', { class: 'chip chip-ng' }, icon('alert-octagon', 12), `Ada nilai NG: ${fmtInt(s.ng)}`) : null,
        s.repeats ? el('span', { class: 'chip chip-okstar' }, icon('alert-triangle', 12), `Ada pengulangan: ${fmtInt(s.repeats)}`) : null,
        ...s.stopped.filter((p) => p.stopped).map((p) => el('span', { class: 'chip chip-set' }, `Terakhir di ${p.name}: ${fmtInt(p.stopped)}`)),
        s.from ? el('span', { class: 'note' }, `${fmtDT(s.from)} s.d. ${fmtDT(s.to)}`) : null,
    ]);
    const req = d.requested?.length || 0;
    $('#trk-q-info').textContent = req > 1 ? `${req} serial dicari · ${req - (d.not_found?.length || 0)} ditemukan` : '';
}

/**
 * Kartu pilihan tanggal di atas tabel: 1 serial bisa jalan di banyak tanggal, dan menampilkan
 * semuanya sekaligus bikin analisa campur aduk — jadi tabel cuma menampilkan 1 tanggal.
 */
function renderTrkDates(d) {
    const box = clear($('#trk-dates'));
    const dates = d.dates || [];
    if (!dates.length) return;
    const wrap = el('div', { class: 'visits' });
    if (dates.length > 1) {
        const total = dates.reduce((a, v) => a + v.serials, 0);
        const on = !!d.all_dates;
        const all = el('button', { type: 'button', class: `visit${on ? ' on' : ''}`, 'aria-pressed': String(on) },
            el('div', { class: 'v-top' }, el('b', {}, 'Semua tanggal'), el('span', { class: 'chip chip-muted' }, `${dates.length} tanggal`)),
            el('div', { class: 'v-sub' }, `${fmtInt(total)} baris sekaligus`),
            el('div', { class: 'v-sub note' }, 'Dipakai kalau memang mau dibandingkan'));
        if (!on) {
            all.addEventListener('click', () => {
                trkDate = 'all';
                loadTable(1);
            });
        }
        wrap.append(all);
    }
    dates.forEach((v, i) => {
        const on = !d.all_dates && v.date === d.date;
        const card = el('button', { type: 'button', class: `visit${on ? ' on' : ''}`, 'aria-pressed': String(on) },
            el('div', { class: 'v-top' }, el('b', {}, dmy(v.date)), i === 0 ? el('span', { class: 'chip chip-info' }, 'terbaru') : null),
            el('div', { class: 'v-sub' }, `Shift ${v.shift ?? '–'} · ${v.first_at ? v.first_at.slice(11, 19) : '–'}`),
            el('div', { class: 'v-sub note' }, `${fmtInt(v.serials)} serial · ${v.codes} kode · ${fmtInt(v.events)} catatan${v.dc_codes?.length ? ` · DC ${v.dc_codes.join('/')}` : ''}`));
        if (!on) {
            card.addEventListener('click', () => {
                trkDate = v.date;
                loadTable(1);
            });
        }
        wrap.append(card);
    });
    const req = d.requested?.length || 0;
    const what = req > 1 ? `${req} serial yang dicari` : `Serial ${$('#trk-q').value.trim()}`;
    box.append(el('div', { class: 'visits-wrap', style: { marginBottom: '10px' } },
        el('div', { class: 'card-sub' }, dates.length > 1
            ? `${what} tercatat di ${dates.length} tanggal QR. Tabel menampilkan ${d.all_dates ? 'semua tanggal' : dmy(d.date)} — klik kartu untuk pindah tanggal.`
            : `${what} hanya tercatat di 1 tanggal: ${dmy(dates[0].date)}.`),
        wrap));
}

function renderTable(d) {
    const posList = META.positions.filter((p) => !hiddenPos.has(p.key));
    clear($('#trk-notfound')).append(notFoundNote(d) || '');
    clear($('#trk-table')).append(buildTrackingTable(d, { positions: posList, onSerial: openTrace, startNo: (d.page - 1) * d.per_page + 1 }));
    const pager = clear($('#trk-pager'));
    const prev = el('button', { class: 'btn sm', type: 'button', disabled: d.page <= 1 }, icon('chevron-left', 14), 'Sebelumnya');
    const next = el('button', { class: 'btn sm', type: 'button', disabled: d.page >= d.last_page }, 'Berikutnya', icon('chevron-right', 14));
    prev.addEventListener('click', () => loadTable(d.page - 1));
    next.addEventListener('click', () => loadTable(d.page + 1));
    pager.append(el('span', {}, `${fmtInt(d.total)} serial · halaman ${d.page} / ${d.last_page}`), el('div', { class: 'btns' }, prev, next));
}

function initTable() {
    const cols = clear($('#trk-cols'));
    for (const p of META.positions) {
        const b = el('button', { class: 'tool-chip active', type: 'button' }, p.name);
        b.addEventListener('click', () => {
            hiddenPos.has(p.key) ? hiddenPos.delete(p.key) : hiddenPos.add(p.key);
            b.classList.toggle('active', !hiddenPos.has(p.key));
            loadTable();
        });
        cols.append(b);
    }
    clear($('#trk-legend')).append(qLegend(), kindLegend());
    const q = $('#trk-q');
    const grow = () => {
        q.rows = Math.min(5, Math.max(1, q.value.split('\n').length));
    };
    q.addEventListener('input', () => {
        grow();
        trkDate = null;                       // ganti serial -> balik ke tanggal terakhir serial itu
        clearTimeout(trkTimer);
        trkTimer = setTimeout(() => loadTable(1), 450);
    });
    q.addEventListener('paste', () => setTimeout(grow, 0));
    $('#trk-export').addEventListener('click', () => {
        const p = trkParams();
        if (!p.date && !p.q) return toast('Ketik serial yang dicari dulu.', 'warn');
        const u = new URL('/api/trace/export', window.location.origin);
        Object.entries(p).forEach(([k, v]) => v && u.searchParams.set(k, v));
        downloadFile(u.toString(), p.q ? 'Menyiapkan Excel untuk serial yang dicari…' : 'Menyiapkan Excel 1 tanggal penuh (bisa ±30 detik)…');
    });
}

/* ======================================================================= 04 RIWAYAT */
let histTab = 'trace';
let histPage = 1;
async function loadHistory(page = histPage) {
    histPage = page;
    const tbl = clear($('#history-table'));
    const pager = clear($('#history-pager'));
    try {
        if (histTab === 'trace') {
            const d = await getJSON('/api/trace/batches', { page, per_page: 10 });
            tbl.append(el('thead', {}, el('tr', {}, ...['#', 'Upload', 'Waktu', 'Jenis', 'File masuk', 'Tanpa serial', 'Perlu pos', 'Dilewati', 'Catatan serial baru', 'Tanggal QR', 'Durasi', 'Status', ''].map((h) => el('th', {}, h)))),
                el('tbody', {}, d.data.length ? d.data.map((b) => {
                    const view = el('button', { class: 'btn xs', type: 'button' }, icon('eye', 13), 'Lihat');
                    view.addEventListener('click', async () => {
                        clear(consoleEl());
                        await afterBatch(b.id);
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    });
                    const del = el('button', { class: 'btn xs btn-danger', type: 'button' }, icon('trash', 13), 'Hapus');
                    del.addEventListener('click', () => deleteBatch(b));
                    const st = { done: ['chip-ok', 'Selesai'], needs_input: ['chip-okstar', 'Perlu pilih pos'], processing: ['chip-info', 'Proses'], uploading: ['chip-muted', 'Upload'], failed: ['chip-ng', 'Gagal'], deleting: ['chip-ng', 'Hapus terputus — klik Hapus lagi'] }[b.status] || ['chip-muted', b.status];
                    return el('tr', {},
                        el('td', { class: 'muted' }, String(b.id)), el('td', {}, el('b', {}, b.label)), el('td', {}, fmtDT(b.created_at)), el('td', {}, b.mode),
                        el('td', { class: 'r' }, `${fmtInt(b.files_ok)} / ${fmtInt(b.files_total)}`), el('td', { class: 'r' }, fmtInt(b.files_no_serial)),
                        el('td', { class: 'r' }, fmtInt(b.files_need_pos)), el('td', { class: 'r' }, fmtInt(b.files_ignored)), el('td', { class: 'r' }, fmtInt(b.events_inserted)),
                        el('td', {}, b.part_date_from ? `${dmy(b.part_date_from)} – ${dmy(b.part_date_to)}` : '–'),
                        el('td', { class: 'r' }, b.duration_ms ? `${(b.duration_ms / 1000).toFixed(1)} s` : '–'),
                        el('td', {}, el('span', { class: `chip ${st[0]}` }, st[1])),
                        el('td', {}, el('div', { style: { display: 'flex', gap: '6px' } }, view, del)));
                }) : el('tr', {}, el('td', { colspan: 13, class: 'tbl-empty' }, 'Belum ada upload log mesin.'))));
            pagerButtons(pager, d.meta, `${fmtInt(d.meta.total)} upload`);
        } else {
            const d = await getJSON('/api/uploads', { page, per_page: 10 });
            tbl.append(el('thead', {}, el('tr', {}, ...['#', 'File', 'Ukuran', 'Diupload', 'Status', 'Baris valid', 'Baru', 'Periode data'].map((h) => el('th', {}, h)))),
                el('tbody', {}, d.data.length ? d.data.map((u) => el('tr', {},
                    el('td', { class: 'muted' }, String(u.id)), el('td', {}, el('b', {}, u.file)), el('td', {}, fmtBytes(u.size)), el('td', {}, fmtDT(u.created_at)),
                    el('td', {}, el('span', { class: `chip ${u.status === 'done' ? 'chip-ok' : u.status === 'failed' ? 'chip-ng' : 'chip-okstar'}` }, u.status === 'done' ? 'Selesai' : u.status === 'failed' ? 'Gagal' : 'Proses')),
                    el('td', { class: 'r' }, fmtInt(u.rows_valid)), el('td', { class: 'r' }, fmtInt(u.rows_inserted)),
                    el('td', {}, u.date_from ? `${fmtDT(u.date_from)} → ${fmtDT(u.date_to)}` : '–'))) : el('tr', {}, el('td', { colspan: 8, class: 'tbl-empty' }, 'Belum ada data kamera.'))));
            pagerButtons(pager, d.meta, `${fmtInt(d.meta.total)} file kamera (masuk ke Monitoring & Analisa)`);
        }
    } catch (e) {
        toast(`Riwayat gagal dimuat: ${e.message}`, 'err');
    }
}

function pagerButtons(pager, m, text) {
    const prev = el('button', { class: 'btn sm', type: 'button', disabled: m.page <= 1 }, icon('chevron-left', 14));
    const next = el('button', { class: 'btn sm', type: 'button', disabled: m.page >= m.last_page }, icon('chevron-right', 14));
    prev.addEventListener('click', () => loadHistory(m.page - 1));
    next.addEventListener('click', () => loadHistory(m.page + 1));
    pager.append(el('span', {}, `${text} · halaman ${m.page}/${m.last_page}`), el('div', { class: 'btns' }, prev, next));
}

async function deleteBatch(b) {
    const ok = await confirmDialog('Hapus upload?', `Upload #${b.id} "${b.label}" beserta ${fmtInt(b.events_inserted)} catatan serialnya akan dihapus dari database (file standar ikut dihapus). Tindakan ini tidak bisa dibatalkan.`, { okText: 'Hapus', danger: true });
    if (!ok) return;

    // Jendela progres: tidak bisa ditutup sampai proses selesai / gagal.
    const STAGES = [
        [0, 'Menghitung data yang akan dihapus'],
        [5, 'Menghapus catatan serial dari database'],
        [80, 'Menghapus data file & riwayat upload'],
        [88, 'Menghapus file mentah & file standar di server'],
        [92, 'Memproses ulang upload lain yang berisi file sama'],
    ];
    const bar = el('span');
    const pctEl = el('b', {}, '0%');
    const stageEl = el('span', {}, 'Menghubungi server…');
    const stageRows = STAGES.map(([, label]) => el('li', { class: 'del-step' }, el('span', { class: 'del-ic' }), el('span', {}, label)));
    const note = el('div', { class: 'del-note' });
    const closeBtn = el('button', { class: 'btn', type: 'button', hidden: true, onclick: closeModal }, 'Tutup');
    const box = openModal(`Menghapus upload #${b.id}`, el('div', {},
        el('p', { class: 'del-sub' }, `"${b.label}" · ${fmtInt(b.files_total)} file · ${fmtInt(b.events_inserted)} catatan serial`),
        el('div', { class: 'up-progress', style: { marginTop: '0' } }, el('div', { class: 'row' }, stageEl, pctEl), el('div', { class: 'bar' }, bar)),
        el('ul', { class: 'del-steps' }, stageRows),
        note,
        el('div', { style: { display: 'flex', justifyContent: 'flex-end', marginTop: '14px' } }, closeBtn),
    ), { width: 520, locked: true });

    let reprocessed = false; // tahap 5 hanya terjadi kalau ada upload lain berisi file yang sama
    const setStage = (pct, failed = false) => {
        let cur = 0;
        STAGES.forEach(([from], i) => {
            if (pct >= from) cur = i;
        });
        if (pct >= 92 && pct < 100) reprocessed = true;
        stageRows.forEach((li, i) => {
            let state = i < cur ? 'done' : i === cur ? (failed ? 'fail' : 'active') : 'wait';
            if (pct >= 100) state = i === 4 && !reprocessed ? 'skip' : 'done';
            li.className = `del-step ${state}`;
            const ic = clear(li.firstChild);
            if (state === 'done') ic.append(icon('check-circle', 15));
            else if (state === 'active') ic.append(el('span', { class: 'spinner' }));
            else if (state === 'fail') ic.append(icon('alert-octagon', 15));
        });
    };
    const set = (pct, msg) => {
        const p = Math.max(0, Math.min(100, Math.round(pct)));
        bar.style.width = `${p}%`;
        pctEl.textContent = `${p}%`;
        if (msg) stageEl.textContent = msg;
        setStage(p);
    };
    set(0, 'Menghubungi server…');

    let result = null;
    let lastPct = 0;
    try {
        await postNDJSON(`/api/trace/batches/${b.id}`, (m) => {
            if (m.type === 'progress') {
                lastPct = m.pct ?? lastPct;
                set(lastPct, m.msg);
            } else if (m.type === 'result') result = m;
        }, { method: 'DELETE' });
        if (!result) throw new Error('Koneksi ke server terputus sebelum proses selesai. Cek tabel riwayat; kalau upload ini masih ada, klik Hapus lagi.');
        if (!result.ok) throw new Error(result.error || 'Server gagal menghapus.');
        set(100, 'Selesai — data berhasil dihapus');
        bar.style.background = '#22c55e';
        const re = result.reprocessed_batches?.length ? ` Upload #${result.reprocessed_batches.join(', #')} diproses ulang karena berisi file yang sama.` : '';
        note.className = 'del-note ok';
        append(note, [icon('check-circle', 16), el('span', {}, `Upload #${b.id} "${b.label}" berhasil dihapus: ${fmtInt(result.files)} file dan ${fmtInt(result.events)} catatan serial (${((result.duration_ms || 0) / 1000).toFixed(1)} detik).${re} Silakan upload ulang bila perlu.`)]);
        toast(`Upload #${b.id} berhasil dihapus (${fmtInt(result.events)} catatan serial).`);
    } catch (e) {
        stageEl.textContent = 'Gagal';
        bar.style.background = '#ef4444';
        setStage(lastPct, true);
        note.className = 'del-note err';
        append(note, [icon('alert-octagon', 16), el('span', {}, `Penghapusan gagal di ${lastPct}%: ${e.message}`)]);
        toast(`Hapus upload #${b.id} gagal: ${e.message}`, 'err', 8000);
    }
    // buka kunci jendela
    $('#modal-root').dataset.locked = '';
    box.querySelector('.modal-head .icon-btn')?.removeAttribute('hidden');
    closeBtn.hidden = false;
    closeBtn.focus();
    await loadMeta().catch(() => {});
    loadHistory();
    loadTable(1);
    renderDrillGrid();
}

function initHistory() {
    $$('#hist-tabs button').forEach((b) => b.addEventListener('click', () => {
        histTab = b.dataset.t;
        $$('#hist-tabs button').forEach((x) => x.classList.toggle('active', x === b));
        loadHistory(1);
    }));
    $('#history-refresh').addEventListener('click', () => loadHistory());
}

/* ======================================================================= init */
export default async function init() {
    initDropzone();
    initTracing();
    initHistory();
    await loadMeta();
    const latest = META.dates[0]?.date;
    if (latest) {
        await loadMeta(latest);
        $('#drill-date').value = latest;
    }
    initTable();
    initChecksheet({ openSerial: openTrace });
    renderDrillGrid();
    loadTable(1);
    const hist = await getJSON('/api/trace/batches', { per_page: 1 }).catch(() => null);
    if (hist?.data?.[0]) renderBatch(await getJSON(`/api/trace/batches/${hist.data[0].id}`));
    loadHistory(1);
    const url = new URL(window.location.href);
    if (url.searchParams.get('serial')) openTrace(url.searchParams.get('date') || null, url.searchParams.get('serial'));
    if (['#history', '#checksheet', '#logging'].includes(window.location.hash)) $(window.location.hash).scrollIntoView({ block: 'start' });
}
