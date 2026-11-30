import { getJSON, sendJSON } from '../lib/api.js';
import { bars, C, destroy, downloadPNG, legend, segbar, SET_COLORS } from '../lib/charts.js';
import { $, $$, clear, el, icon, pageData, setBusy } from '../lib/dom.js';
import { fmtDT, fmtFixed, fmtInt, fmtNum, fmtPct, fmtSigned, SCOPE_LABEL } from '../lib/format.js';
import { sevChip, statusChip, toast } from '../lib/ui.js';

const cfg = pageData('analysis-config') || {};
const url = new URL(window.location.href);
const state = { date: url.searchParams.get('date') || cfg.date, model: url.searchParams.get('model') || '*', findScope: '', findSev: '', group: '' };
const SCOPES = ['shift1', 'shift2', 'day'];
const SCOPE_ICON = { shift1: 'sun', shift2: 'moon', day: 'layers' };
const GROUP_LABEL = { posisi: 'Posisi', ai: 'AI Classification', race: 'Race' };
const HIDDEN_STATS_TOOLS = new Set([
    'REAR_2', 'REAR_3', 'REAR_4',
    'F_RACE_IN', 'F_RACE_OUT', 'R_RACE_IN', 'R_RACE_OUT',
]);
const EDGE_TOOLS_WITHOUT_METRICS = ['EDGE FRONT', 'EDGE REAR', 'EDGE SWASH'];
let data = null;
const charts = {};

function syncUrl() {
    const u = new URL(window.location.href);
    u.searchParams.set('date', state.date);
    if (state.model !== '*') u.searchParams.set('model', state.model);
    else u.searchParams.delete('model');
    history.replaceState(null, '', u);
}

/* ------------------------------------------------------------------ export */
async function doExport(btn, scope, format) {
    setBusy(btn, true, 'Membuat…');
    try {
        const r = await sendJSON('POST', '/api/exports', { date: state.date, scope, model: state.model, format });
        toast(`${r.export.file_name} siap diunduh.`);
        window.location.href = r.export.url;
    } catch (e) {
        toast(`Export gagal: ${e.message}`, 'err', 7000);
    } finally {
        setBusy(btn, false);
    }
}

/* ------------------------------------------------------------------ kartu scope */
function scopeCard(scope, run) {
    const card = el('div', { class: 'card scope-card' });
    const head = el('div', { class: 'head' },
        el('div', {}, el('h3', {}, icon(SCOPE_ICON[scope], 18), ` ${SCOPE_LABEL[scope]}`), el('div', { class: 'range' }, data.windows[scope].range)),
        statusChip(run?.status || 'kosong'));
    card.append(head);
    if (!run || !run.parts_count) {
        card.append(el('div', { class: 'empty-state', style: { padding: '26px 10px' } }, el('div', { class: 'note' }, 'Belum ada data pada periode ini.')));
        return card;
    }
    const sum = run.summary || {};
    const sets = sum.sets || {};
    const nSet = [1, 2, 3, 4].reduce((a, k) => a + (sets[k] || 0), 0);
    const set24 = (sets[2] || 0) + (sets[3] || 0) + (sets[4] || 0);
    const sev = { critical: 0, warning: 0, info: 0 };
    for (const f of run.findings || []) sev[f.severity] += 1;
    const cell = (k, v, ic) => el('div', {}, el('div', { class: 'k' }, icon(ic, 12), k), el('div', { class: 'v' }, v));
    const excel = el('button', { class: 'btn sm btn-success', type: 'button' }, icon('file-spreadsheet', 14), 'Excel');
    const csv = el('button', { class: 'btn sm', type: 'button' }, icon('download', 14), 'CSV');
    excel.addEventListener('click', () => doExport(excel, scope, 'xlsx'));
    csv.addEventListener('click', () => doExport(csv, scope, 'csv'));
    card.append(
        el('div', { class: 'big' }, fmtInt(run.parts_count), el('span', { class: 'note', style: { fontSize: '14px' } }, ' part')),
        el('div', { class: 'note' }, sum.first_at ? `Data ${fmtDT(sum.first_at).slice(11, 16)} – ${fmtDT(sum.last_at).slice(11, 16)}` : ''),
        el('div', { class: 'row3' }, cell('OK', fmtInt(run.ok_count), 'check-circle'), cell('OK*', fmtInt(run.okstar_count), 'alert-triangle'), cell('NG', fmtInt(run.ng_count), 'alert-octagon')),
        el('div', { class: 'meter', title: 'Yield' }, el('span', { style: { width: `${Math.max(2, Math.min(100, Number(run.yield_pct) || 0))}%` } })),
        el('div', { class: 'meter-row' }, el('span', {}, 'Yield (OK + OK*)'), el('span', {}, fmtPct(run.yield_pct, 2))),
        el('div', { class: 'card-sub', style: { margin: '12px 0 6px' } }, `Routing SET · SET 2–4 = ${fmtPct(nSet ? (set24 / nSet) * 100 : null, 1)}`),
        segbar([1, 2, 3, 4].map((k, i) => ({ label: `SET ${k}`, value: sets[k] || 0, color: SET_COLORS[i] })), { thin: true }),
        el('div', { class: 'note', style: { marginTop: '10px' } }, `Temuan: ${sev.critical} kritis · ${sev.warning} perlu dicek · ${sev.info} info`),
        el('div', { style: { display: 'flex', gap: '6px', marginTop: '12px', flexWrap: 'wrap' } },
            el('a', { class: 'btn sm', href: `/monitoring?date=${state.date}&scope=${scope}` }, icon('activity', 14), 'Lihat grafik'), excel, csv),
    );
    return card;
}

/* ------------------------------------------------------------------ per jam */
function renderHourly() {
    const run = data.runs.day;
    const hourly = run?.summary?.hourly || [];
    charts['hourly-parts'] = destroy(charts['hourly-parts']);
    charts['hourly-defects'] = destroy(charts['hourly-defects']);
    const labels = hourly.map((h) => h.label);
    const shadeFrom = hourly.findIndex((h) => h.shift === 2);
    const title = (i) => `${hourly[i].label} · Shift ${hourly[i].shift} · ${fmtInt(hourly[i].n)} part`;
    if (hourly.some((h) => h.n)) {
        charts['hourly-parts'] = bars($('#hourly-parts'), {
            labels,
            stacked: true,
            yTitle: 'Part',
            shadeFrom: shadeFrom >= 0 ? shadeFrom : null,
            tooltipTitle: title,
            datasets: [
                { label: 'OK', data: hourly.map((h) => h.ok), color: C.good },
                { label: 'OK*', data: hourly.map((h) => h.okstar), color: C.warning },
                { label: 'NG', data: hourly.map((h) => h.ng), color: C.critical },
            ],
        });
        charts['hourly-defects'] = bars($('#hourly-defects'), {
            labels,
            yTitle: 'Part',
            shadeFrom: shadeFrom >= 0 ? shadeFrom : null,
            tooltipTitle: title,
            datasets: [
                { label: 'OK*', data: hourly.map((h) => h.okstar), color: C.warning },
                { label: 'NG', data: hourly.map((h) => h.ng), color: C.critical },
            ],
        });
    }
    const lg = [{ type: 'rect', color: C.good, label: 'OK' }, { type: 'rect', color: C.warning, label: 'OK* (AI fail, race pass)' }, { type: 'rect', color: C.critical, label: 'NG' }];
    clear($('#hourly-parts-legend')).append(legend(lg));
    clear($('#hourly-defects-legend')).append(legend(lg.slice(1)));

    const tbl = clear($('#hourly-table'));
    tbl.append(el('table', { class: 'tbl' },
        el('thead', {}, el('tr', {}, ...['Jam', 'Shift', 'Part', 'OK', 'OK*', 'NG', 'Yield', 'SET 2–4'].map((h, i) => el('th', { class: i >= 2 ? 'r' : '' }, h)))),
        el('tbody', {}, hourly.map((h) => {
            const good = h.ok + h.okstar;
            return el('tr', {},
                el('td', {}, el('b', {}, h.label)), el('td', {}, `Shift ${h.shift}`), el('td', { class: 'r' }, fmtInt(h.n)),
                el('td', { class: 'r' }, fmtInt(h.ok)), el('td', { class: `r ${h.okstar ? 'cell-warn' : ''}` }, fmtInt(h.okstar)),
                el('td', { class: `r ${h.ng ? 'cell-bad' : ''}` }, fmtInt(h.ng)),
                el('td', { class: 'r' }, good + h.ng ? fmtPct((good / (good + h.ng)) * 100, 2) : '–'),
                el('td', { class: 'r' }, h.n ? `${fmtInt(h.set24)} (${fmtPct((h.set24 / h.n) * 100, 1)})` : '–'));
        })),
    ));
}

/* ------------------------------------------------------------------ statistik */
function renderStats() {
    const idx = {};
    for (const sc of SCOPES) {
        for (const s of data.runs[sc]?.stats || []) idx[`${sc}.${s.tool_code}.${s.metric}`] = s;
    }
    const get = (sc, m) => idx[`${sc}.${m.tool}.${m.metric}`] || {};
    const cpkCell = (v) => {
        if (v === null || v === undefined) return el('td', { class: 'r null' }, '–');
        const n = Number(v);
        return el('td', { class: `r ${n < 1 ? 'cell-bad' : n < 1.33 ? 'cell-warn' : ''}` }, fmtFixed(n, 2));
    };
    const metrics = data.metrics.filter((m) =>
        m.group !== 'tambahan' && !HIDDEN_STATS_TOOLS.has(m.tool) && (!state.group || m.group === state.group));
    const thead = el('thead', {},
        el('tr', {}, el('th', { class: 'grp', colspan: 3 }, ''), el('th', { class: 'grp', colspan: 3 }, 'Shift 1 (07.30–20.00)'), el('th', { class: 'grp', colspan: 3 }, 'Shift 2 (20.00–07.30)'),
            el('th', { class: 'grp', colspan: 6 }, 'Harian (2 shift)'), el('th', { class: 'grp' }, '')),
        el('tr', {}, ...['Tool', 'Metrik', 'Satuan', 'Rata-rata', 'σ', 'Cpk', 'Rata-rata', 'σ', 'Cpk', 'n', 'Rata-rata', 'σ', 'Cpk', 'Mepet %', 'NG / Fail', 'Δ S2−S1']
            .map((h, i) => el('th', { class: i >= 3 ? 'r' : '', style: { top: '33px' } }, h))),
    );
    const tbody = el('tbody', {});
    let group = null;
    for (const [i, m] of metrics.entries()) {
        if (m.group !== group) {
            group = m.group;
            if (GROUP_LABEL[group]) {
                tbody.append(el('tr', {}, el('td', { colspan: 16, class: 'stats-subtopic' }, '• ', GROUP_LABEL[group])));
            }
        }
        const a = get('shift1', m);
        const b = get('shift2', m);
        const d = get('day', m);
        const delta = a.mean !== null && a.mean !== undefined && b.mean !== null && b.mean !== undefined && d.std ? (b.mean - a.mean) / d.std : null;
        const toolParam = m.type === 'ai' ? `ai=${m.tool}` : m.group === 'posisi' ? 'x=1' : `tool=${m.tool}`;
        const hash = m.type === 'ai' ? '#ai' : m.group === 'posisi' ? '#xy' : '#part';
        const edgePosition = m.tool === 'EDGE';
        const nextIsEdge = metrics[i + 1]?.tool === 'EDGE';
        const toolCell = edgePosition
            ? (metrics[i - 1]?.tool === 'EDGE' ? null : el('td', { rowspan: nextIsEdge ? 2 : 1 }, el('b', {}, 'EDGE POSITION')))
            : el('td', {}, el('b', {}, m.tool === 'PART' ? 'PART 1' : m.tool_label));
        const tr = el('tr', { class: 'clickable', title: 'Buka grafik' },
            toolCell, el('td', {}, m.label), el('td', { class: 'muted' }, m.unit),
            el('td', { class: 'r' }, fmtNum(a.mean, 3)), el('td', { class: 'r' }, fmtNum(a.std, 3)), cpkCell(a.cpk),
            el('td', { class: 'r' }, fmtNum(b.mean, 3)), el('td', { class: 'r' }, fmtNum(b.std, 3)), cpkCell(b.cpk),
            el('td', { class: 'r' }, fmtInt(d.n)), el('td', { class: 'r' }, fmtNum(d.mean, 3)), el('td', { class: 'r' }, fmtNum(d.std, 3)), cpkCell(d.cpk),
            el('td', { class: `r ${Number(d.near_pct) > 5 ? 'cell-warn' : ''}` }, fmtPct(d.near_pct, 1)),
            el('td', { class: 'r' }, fmtInt(d.fail_count)),
            el('td', { class: `r ${delta !== null && Math.abs(delta) > 1 ? 'cell-warn' : ''}` }, delta === null ? '–' : `${fmtSigned(delta, 2)}σ`),
        );
        tr.addEventListener('click', () => {
            window.location.href = `/monitoring?date=${state.date}&scope=day&${toolParam}${hash}`;
        });
        tbody.append(tr);
        if (edgePosition && !nextIsEdge) {
            for (const label of EDGE_TOOLS_WITHOUT_METRICS) {
                tbody.append(el('tr', {},
                    el('td', {}, el('b', {}, label)),
                    el('td', { colspan: 15, class: 'muted' }, 'Belum ada data kamera')));
            }
        }
    }
    clear($('#stats-table')).append(el('table', { class: 'tbl' }, thead, tbody));
}

/* ------------------------------------------------------------------ temuan */
function renderFindings() {
    const list = clear($('#findings-list'));
    const rank = { critical: 0, warning: 1, info: 2 };
    const items = [];
    for (const sc of SCOPES) {
        for (const f of data.runs[sc]?.findings || []) items.push({ ...f, scope: sc });
    }
    const filtered = items
        .filter((f) => (!state.findScope || f.scope === state.findScope) && (!state.findSev || f.severity === state.findSev))
        .sort((a, b) => rank[a.severity] - rank[b.severity] || a.rule_code.localeCompare(b.rule_code) || SCOPES.indexOf(a.scope) - SCOPES.indexOf(b.scope));
    if (!filtered.length) {
        list.append(el('div', { class: 'empty-state' }, el('span', { class: 'glow-box acc-green' }, icon('check-circle', 34)), el('h4', {}, 'Tidak ada temuan'), el('div', { class: 'note' }, items.length ? 'Tidak ada temuan untuk filter ini.' : 'Semua aturan R1–R9 dalam batas normal.')));
        return;
    }
    for (const f of filtered) {
        const link = f.tool_code
            ? el('a', { class: 'btn xs', href: `/monitoring?date=${state.date}&scope=${f.scope}&${f.tool_code.startsWith('FRONT') || f.tool_code.startsWith('REAR') ? `ai=${f.tool_code}#ai` : f.tool_code === 'EDGE' ? 'x=1#xy' : `tool=${f.tool_code}#part`}` }, icon('activity', 12), 'Grafik')
            : null;
        list.append(el('div', { class: `finding sev-${f.severity}` },
            el('div', { class: 'rule-badge' }, f.rule_code),
            el('div', { style: { minWidth: 0 } },
                el('h5', {}, f.title, sevChip(f.severity), el('span', { class: 'chip chip-set' }, SCOPE_LABEL[f.scope]), f.occurred_at ? el('span', { class: 'note' }, fmtDT(f.occurred_at)) : null, link),
                el('div', { class: 'msg' }, f.message),
                el('div', { class: 'cause' }, icon('info', 13), 'Dugaan penyebab:', el('b', {}, f.suspected_cause), el('span', { class: 'note' }, `· ${f.rule_name}`)))));
    }
}

function renderNotes() {
    const box = clear($('#engine-notes'));
    for (const sc of SCOPES) {
        const run = data.runs[sc];
        if (!run) continue;
        const notes = run.summary?.notes || [];
        box.append(el('div', { style: { marginBottom: '10px' } }, el('b', {}, SCOPE_LABEL[sc]), el('ul', { style: { margin: '4px 0 0', paddingLeft: '18px' } }, notes.length ? notes.map((n) => el('li', {}, n)) : el('li', {}, 'Tidak ada catatan.'))));
    }
    const day = data.runs.day;
    $('#baseline-note').textContent = day?.baseline_info?.mode === 'historis'
        ? `Baseline historis ${day.baseline_info.days} hari (${fmtDT(day.baseline_info.from)} – ${fmtDT(day.baseline_info.to)})`
        : day ? 'Baseline internal (data historis belum cukup)' : '';
}

/* ------------------------------------------------------------------ load */
async function load() {
    syncUrl();
    $$('.chart-box, #scope-cards, #stats-table, #findings-list').forEach((n) => n.classList.add('chart-loading'));
    try {
        data = await getJSON('/api/analysis', { date: state.date, model: state.model });
        const msel = $('#f-model');
        clear(msel).append(el('option', { value: '*' }, 'Semua model'), ...data.models.map((m) => el('option', { value: m, selected: m === state.model }, m)));
        const cards = clear($('#scope-cards'));
        for (const sc of SCOPES) cards.append(scopeCard(sc, data.runs[sc]));
        renderHourly();
        renderStats();
        renderFindings();
        renderNotes();
    } catch (e) {
        toast(`Gagal memuat analisa: ${e.message}`, 'err', 7000);
    } finally {
        $$('.chart-loading').forEach((n) => n.classList.remove('chart-loading'));
    }
}

function initControls() {
    const dateSel = $('#f-date');
    if (![...dateSel.options].some((o) => o.value === state.date)) dateSel.prepend(el('option', { value: state.date }, state.date));
    dateSel.value = state.date;
    dateSel.addEventListener('change', () => { state.date = dateSel.value; load(); });
    const step = (dir) => {
        const i = dateSel.selectedIndex + dir;
        if (i < 0 || i >= dateSel.options.length) return;
        dateSel.selectedIndex = i;
        state.date = dateSel.value;
        load();
    };
    $('#f-prev').addEventListener('click', () => step(1));
    $('#f-next').addEventListener('click', () => step(-1));
    $('#f-model').addEventListener('change', (e) => { state.model = e.target.value; load(); });
    $('#stat-group').addEventListener('change', (e) => { state.group = e.target.value; renderStats(); });
    $$('#find-scope button').forEach((b) => b.addEventListener('click', () => {
        state.findScope = b.dataset.v;
        $$('#find-scope button').forEach((x) => x.classList.toggle('active', x === b));
        renderFindings();
    }));
    $('#find-sev').addEventListener('change', (e) => { state.findSev = e.target.value; renderFindings(); });
    $('#hourly-table-toggle').addEventListener('click', () => {
        $('#hourly-table').classList.toggle('hidden');
        $('#hourly-charts').classList.toggle('hidden');
    });
    $$('[data-png]').forEach((b) => b.addEventListener('click', () => downloadPNG(charts[b.dataset.png], `${b.dataset.png}_${state.date}.png`)));
    $('#run-btn').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        setBusy(btn, true, 'Menganalisa…');
        try {
            const r = await sendJSON('POST', '/api/analysis/run', { date: state.date });
            if (!r.ok) throw new Error(r.error || 'Engine gagal');
            toast(`Analisa ${fmtDT(state.date)} selesai dalam ${((r.duration_ms || 0) / 1000).toFixed(1)} detik.`);
            await load();
        } catch (err) {
            toast(`Analisa gagal: ${err.message}`, 'err', 7000);
        } finally {
            setBusy(btn, false);
        }
    });
}

export default async function init() {
    initControls();
    await load();
    if (window.location.hash) document.querySelector(window.location.hash)?.scrollIntoView({ block: 'start' });
}
