import { getJSON, sendJSON } from '../lib/api.js';
import { bars, C, destroy, downloadPNG, FAIL_STYLE, histogram, legend, runChart, scatterXY, segbar, SET_COLORS } from '../lib/charts.js';
import { $, $$, clear, el, icon, pageData, setBusy } from '../lib/dom.js';
import { fmtDT, fmtFixed, fmtInt, fmtNum, fmtPct, fmtSigned, SCOPE_LABEL } from '../lib/format.js';
import { showPart } from '../lib/part-modal.js';
import { sevChip, statusChip, toast } from '../lib/ui.js';

const cfg = pageData('monitoring-config') || {};
const url = new URL(window.location.href);
const PART_TOOLS = $$('#part-tools [data-tool]').map((b) => b.dataset.tool);
const AI_TOOLS = $$('#ai-tools [data-tool]').map((b) => b.dataset.tool);

const state = {
    date: url.searchParams.get('date') || cfg.date,
    scope: url.searchParams.get('scope') || cfg.scope || 'day',
    model: url.searchParams.get('model') || '*',
    partTool: PART_TOOLS.includes(url.searchParams.get('tool')) ? url.searchParams.get('tool') : (PART_TOOLS.includes(cfg.tool) ? cfg.tool : 'PART'),
    aiTool: AI_TOOLS.includes(url.searchParams.get('ai')) ? url.searchParams.get('ai') : 'FRONT_1',
};
const charts = {};
let overview = null;

function syncUrl() {
    const u = new URL(window.location.href);
    u.searchParams.set('date', state.date);
    u.searchParams.set('scope', state.scope);
    u.searchParams.set('tool', state.partTool);
    u.searchParams.set('ai', state.aiTool);
    if (state.model && state.model !== '*') u.searchParams.set('model', state.model);
    else u.searchParams.delete('model');
    history.replaceState(null, '', u);
}

const isDay = () => state.scope === 'day';

/* ------------------------------------------------------------------ helpers */
function toPoints(series, key) {
    const cols = series.columns;
    const i = (n) => cols.indexOf(n);
    const [iT, iId, iJ, iSet, iJig, iSh, iV, iC] = [i('t'), i('id'), i('jdg'), i('set'), i('jig'), i('shift'), i(key), i('class')];
    const out = [];
    for (const p of series.points) {
        if (p[iV] === null) continue;
        out.push({ x: p[iT], y: p[iV], t: p[iT], id: p[iId], jdg: p[iJ], set: p[iSet], jig: p[iJig], shift: p[iSh], cls: iC >= 0 ? p[iC] : null });
    }
    return out;
}

function cpkChip(cpk) {
    if (cpk === null || cpk === undefined) return el('span', { class: 'chip chip-muted' }, '–');
    const v = Number(cpk);
    if (v < 1) return el('span', { class: 'chip chip-ng' }, icon('alert-octagon', 12), fmtFixed(v, 2));
    if (v < 1.33) return el('span', { class: 'chip chip-okstar' }, icon('alert-triangle', 12), fmtFixed(v, 2));
    return el('span', { class: 'chip chip-ok' }, icon('check-circle', 12), fmtFixed(v, 2));
}

function tile(k, v, s, hl = false) {
    return el('div', { class: `tile ${hl ? 'hl' : ''}` }, el('div', { class: 'k', title: k }, k), el('div', { class: 'v' }, v), s ? el('div', { class: 's' }, s) : null);
}

function fmtThreshold(th) {
    const lo = th?.lower;
    const hi = th?.upper;
    const has = (v) => v !== null && v !== undefined;
    if (has(lo) && has(hi)) return `${fmtNum(lo)} – ${fmtNum(hi)}`;
    if (has(lo)) return `≥ ${fmtNum(lo)}`;
    if (has(hi)) return `≤ ${fmtNum(hi)}`;
    return '–';
}

const failModeOf = (tool) => (tool?.group === 'routing' ? 'routing' : 'ng');

function statTiles(container, m, n_parts, failMode = 'ng') {
    clear(container);
    container.style.gridTemplateColumns = 'repeat(3, minmax(0, 1fr))';
    const s = m.stats || {};
    const u = m.unit ? ` ${m.unit}` : '';
    container.append(
        tile('n (tool jalan)', fmtInt(s.n), n_parts ? `${fmtPct((s.n / n_parts) * 100, 1)} dari part` : null),
        tile('Rata-rata', fmtNum(s.mean, 3), `σ ${fmtNum(s.std, 4)}${u}`),
        tile('Min – Maks', `${fmtNum(s.min, 2)} – ${fmtNum(s.max, 2)}`, m.unit || null),
        tile('LCL – UCL (±3σ)', `${fmtNum(s.lcl, 2)} – ${fmtNum(s.ucl, 2)}`, 'dari populasi judge OK'),
        tile('Threshold', fmtThreshold(m.threshold), 'Master Threshold'),
        el('div', { class: 'tile' }, el('div', { class: 'k' }, 'Cpk'), el('div', { class: 'v' }, cpkChip(s.cpk)), el('div', { class: 's' }, '≥1,33 baik · <1 kritis')),
        tile('Mepet threshold', fmtPct(s.near_pct, 1), 'batas R3: 5%', Number(s.near_pct) > 5),
        failMode === 'routing'
            ? tile('Fail → pindah SET', fmtInt(s.fail_count), 'routing, bukan NG')
            : tile('Judge NG', fmtInt(s.fail_count), s.out_of_limit ? `${fmtInt(s.out_of_limit)} di luar batas` : null, Number(s.fail_count) > 0),
        tile('Lonjakan (R1)', fmtInt(s.spike_count), '|z| > 3σ dari 100 part', Number(s.spike_count) > 0),
    );
}

function runLegend(series, failMode = 'ng') {
    const items = isDay()
        ? [{ type: 'dot', color: C.s1, label: 'Shift 1' }, { type: 'dot', color: C.s2, label: 'Shift 2' }]
        : [{ type: 'dot', color: C.s1, label: `${SCOPE_LABEL[state.scope]} (judge OK)` }];
    const fs = FAIL_STYLE[failMode];
    items.push(
        { type: 'dot', color: fs.color, label: fs.label },
        { type: 'ring', label: 'Lonjakan R1' },
        { type: 'line', color: C.ma, label: 'Rata-rata bergerak 25 part' },
        { type: 'line', color: C.critical, label: 'Threshold' },
        { type: 'dash', color: C.warning, label: 'Batas kendali ±3σ' },
        { type: 'dash', color: '#94a3b8', label: 'Rata-rata' },
    );
    if (series?.revisions?.length) items.push({ type: 'dash', color: '#7c8aa3', label: 'Penanda revisi program' });
    return legend(items);
}

function findingsList(container, findings) {
    clear(container);
    for (const f of findings || []) {
        container.append(el('div', { class: `finding-mini sev-${f.severity}` },
            el('div', { style: { display: 'flex', gap: '8px', alignItems: 'center', flexWrap: 'wrap', marginBottom: '4px' } },
                el('span', { class: 'chip chip-set' }, f.rule_code), sevChip(f.severity), el('b', {}, f.title)),
            el('div', {}, f.message),
            el('div', { class: 'note', style: { marginTop: '4px' } }, 'Dugaan penyebab: ', el('b', { style: { color: '#fde68a' } }, f.suspected_cause))));
    }
}

function emptyOverlay(canvas, show, text = 'Tidak ada data untuk periode ini.') {
    const box = canvas.parentElement;
    box.querySelector('.chart-empty')?.remove();
    if (show) box.append(el('div', { class: 'chart-empty' }, text));
}

function setLoading(on) {
    $$('.chart-box, #kpis, #set-bar, #side-bars, .tiles').forEach((n) => n.classList.toggle('chart-loading', on));
}

/* ------------------------------------------------------------------ ringkasan */
function renderOverview(ov) {
    overview = ov;
    // model
    const msel = $('#f-model');
    const cur = state.model;
    clear(msel).append(el('option', { value: '*' }, 'Semua model'), ...ov.models.map((m) => el('option', { value: m, selected: m === cur }, m)));

    const run = ov.run;
    const sum = run?.summary || {};
    clear($('#scope-status')).append(statusChip(run?.status || 'kosong'));
    $('#scope-range').textContent = `${SCOPE_LABEL[state.scope]} · ${ov.window.range} · ${fmtDT(state.date)}`;

    const sets = sum.sets || {};
    const nSet = [1, 2, 3, 4].reduce((a, k) => a + (sets[k] || 0), 0);
    const set24 = (sets[2] || 0) + (sets[3] || 0) + (sets[4] || 0);
    const sev = { critical: 0, warning: 0, info: 0 };
    for (const f of run?.findings || []) sev[f.severity] = (sev[f.severity] || 0) + 1;
    clear($('#kpis')).append(
        kpi('Total part', fmtInt(run?.parts_count || 0), sum.first_at ? `${fmtDT(sum.first_at).slice(11, 16)} – ${fmtDT(sum.last_at).slice(11, 16)}` : 'belum ada data'),
        kpi('OK', fmtInt(run?.ok_count || 0), 'FRONT & REAR OK', 'check-circle'),
        kpi('OK*', fmtInt(run?.okstar_count || 0), 'AI fail, race pass', 'alert-triangle'),
        kpi('NG', fmtInt(run?.ng_count || 0), sum.edge_fail ? `${fmtInt(sum.edge_fail)} EDGE fail` : 'termasuk EDGE fail', 'alert-octagon'),
        kpi('Yield', fmtPct(run?.yield_pct, 2), '(OK + OK*) / total'),
        kpi('SET 2–4', fmtPct(nSet ? (set24 / nSet) * 100 : null, 1), `${fmtInt(set24)} part tanpa verifikasi race`),
        kpi('Temuan R1–R9', fmtInt((sev.critical || 0) + (sev.warning || 0)), `${sev.critical} kritis · ${sev.warning} perlu dicek · ${sev.info} info`, 'zap'),
    );

    clear($('#set-bar')).append(
        segbar([1, 2, 3, 4].map((k, i) => ({ label: `SET ${k}`, value: sets[k] || 0, color: SET_COLORS[i], darkText: i === 3 }))),
        legend([1, 2, 3, 4].map((k, i) => ({ type: 'rect', color: SET_COLORS[i], label: `SET ${k} · ${fmtInt(sets[k] || 0)}` }))),
    );
    const sideRow = (name, d = {}) => el('div', { style: { display: 'grid', gridTemplateColumns: '64px 1fr', gap: '10px', alignItems: 'center', marginBottom: '8px' } },
        el('b', {}, name),
        segbar([{ label: 'OK', value: d.OK || 0, color: C.good }, { label: 'OK*', value: d['OK*'] || 0, color: C.warning, darkText: true }, { label: 'NG', value: d.NG || 0, color: C.critical }]));
    clear($('#side-bars')).append(sideRow('FRONT', sum.front), sideRow('REAR', sum.rear),
        legend([
            { type: 'rect', color: C.good, label: `OK · F ${fmtInt(sum.front?.OK)} / R ${fmtInt(sum.rear?.OK)}` },
            { type: 'rect', color: C.warning, label: `OK* · F ${fmtInt(sum.front?.['OK*'])} / R ${fmtInt(sum.rear?.['OK*'])}` },
            { type: 'rect', color: C.critical, label: `NG · F ${fmtInt(sum.front?.NG)} / R ${fmtInt(sum.rear?.NG)}` },
        ]));

    // status titik di chip tool
    const rank = { critical: 3, warning: 2, info: 1 };
    $$('.tool-chip[data-tool]').forEach((b) => {
        const fs = ov.tool_findings?.[b.dataset.tool] || [];
        const worst = fs.reduce((w, f) => (rank[f.severity] > rank[w] ? f.severity : w), null);
        const dot = b.querySelector('.dot');
        dot.style.background = worst === 'critical' ? C.critical : worst === 'warning' ? C.warning : worst === 'info' ? C.s1 : '#334155';
        b.title = fs.length ? fs.map((f) => `${f.rule}: ${f.title}`).join('\n') : 'Tidak ada temuan';
    });

    renderAiClasses(ov);
    renderAiHealth(sum.ai_health || []);
    renderJigs(ov.jigs || []);
}

function kpi(k, v, s, ic) {
    return el('div', { class: 'kpi' }, el('div', { class: 'k' }, ic ? icon(ic, 14) : null, k), el('div', { class: 'v' }, v), el('div', { class: 's' }, s));
}

/* ------------------------------------------------------------------ nilai part */
async function loadPart() {
    $$('#part-tools .tool-chip').forEach((b) => b.classList.toggle('active', b.dataset.tool === state.partTool));
    const s = await getJSON('/api/monitoring/series', { date: state.date, scope: state.scope, model: state.model, tool: state.partTool });
    const m = s.metrics[0];
    const pts = toPoints(s, m.key);
    const canvas = $('#part-run');
    charts['part-run'] = destroy(charts['part-run']);
    charts['part-hist'] = destroy(charts['part-hist']);
    clear($('#part-title')).append(icon('ruler', 16), `${s.tool.label} · ${s.tool.type === 'intensity' ? 'Intensity' : 'Edge Width'}`);
    $('#part-sub').textContent = `${s.tool.purpose} · jalan saat: ${s.tool.runs_when} · ${fmtInt(pts.length)} part`;
    emptyOverlay(canvas, !pts.length);
    emptyOverlay($('#part-hist'), !pts.length, '');
    const failMode = failModeOf(s.tool);
    if (pts.length) {
        charts['part-run'] = runChart(canvas, { window: s.window, isDay: isDay(), points: pts, spikeIds: new Set(m.spike_ids), stats: m.stats, threshold: m.threshold, unit: m.unit, yTitle: `${m.label} (${m.unit})`, revisions: s.revisions, onPick: showPart, failMode });
        charts['part-hist'] = histogram($('#part-hist'), { values: pts.map((p) => p.y), threshold: m.threshold, stats: m.stats, unit: m.unit, outsideColor: FAIL_STYLE[failMode].color });
    }
    clear($('#part-legend')).append(runLegend(s, failMode));
    statTiles($('#part-tiles'), m, overview?.run?.parts_count, failMode);
    findingsList($('#part-findings'), s.findings);
}

/* ------------------------------------------------------------------ posisi XY */
async function loadXY() {
    const s = await getJSON('/api/monitoring/series', { date: state.date, scope: state.scope, model: state.model, tool: 'EDGE' });
    const mx = s.metrics.find((m) => m.key === 'x');
    const my = s.metrics.find((m) => m.key === 'y');
    const px = toPoints(s, 'x');
    const py = toPoints(s, 'y');
    for (const [id, m, pts, sub, tiles] of [['x-run', mx, px, '#x-sub', '#x-tiles'], ['y-run', my, py, '#y-sub', '#y-tiles']]) {
        charts[id] = destroy(charts[id]);
        const canvas = $(`#${id}`);
        emptyOverlay(canvas, !pts.length);
        if (pts.length) charts[id] = runChart(canvas, { window: s.window, isDay: isDay(), points: pts, spikeIds: new Set(m.spike_ids), stats: m.stats, threshold: m.threshold, unit: m.unit, yTitle: `${m.label} (${m.unit})`, revisions: s.revisions, onPick: showPart });
        $(sub).textContent = `EDGE (Edge Position) · acuan posisi frame · ${fmtInt(pts.length)} part`;
        statTiles($(tiles), m, overview?.run?.parts_count);
    }
    clear($('#xy-legend')).append(runLegend(s));

    const cols = s.columns;
    const ix = cols.indexOf('x');
    const iy = cols.indexOf('y');
    const sp = s.points.filter((p) => p[ix] !== null && p[iy] !== null).map((p) => ({ x: p[ix], y: p[iy], t: p[0], id: p[1], jdg: p[2], jig: p[4], shift: p[5] }));
    charts['xy-scatter'] = destroy(charts['xy-scatter']);
    emptyOverlay($('#xy-scatter'), !sp.length);
    if (sp.length) charts['xy-scatter'] = scatterXY($('#xy-scatter'), { points: sp, isDay: isDay(), thrX: mx.threshold, thrY: my.threshold, onPick: showPart });
    findingsList($('#xy-findings'), s.findings);
}

function renderJigs(jigs) {
    charts['jig-bar'] = destroy(charts['jig-bar']);
    const canvas = $('#jig-bar');
    emptyOverlay(canvas, !jigs.length, 'Nomor jig tidak tersedia di data (kolom Jig).');
    const tbl = $('#jig-table');
    clear(tbl);
    clear($('#jig-legend'));
    if (!jigs.length) return;
    const tot = jigs.reduce((a, j) => a + Number(j.n), 0);
    const mx = jigs.reduce((a, j) => a + Number(j.x) * Number(j.n), 0) / tot;
    const my = jigs.reduce((a, j) => a + Number(j.y) * Number(j.n), 0) / tot;
    const labels = jigs.map((j) => `Jig ${j.jig_no}`);
    const dx = jigs.map((j) => Number(j.x) - mx);
    const dy = jigs.map((j) => Number(j.y) - my);
    charts['jig-bar'] = bars(canvas, {
        labels,
        datasets: [{ label: 'Δ X', data: dx, color: C.s1 }, { label: 'Δ Y', data: dy, color: C.s2 }],
        yTitle: 'Selisih (px)',
        valueFmt: (v) => fmtSigned(v, 2),
    });
    $('#jig-legend').append(legend([{ type: 'rect', color: C.s1, label: 'Δ rata-rata X' }, { type: 'rect', color: C.s2, label: 'Δ rata-rata Y' }]));
    tbl.append(el('table', { class: 'tbl' },
        el('thead', {}, el('tr', {}, ...['Jig', 'Part', 'Rata-rata X', 'Rata-rata Y', 'Δ X', 'Δ Y'].map((h, i) => el('th', { class: i ? 'r' : '' }, h)))),
        el('tbody', {}, jigs.map((j, i) => el('tr', {}, el('td', {}, labels[i]), el('td', { class: 'r' }, fmtInt(j.n)), el('td', { class: 'r' }, fmtNum(j.x, 3)), el('td', { class: 'r' }, fmtNum(j.y, 3)),
            el('td', { class: 'r' }, fmtSigned(dx[i], 3)), el('td', { class: 'r' }, fmtSigned(dy[i], 3))))),
    ));
}

/* ------------------------------------------------------------------ AI */
async function loadAI() {
    $$('#ai-tools .tool-chip').forEach((b) => b.classList.toggle('active', b.dataset.tool === state.aiTool));
    const s = await getJSON('/api/monitoring/series', { date: state.date, scope: state.scope, model: state.model, tool: state.aiTool });
    const m = s.metrics[0];
    const pts = toPoints(s, 'score');
    charts['ai-run'] = destroy(charts['ai-run']);
    charts['ai-hist'] = destroy(charts['ai-hist']);
    clear($('#ai-title')).append(icon('cpu', 16), `${s.tool.label} · AI Classification (SET ${s.tool.set})`);
    $('#ai-sub').textContent = `${s.tool.purpose} · jalan saat: ${s.tool.runs_when} · ${fmtInt(pts.length)} part`;
    emptyOverlay($('#ai-run'), !pts.length, `Tidak ada part yang dinilai ${s.tool.label} pada periode ini (SET ${s.tool.set} tidak aktif).`);
    emptyOverlay($('#ai-hist'), !pts.length, '');
    if (pts.length) {
        charts['ai-run'] = runChart($('#ai-run'), { window: s.window, isDay: isDay(), points: pts, spikeIds: new Set(m.spike_ids), stats: m.stats, threshold: m.threshold, unit: m.unit, yTitle: 'Skor AI (%)', revisions: s.revisions, onPick: showPart, yMax: 100 });
        charts['ai-hist'] = histogram($('#ai-hist'), { values: pts.map((p) => p.y), threshold: m.threshold, stats: m.stats, unit: m.unit });
    }
    clear($('#ai-legend')).append(runLegend(s));
    statTiles($('#ai-tiles'), m, overview?.run?.parts_count);
    findingsList($('#ai-findings'), s.findings);
}

function renderAiClasses(ov) {
    const box = clear($('#ai-classes'));
    const aiStats = (ov.stats || []).filter((s) => s.tool_code.startsWith('FRONT') || s.tool_code.startsWith('REAR'));
    const rows = aiStats.filter((s) => s.extra?.classes && Object.keys(s.extra.classes).length);
    if (!rows.length) {
        box.append(el('div', { class: 'note' }, 'Belum ada data kelas AI.'));
        return;
    }
    const classColor = (c) => (/^(OK|PASS|GOOD)$/i.test(c) ? C.good : /^(NG|FAIL|BAD)$/i.test(c) ? C.critical : C.s1);
    const allClasses = [...new Set(rows.flatMap((r) => Object.keys(r.extra.classes)))];
    for (const r of rows) {
        const cls = r.extra.classes;
        const total = Object.values(cls).reduce((a, b) => a + b, 0);
        box.append(el('div', { style: { display: 'grid', gridTemplateColumns: '84px 1fr 150px', gap: '10px', alignItems: 'center', marginBottom: '9px' } },
            el('b', {}, r.tool_code.replace('_', ' ')),
            segbar(allClasses.map((c) => ({ label: c, value: cls[c] || 0, color: classColor(c) })), { thin: true }),
            el('span', { class: 'note num', style: { textAlign: 'right' } }, allClasses.map((c) => `${c} ${fmtInt(cls[c] || 0)}`).join(' · '), ` / ${fmtInt(total)}`)));
    }
    box.append(legend(allClasses.map((c) => ({ type: 'rect', color: classColor(c), label: `Kelas ${c}` }))));
}

function renderAiHealth(rows) {
    const box = clear($('#ai-health'));
    if (!rows.length) {
        box.append(el('div', { class: 'tbl-empty' }, 'Belum ada data.'));
        return;
    }
    box.append(el('table', { class: 'tbl' },
        el('thead', {}, el('tr', {}, ...['SET', 'Part', 'Skor FRONT', 'Skor REAR', 'FRONT OK*', 'FRONT NG', 'REAR OK*', 'REAR NG'].map((h, i) => el('th', { class: i ? 'r' : '' }, h)))),
        el('tbody', {}, rows.map((r) => el('tr', {},
            el('td', {}, el('span', { class: 'chip chip-set' }, `SET ${r.set}`), r.set > 1 ? el('span', { class: 'note' }, '  AI saja') : el('span', { class: 'note' }, '  AI + race')),
            el('td', { class: 'r' }, fmtInt(r.parts)),
            el('td', { class: 'r' }, fmtNum(r.front_score, 2)),
            el('td', { class: 'r' }, fmtNum(r.rear_score, 2)),
            el('td', { class: `r ${r.front['OK*'] ? 'cell-warn' : ''}` }, fmtInt(r.front['OK*'])),
            el('td', { class: `r ${r.front.NG ? 'cell-bad' : ''}` }, fmtInt(r.front.NG)),
            el('td', { class: `r ${r.rear['OK*'] ? 'cell-warn' : ''}` }, fmtInt(r.rear['OK*'])),
            el('td', { class: `r ${r.rear.NG ? 'cell-bad' : ''}` }, fmtInt(r.rear.NG)),
        ))),
    ));
}

/* ------------------------------------------------------------------ orkestrasi */
let loadSeq = 0;
async function loadAll() {
    const seq = ++loadSeq;
    setLoading(true);
    syncUrl();
    try {
        const ov = await getJSON('/api/monitoring/overview', { date: state.date, scope: state.scope, model: state.model });
        if (seq !== loadSeq) return;
        renderOverview(ov);
        await Promise.all([loadPart(), loadXY(), loadAI()]);
    } catch (e) {
        toast(`Gagal memuat grafik: ${e.message}`, 'err', 7000);
    } finally {
        if (seq === loadSeq) setLoading(false);
    }
}

function initControls() {
    const dateSel = $('#f-date');
    if (![...dateSel.options].some((o) => o.value === state.date)) {
        dateSel.prepend(el('option', { value: state.date }, state.date));
    }
    dateSel.value = state.date;
    dateSel.addEventListener('change', () => { state.date = dateSel.value; loadAll(); });
    const step = (dir) => {
        const i = dateSel.selectedIndex + dir;
        if (i < 0 || i >= dateSel.options.length) return;
        dateSel.selectedIndex = i;
        state.date = dateSel.value;
        loadAll();
    };
    $('#f-prev').addEventListener('click', () => step(1));
    $('#f-next').addEventListener('click', () => step(-1));

    const segBtns = $$('#f-scope button');
    const markScope = () => segBtns.forEach((b) => b.classList.toggle('active', b.dataset.scope === state.scope));
    markScope();
    segBtns.forEach((b) => b.addEventListener('click', () => { state.scope = b.dataset.scope; markScope(); loadAll(); }));

    $('#f-model').addEventListener('change', (e) => { state.model = e.target.value; loadAll(); });

    $$('#part-tools [data-tool]').forEach((b) => b.addEventListener('click', async () => {
        state.partTool = b.dataset.tool;
        syncUrl();
        $('#part-card').classList.add('chart-loading');
        try { await loadPart(); } catch (e) { toast(e.message, 'err'); } finally { $('#part-card').classList.remove('chart-loading'); }
    }));
    $$('#ai-tools [data-tool]').forEach((b) => b.addEventListener('click', async () => {
        state.aiTool = b.dataset.tool;
        syncUrl();
        try { await loadAI(); } catch (e) { toast(e.message, 'err'); }
    }));

    $$('[data-png]').forEach((b) => b.addEventListener('click', () => {
        const id = b.dataset.png;
        const tool = id.startsWith('part') ? state.partTool : id.startsWith('ai') ? state.aiTool : id;
        downloadPNG(charts[id], `grafik_${tool}_${state.date}_${state.scope}.png`);
    }));

    $('#jig-table-toggle').addEventListener('click', () => {
        $('#jig-table').classList.toggle('hidden');
        $('#jig-chart-box').classList.toggle('hidden');
    });

    $$('[data-export]').forEach((b) => b.addEventListener('click', async () => {
        setBusy(b, true, 'Membuat…');
        try {
            const r = await sendJSON('POST', '/api/exports', { date: state.date, scope: state.scope, model: state.model, format: b.dataset.export });
            toast(`${r.export.file_name} siap (${fmtInt(r.export.parts)} part).`);
            window.location.href = r.export.url;
        } catch (e) {
            toast(`Export gagal: ${e.message}`, 'err', 7000);
        } finally {
            setBusy(b, false);
        }
    }));
}

export default async function init() {
    initControls();
    await loadAll();
    if (['#part', '#xy', '#ai'].includes(window.location.hash)) {
        document.querySelector(window.location.hash)?.scrollIntoView({ block: 'start' });
    }
}
