import { getJSON, sendJSON } from '../lib/api.js';
import { C, legend, segbar } from '../lib/charts.js';
import { $, clear, el, icon, pageData, setBusy } from '../lib/dom.js';
import { fmtBytes, fmtDT, fmtInt, fmtPct, SCOPE_LABEL } from '../lib/format.js';
import { confirmDialog, openModal, statusChip, toast } from '../lib/ui.js';

const cfg = pageData('export-config') || {};
const url = new URL(window.location.href);
const state = { date: url.searchParams.get('date') || cfg.date, model: url.searchParams.get('model') || '*' };
const SCOPES = ['shift1', 'shift2', 'day'];
const ACC = { shift1: 'acc-blue', shift2: 'acc-purple', day: 'acc-teal' };
const ICON = { shift1: 'sun', shift2: 'moon', day: 'layers' };

async function createExport(scope, format) {
    return sendJSON('POST', '/api/exports', { date: state.date, scope, model: state.model, format });
}

async function exportOne(btn, scope, format) {
    setBusy(btn, true, 'Membuat…');
    try {
        const r = await createExport(scope, format);
        toast(`${r.export.file_name} siap (${fmtBytes(r.export.size)}).`);
        window.location.href = r.export.url;
        loadHistory();
    } catch (e) {
        toast(`Export gagal: ${e.message}`, 'err', 7000);
    } finally {
        setBusy(btn, false);
    }
}

function card(scope, info) {
    const excel = el('button', { class: 'btn btn-success', type: 'button' }, icon('file-spreadsheet', 16), 'Excel + grafik');
    const csv = el('button', { class: 'btn', type: 'button' }, icon('download', 16), 'CSV data');
    const empty = !info || !info.parts;
    excel.disabled = empty;
    csv.disabled = empty;
    excel.addEventListener('click', () => exportOne(excel, scope, 'xlsx'));
    csv.addEventListener('click', () => exportOne(csv, scope, 'csv'));
    return el('div', { class: `menu-card ${ACC[scope]}`, style: { minHeight: '330px' } },
        el('h3', {}, SCOPE_LABEL[scope]),
        el('div', { class: 'note', style: { marginTop: '-12px' } }, info?.range || ''),
        el('span', { class: `glow-box ${ACC[scope]}`, style: { width: '84px', height: '84px', borderRadius: '20px' } }, icon(ICON[scope], 40)),
        el('div', { style: { width: '100%' } },
            el('div', { style: { display: 'flex', justifyContent: 'center', gap: '8px', flexWrap: 'wrap', marginBottom: '10px' } },
                el('span', { class: 'chip chip-muted' }, `${fmtInt(info?.parts || 0)} part`), statusChip(info?.status || 'kosong'),
                info?.anomalies ? el('span', { class: 'chip chip-set' }, `${info.anomalies} temuan`) : null),
            segbar([
                { label: 'OK', value: info?.ok || 0, color: C.good },
                { label: 'OK*', value: info?.okstar || 0, color: C.warning, darkText: true },
                { label: 'NG', value: info?.ng || 0, color: C.critical },
            ], { thin: true }),
            el('div', { class: 'note', style: { marginTop: '8px' } }, `OK ${fmtInt(info?.ok || 0)} · OK* ${fmtInt(info?.okstar || 0)} · NG ${fmtInt(info?.ng || 0)} · yield ${fmtPct(info?.yield, 2)}`)),
        el('div', { style: { display: 'flex', gap: '8px', marginTop: 'auto', flexWrap: 'wrap', justifyContent: 'center' } }, excel, csv),
    );
}

async function loadScopes() {
    const box = $('#export-cards');
    box.classList.add('chart-loading');
    try {
        const d = await getJSON('/api/exports/scopes', { date: state.date, model: state.model });
        const msel = $('#f-model');
        clear(msel).append(el('option', { value: '*' }, 'Semua model'), ...d.models.map((m) => el('option', { value: m, selected: m === state.model }, m)));
        clear(box).append(...SCOPES.map((s) => card(s, d.scopes[s])));
        box.append(el('div', { style: { gridColumn: '1 / -1' } }, legend([
            { type: 'rect', color: C.good, label: 'OK' }, { type: 'rect', color: C.warning, label: 'OK*' }, { type: 'rect', color: C.critical, label: 'NG' },
        ])));
    } catch (e) {
        toast(`Gagal memuat ringkasan: ${e.message}`, 'err');
    } finally {
        box.classList.remove('chart-loading');
    }
}

async function loadHistory() {
    const tbl = $('#export-history');
    try {
        const d = await getJSON('/api/exports');
        clear(tbl).append(
            el('thead', {}, el('tr', {}, ...['File', 'Tanggal produksi', 'Periode', 'Model', 'Format', 'Ukuran', 'Part', 'Dibuat', ''].map((h, i) => el('th', { class: [5, 6].includes(i) ? 'r' : '' }, h)))),
            el('tbody', {}, d.data.length ? d.data.map((x) => {
                const del = el('button', { class: 'btn xs btn-danger', type: 'button' }, icon('trash', 12), 'Hapus');
                del.addEventListener('click', async () => {
                    if (!(await confirmDialog('Hapus file export?', `${x.file_name} akan dihapus dari server.`, { okText: 'Hapus', danger: true }))) return;
                    try {
                        await sendJSON('DELETE', `/api/exports/${x.id}`);
                        loadHistory();
                    } catch (e) {
                        toast(e.message, 'err');
                    }
                });
                return el('tr', {},
                    el('td', {}, el('b', {}, x.file_name)), el('td', {}, fmtDT(x.date)), el('td', {}, x.scope_label), el('td', {}, x.model === '*' ? 'Semua' : x.model),
                    el('td', {}, el('span', { class: `chip ${x.format === 'xlsx' ? 'chip-ok' : 'chip-muted'}` }, x.format.toUpperCase())),
                    el('td', { class: 'r' }, fmtBytes(x.size)), el('td', { class: 'r' }, fmtInt(x.parts)), el('td', {}, fmtDT(x.created_at)),
                    el('td', {}, el('div', { style: { display: 'flex', gap: '6px' } }, el('a', { class: 'btn xs', href: x.url }, icon('download', 12), 'Unduh'), del)));
            }) : el('tr', {}, el('td', { colspan: 9, class: 'tbl-empty' }, 'Belum ada file export.'))),
        );
    } catch (e) {
        toast(`Riwayat export gagal dimuat: ${e.message}`, 'err');
    }
}

async function exportAll(btn) {
    setBusy(btn, true, 'Membuat 3 file…');
    const done = [];
    try {
        for (const sc of SCOPES) {
            const r = await createExport(sc, 'xlsx');
            done.push(r.export);
        }
        openModal('3 file Excel siap', el('div', { style: { display: 'flex', flexDirection: 'column', gap: '8px' } },
            ...done.map((x) => el('div', { class: 'finding-mini', style: { display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '10px' } },
                el('span', {}, el('b', {}, x.scope_label), ` — ${x.file_name} (${fmtBytes(x.size)}, ${fmtInt(x.parts)} part)`),
                el('a', { class: 'btn sm btn-success', href: x.url }, icon('download', 14), 'Unduh')))), { width: 760 });
        loadHistory();
    } catch (e) {
        toast(`Export gagal: ${e.message}`, 'err', 7000);
    } finally {
        setBusy(btn, false);
    }
}

export default async function init() {
    const dateSel = $('#f-date');
    if (![...dateSel.options].some((o) => o.value === state.date)) dateSel.prepend(el('option', { value: state.date }, state.date));
    dateSel.value = state.date;
    const change = () => {
        const u = new URL(window.location.href);
        u.searchParams.set('date', state.date);
        history.replaceState(null, '', u);
        loadScopes();
    };
    dateSel.addEventListener('change', () => { state.date = dateSel.value; change(); });
    const step = (dir) => {
        const i = dateSel.selectedIndex + dir;
        if (i < 0 || i >= dateSel.options.length) return;
        dateSel.selectedIndex = i;
        state.date = dateSel.value;
        change();
    };
    $('#f-prev').addEventListener('click', () => step(1));
    $('#f-next').addEventListener('click', () => step(-1));
    $('#f-model').addEventListener('change', (e) => { state.model = e.target.value; loadScopes(); });
    $('#export-all').addEventListener('click', (e) => exportAll(e.currentTarget));
    $('#hist-refresh').addEventListener('click', loadHistory);
    await Promise.all([loadScopes(), loadHistory()]);
}
