import { getJSON, sendJSON, uploadNDJSON } from '../lib/api.js';
import { C, segbar, legend, SET_COLORS } from '../lib/charts.js';
import { $, clear, el, icon, pageData } from '../lib/dom.js';
import { fmtBytes, fmtDT, fmtInt, fmtPct, SCOPE_LABEL } from '../lib/format.js';
import { createPartsTable } from '../lib/parts-table.js';
import { confirmDialog, statusChip, toast } from '../lib/ui.js';

const cfg = pageData('upload-config') || { maxKb: 40960, extensions: ['csv', 'txt', 'xlsx'], url: '/upload' };

/* ------------------------------------------------------------------ console */
const consoleEl = $('#console');
let consoleEmpty = true;
const logLines = [];

function logLine(level, msg, ts) {
    if (consoleEmpty) {
        clear(consoleEl);
        consoleEmpty = false;
    }
    const t = ts || new Date().toTimeString().slice(0, 8);
    const tag = { info: 'INFO', ok: 'OK', warn: 'WARN', error: 'ERROR' }[level] || 'INFO';
    consoleEl.append(el('div', { class: 'ln' }, el('span', { class: 't' }, t), el('span', { class: `lv lv-${level}` }, `[${tag}]`), el('span', { class: 'm' }, msg)));
    logLines.push(`${t} [${tag}] ${msg}`);
    consoleEl.scrollTop = consoleEl.scrollHeight;
}

function logSep() {
    if (!consoleEmpty) consoleEl.append(el('div', { class: 'sep' }));
}

$('#log-clear').addEventListener('click', () => {
    clear(consoleEl).append(el('div', { class: 'console-empty' }, 'Log dibersihkan.'));
    consoleEmpty = true;
    logLines.length = 0;
});
$('#log-copy').addEventListener('click', async () => {
    try {
        await navigator.clipboard.writeText(logLines.join('\n'));
        toast('Log disalin ke clipboard.');
    } catch {
        toast('Browser menolak akses clipboard.', 'warn');
    }
});

/* ------------------------------------------------------------------ ringkasan file */
const summaryCard = $('#summary-card');

function kvRow(k, v) {
    return el('div', {}, el('div', { class: 'k' }, k), el('div', { class: 'v' }, v));
}

function renderSummary(s, meta = {}) {
    clear(summaryCard);
    if (!s) {
        summaryCard.append(el('div', { class: 'callout' }, icon('alert-octagon', 16), meta.error || 'File gagal diproses.'));
        return;
    }
    const res = s.results || {};
    const sets = s.sets || {};
    summaryCard.append(
        el('div', { class: 'card-head' },
            el('div', {}, el('div', { class: 'card-title' }, icon('file-text', 16), s.file), el('div', { class: 'card-sub' }, `Upload #${s.upload_id} · ${fmtBytes(s.size)} · ${s.format}`))),
        el('div', { class: 'kv' },
            kvRow('Baris data', fmtInt(s.rows_total)),
            kvRow('Valid', fmtInt(s.rows_valid)),
            kvRow('Baris baru disimpan', fmtInt(s.rows_inserted)),
            kvRow('Duplikat · dilewati', `${fmtInt(s.rows_duplicate)} · ${fmtInt(s.rows_skipped)}`),
            kvRow('Mulai', fmtDT(s.date_from)),
            kvRow('Selesai', fmtDT(s.date_to)),
        ),
        el('div', { class: 'hr' }),
        el('div', { class: 'card-sub', style: { marginBottom: '6px' } }, 'Hasil hitung ulang'),
        segbar([
            { label: 'OK', value: res.OK || 0, color: C.good },
            { label: 'OK*', value: res['OK*'] || 0, color: C.warning, darkText: true },
            { label: 'NG', value: res.NG || 0, color: C.critical },
            { label: 'Tidak terhitung', value: res.unknown || 0, color: '#475569' },
        ]),
        legend([
            { type: 'rect', color: C.good, label: `OK ${fmtInt(res.OK || 0)}` },
            { type: 'rect', color: C.warning, label: `OK* ${fmtInt(res['OK*'] || 0)}` },
            { type: 'rect', color: C.critical, label: `NG ${fmtInt(res.NG || 0)}` },
        ]),
        el('div', { class: 'card-sub', style: { margin: '12px 0 6px' } }, 'Routing SET'),
        segbar([1, 2, 3, 4].map((k, i) => ({ label: `SET ${k}`, value: sets[String(k)] || 0, color: SET_COLORS[i], darkText: i === 3 }))),
        legend([1, 2, 3, 4].map((k, i) => ({ type: 'rect', color: SET_COLORS[i], label: `SET ${k} ${fmtInt(sets[String(k)] || 0)}` }))),
        el('div', { class: 'hr' }),
        el('div', { class: 'card-sub', style: { marginBottom: '6px' } }, 'Per tanggal produksi'),
        el('div', { class: 'table-wrap' }, el('table', { class: 'tbl' },
            el('thead', {}, el('tr', {}, el('th', {}, 'Tanggal'), el('th', { class: 'r' }, 'Shift 1'), el('th', { class: 'r' }, 'Shift 2'))),
            el('tbody', {}, (s.prod_days || []).map((d) => el('tr', {}, el('td', {}, fmtDT(d.date)), el('td', { class: 'r' }, fmtInt(d.shift1)), el('td', { class: 'r' }, fmtInt(d.shift2))))),
        )),
    );
    if (s.analysis?.length) {
        const wrap = el('div', { style: { display: 'flex', flexDirection: 'column', gap: '6px' } });
        for (const a of s.analysis) {
            wrap.append(el('a', { href: `/analysis?date=${a.prod_date}`, class: 'finding-mini', style: { display: 'flex', justifyContent: 'space-between', gap: '8px', alignItems: 'center' } },
                el('span', {}, el('b', {}, `${fmtDT(a.prod_date)} · ${SCOPE_LABEL[a.scope]}`), ` — ${fmtInt(a.parts_count)} part, ${a.anomaly_count} temuan`),
                statusChip(a.status)));
        }
        summaryCard.append(el('div', { class: 'card-sub', style: { margin: '12px 0 6px' } }, 'Hasil auto analysis'), wrap);
    }
    if (s.missing_tools?.length) {
        summaryCard.append(el('div', { class: 'note', style: { marginTop: '10px' } }, el('b', {}, 'Tool tanpa kolom: '), s.missing_tools.join(', ')));
    }
    if (s.ignored?.length) {
        summaryCard.append(el('div', { class: 'note', style: { marginTop: '6px' } }, el('b', {}, 'Kolom diabaikan: '), s.ignored.join(', ')));
    }
}

/* ------------------------------------------------------------------ data logging */
const table = createPartsTable($('#parts-table'));
const scopeLabel = $('#logging-scope');

function showUploadData(id, file) {
    scopeLabel.textContent = `Upload #${id} — ${file}`;
    return table.setBase({ upload_id: id });
}

/* ------------------------------------------------------------------ riwayat */
let histPage = 1;
async function loadHistory(page = histPage, { quiet = false } = {}) {
    histPage = page;
    const tbl = $('#history-table');
    const pager = $('#history-pager');
    let data;
    try {
        data = await getJSON('/api/uploads', { page, per_page: 10 });
    } catch (e) {
        if (!quiet) toast(`Riwayat gagal dimuat: ${e.message}`, 'err');
        return null;
    }
    clear(tbl).append(
        el('thead', {}, el('tr', {}, ...['#', 'File', 'Ukuran', 'Diupload', 'Status', 'Format', 'Baris valid', 'Baru', 'Duplikat', 'Periode data', 'Durasi', ''].map((h, i) => el('th', { class: [2, 6, 7, 8, 10].includes(i) ? 'r' : '' }, h)))),
        el('tbody', {}, data.data.length ? data.data.map((u) => {
            const status = u.status === 'done' ? el('span', { class: 'chip chip-ok' }, 'Selesai') : u.status === 'failed' ? el('span', { class: 'chip chip-ng', title: u.error || '' }, 'Gagal') : el('span', { class: 'chip chip-okstar' }, 'Proses');
            const view = el('button', { class: 'btn xs', type: 'button' }, icon('eye', 13), 'Lihat');
            view.addEventListener('click', () => viewUpload(u.id));
            const del = el('button', { class: 'btn xs btn-danger', type: 'button' }, icon('trash', 13), 'Hapus');
            del.addEventListener('click', () => deleteUpload(u));
            return el('tr', {},
                el('td', { class: 'muted' }, u.id),
                el('td', { title: u.file }, el('b', {}, u.file.length > 42 ? `${u.file.slice(0, 40)}…` : u.file),
                    u.source === 'collector' ? el('span', { class: 'chip chip-info', style: { marginLeft: '6px' }, title: 'Masuk otomatis dari folder FTP kamera (collector)' }, icon('zap', 12), 'Collector') : null),
                el('td', { class: 'r' }, fmtBytes(u.size)),
                el('td', {}, fmtDT(u.created_at)),
                el('td', {}, status),
                el('td', { class: 'muted' }, u.format || (u.error ? u.error.slice(0, 40) : '–')),
                el('td', { class: 'r' }, fmtInt(u.rows_valid)),
                el('td', { class: 'r' }, fmtInt(u.rows_inserted)),
                el('td', { class: 'r' }, fmtInt(u.rows_duplicate)),
                el('td', {}, u.date_from ? `${fmtDT(u.date_from)} → ${fmtDT(u.date_to)}` : '–'),
                el('td', { class: 'r' }, u.duration_ms ? `${(u.duration_ms / 1000).toFixed(1)} s` : '–'),
                el('td', {}, el('div', { style: { display: 'flex', gap: '6px' } }, view, del)),
            );
        }) : el('tr', {}, el('td', { colspan: 12, class: 'tbl-empty' }, 'Belum ada file yang diupload.'))),
    );
    clear(pager);
    const m = data.meta;
    const prev = el('button', { class: 'btn sm', type: 'button', disabled: m.page <= 1 }, icon('chevron-left', 14));
    const next = el('button', { class: 'btn sm', type: 'button', disabled: m.page >= m.last_page }, icon('chevron-right', 14));
    prev.addEventListener('click', () => loadHistory(m.page - 1));
    next.addEventListener('click', () => loadHistory(m.page + 1));
    pager.append(el('span', {}, `${fmtInt(m.total)} upload · halaman ${m.page}/${m.last_page}`), el('div', { class: 'btns' }, prev, next));
    return data;
}

async function viewUpload(id, { withLog = true } = {}) {
    try {
        const u = await getJSON(`/api/uploads/${id}`);
        if (withLog && u.log?.length) {
            logSep();
            logLine('info', `— Log tersimpan upload #${u.id} (${u.file}) —`);
            for (const l of u.log) logLine(l.level, l.msg, l.ts);
        }
        renderSummary(u.summary, { error: u.error });
        await showUploadData(u.id, u.file);
        $('#logging').scrollIntoView({ behavior: 'smooth', block: 'start' });
    } catch (e) {
        toast(`Gagal membuka upload: ${e.message}`, 'err');
    }
}

async function deleteUpload(u) {
    const fromCollector = u.source === 'collector' ? ' File asli di folder FTP kamera tidak dihapus — selama file itu masih ada, collector akan memprosesnya lagi pada scan berikutnya.' : '';
    const ok = await confirmDialog('Hapus upload?', `File "${u.file}" beserta ${fmtInt(u.rows_inserted)} baris data part-nya akan dihapus dari database, lalu auto analysis tanggal terkait dijalankan ulang. Tindakan ini tidak bisa dibatalkan.${fromCollector}`, { okText: 'Hapus', danger: true });
    if (!ok) return;
    try {
        await sendJSON('DELETE', `/api/uploads/${u.id}`);
        toast(`Upload #${u.id} dihapus.`);
        loadHistory();
    } catch (e) {
        toast(`Gagal menghapus: ${e.message}`, 'err');
    }
}

$('#history-refresh').addEventListener('click', () => loadHistory());

// File dari collector (folder FTP kamera) masuk di latar belakang -> segarkan riwayat halaman 1 secara berkala.
setInterval(() => {
    if (!document.hidden && !busy && histPage === 1) loadHistory(1, { quiet: true });
}, 30000);

/* ------------------------------------------------------------------ antrian upload */
const queueEl = $('#queue');
const queue = [];
let busy = false;

function addToQueue(files) {
    for (const f of files) {
        const ext = (f.name.split('.').pop() || '').toLowerCase();
        const item = { file: f, node: null, bar: null, sub: null, state: null };
        const bar = el('span');
        const sub = el('div', { class: 'sub' }, `${fmtBytes(f.size)} · menunggu`);
        const state = el('span', { class: 'chip chip-muted' }, 'Antri');
        item.node = el('div', { class: 'qitem' }, el('span', { class: 'glow-box acc-orange', style: { width: '38px', height: '38px', borderRadius: '10px' } }, icon('file', 18)),
            el('div', { style: { minWidth: 0 } }, el('div', { class: 'name', title: f.name }, f.name), sub, el('div', { class: 'qbar' }, bar)), state);
        Object.assign(item, { bar, sub, state });
        queueEl.prepend(item.node);
        if (!cfg.extensions.includes(ext)) {
            setState(item, 'err', `Format .${ext} tidak didukung`);
            continue;
        }
        if (f.size > cfg.maxKb * 1024) {
            setState(item, 'err', `Lebih dari ${Math.round(cfg.maxKb / 1024)} MB`);
            continue;
        }
        queue.push(item);
    }
    runQueue();
}

function setState(item, kind, text) {
    const map = { run: 'chip-info', ok: 'chip-ok', warn: 'chip-okstar', err: 'chip-ng' };
    item.state.className = `chip ${map[kind] || 'chip-muted'}`;
    item.state.textContent = { run: 'Proses', ok: 'Selesai', warn: 'Selesai*', err: 'Gagal' }[kind] || kind;
    if (text) item.sub.textContent = text;
    if (kind === 'err') item.bar.style.background = C.critical;
}

async function runQueue() {
    if (busy) return;
    busy = true;
    while (queue.length) {
        const item = queue.shift();
        await processOne(item);
    }
    busy = false;
    loadHistory(1);
}

async function processOne(item) {
    const f = item.file;
    setState(item, 'run', `${fmtBytes(f.size)} · mengupload…`);
    logSep();
    logLine('info', `Mengupload "${f.name}" (${fmtBytes(f.size)}) …`);
    let result = null;
    try {
        await uploadNDJSON(cfg.url, f, {
            onUploadProgress: (p) => {
                item.bar.style.width = `${Math.round(p * 30)}%`;
                if (p >= 1) item.sub.textContent = `${fmtBytes(f.size)} · diproses engine Python…`;
            },
            onMessage: (m) => {
                if (m.type === 'log') logLine(m.level, m.msg, m.ts);
                else if (m.type === 'progress') {
                    item.bar.style.width = `${30 + Math.round((m.pct || 0) * 0.7)}%`;
                    if (m.stage) item.sub.textContent = `${fmtBytes(f.size)} · ${m.stage}`;
                } else if (m.type === 'upload') {
                    logLine('info', `File tersimpan di server sebagai upload #${m.upload_id}.`);
                } else if (m.type === 'result') result = m;
            },
        });
    } catch (e) {
        logLine('error', e.message);
        setState(item, 'err', e.message);
        toast(`${f.name}: ${e.message}`, 'err');
        return;
    }
    if (!result || !result.ok) {
        const msg = result?.error || 'Engine tidak mengembalikan hasil.';
        setState(item, 'err', msg);
        renderSummary(null, { error: msg });
        toast(`${f.name}: ${msg}`, 'err', 7000);
        return;
    }
    const s = result.summary;
    item.bar.style.width = '100%';
    const dup = s.rows_inserted === 0 && s.rows_duplicate > 0;
    setState(item, dup ? 'warn' : 'ok', `${fmtInt(s.rows_valid)} baris valid · ${fmtInt(s.rows_inserted)} baru${s.rows_duplicate ? ` · ${fmtInt(s.rows_duplicate)} duplikat` : ''}`);
    renderSummary(s);
    await showUploadData(s.upload_id, s.file);
    toast(dup ? `${f.name}: semua baris sudah ada (duplikat).` : `${f.name}: ${fmtInt(s.rows_inserted)} baris tersimpan · yield ${fmtPct(yieldOf(s.results), 2)}`, dup ? 'warn' : 'ok');
}

const yieldOf = (r) => {
    const good = (r.OK || 0) + (r['OK*'] || 0);
    const all = good + (r.NG || 0);
    return all ? (good / all) * 100 : null;
};

/* ------------------------------------------------------------------ dropzone */
function initDropzone() {
    const dz = $('#dropzone');
    const input = $('#file-input');
    dz.addEventListener('click', () => input.click());
    dz.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' || e.key === ' ') {
            e.preventDefault();
            input.click();
        }
    });
    input.addEventListener('change', () => {
        if (input.files.length) addToQueue([...input.files]);
        input.value = '';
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
    window.addEventListener('drop', (e) => {
        if (!hasFiles(e)) return;
        e.preventDefault();
        depth = 0;
        dz.classList.remove('drag');
        const files = [...(e.dataTransfer.files || [])];
        if (files.length) addToQueue(files);
    });
}

export default async function init() {
    initDropzone();
    const hist = await loadHistory(1);
    const latest = hist?.data?.find((u) => u.status === 'done');
    if (latest) {
        await viewUpload(latest.id, { withLog: true });
        window.scrollTo({ top: 0 });
        if (location.hash === '#history') $('#history').scrollIntoView({ block: 'start' });
    } else {
        scopeLabel.textContent = 'Belum ada data';
        table.setBase({ upload_id: 0 });
    }
}
