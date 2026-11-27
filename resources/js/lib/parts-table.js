import { getJSON } from './api.js';
import { append, clear, el, icon } from './dom.js';
import { fmtDT, fmtInt, fmtNum, fmtTime } from './format.js';
import { showPart } from './part-modal.js';
import { resultChip, sideChip, toast } from './ui.js';

const GROUPS = {
    posisi: 'Posisi X, Y',
    routing: 'Routing (nilai part)',
    ai: 'AI Classification',
    race: 'Race',
    lain: 'Lainnya',
};

const num = (v) => (v === null || v === undefined ? null : Number(v));

function valCell(v, jdg, digits = 3, routing = false) {
    const n = num(v);
    if (n === null) return el('td', { class: 'r null' }, '–');
    const fail = jdg !== null && jdg !== undefined && Number(jdg) === 0;
    if (routing && fail) {
        const td = el('td', { class: 'r', title: 'Fail → pindah SET (routing, bukan NG)' }, fmtNum(n, digits));
        td.append(el('sup', { style: { color: 'var(--muted)', marginLeft: '3px' } }, 'F'));
        return td;
    }
    return el('td', { class: `r ${fail ? 'fail' : ''}`, title: fail ? 'Judge NG' : null }, fmtNum(n, digits));
}

function aiCell(row, side) {
    const s = row.set_no;
    if (!s) return el('td', { class: 'null' }, '–');
    const p = side === 'front' ? 'f' : 'r';
    const score = num(row[`${p}${s}_score`]);
    const cls = row[`${p}${s}_class`];
    const j = row[`${p}${s}_jdg`];
    if (score === null && !cls && (j === null || j === undefined)) return el('td', { class: 'null' }, '–');
    const fail = j !== null && j !== undefined && Number(j) === 0;
    return el('td', { class: `r ${fail ? 'fail' : ''}` }, `${cls || ''} ${score !== null ? fmtNum(score, 1) : ''}`.trim());
}

function raceCell(row, prefix, io) {
    const ok = num(row[`${prefix}_race_${io}_w`]);
    const ng = num(row[`${prefix}_race_${io}_ng_w`]);
    if (ok !== null) return valCell(ok, row[`${prefix}_race_${io}_jdg`]);
    if (ng !== null) {
        const td = valCell(ng, row[`${prefix}_race_${io}_ng_jdg`]);
        td.append(el('sup', { style: { color: 'var(--muted)', marginLeft: '3px' } }, 'NG'));
        td.title = 'Diukur di jalur RACE NG (AI Fail)';
        return td;
    }
    return el('td', { class: 'r null' }, '–');
}

const COLUMNS = [
    { key: 'no', label: '#', group: null, cls: 'r', render: (r, i) => el('td', { class: 'r muted' }, fmtInt(i)) },
    { key: 'time', label: 'Waktu', group: null, render: (r) => el('td', { title: fmtDT(r.measured_at) }, el('b', {}, fmtTime(r.measured_at)), el('span', { class: 'muted' }, `  ${fmtDT(r.prod_date)}`)) },
    { key: 'shift', label: 'Shift', group: null, cls: 'c', render: (r) => el('td', { class: 'c' }, `S${r.shift}`) },
    { key: 'set', label: 'SET', group: null, cls: 'c', render: (r) => el('td', { class: 'c' }, r.set_no ? el('span', { class: 'chip chip-set' }, `SET ${r.set_no}${Number(r.set_inferred) ? '*' : ''}`) : '–') },
    { key: 'front', label: 'FRONT', group: null, cls: 'c', render: (r) => el('td', { class: 'c' }, sideChip(r.front_result)) },
    { key: 'rear', label: 'REAR', group: null, cls: 'c', render: (r) => el('td', { class: 'c' }, sideChip(r.rear_result)) },
    { key: 'total', label: 'Total', group: null, cls: 'c', render: (r) => el('td', { class: 'c' }, resultChip(r.total_status, r.front_result, r.rear_result), Number(r.logic_mismatch) ? el('span', { class: 'chip chip-ng', title: 'Total Status kamera berbeda (R9)', style: { marginLeft: '4px' } }, 'R9') : null) },
    { key: 'edge_x', label: 'EDGE X', group: 'posisi', cls: 'r', render: (r) => valCell(r.edge_x, r.edge_jdg) },
    { key: 'edge_y', label: 'EDGE Y', group: 'posisi', cls: 'r', render: (r) => valCell(r.edge_y, r.edge_jdg) },
    { key: 'swash', label: 'SWASH TO JIG', group: 'routing', cls: 'r', render: (r) => valCell(r.swash_w, r.swash_jdg, 3, true) },
    { key: 'part', label: 'PART', group: 'routing', cls: 'r', render: (r) => valCell(r.part_w, r.part_jdg, 3, true) },
    { key: 'part2', label: 'PART 2', group: 'routing', cls: 'r', render: (r) => valCell(r.part2_w, r.part2_jdg, 3, true) },
    { key: 'ai_f', label: 'AI FRONT', group: 'ai', cls: 'r', render: (r) => aiCell(r, 'front') },
    { key: 'ai_r', label: 'AI REAR', group: 'ai', cls: 'r', render: (r) => aiCell(r, 'rear') },
    { key: 'f_in', label: 'F RACE IN', group: 'race', cls: 'r', render: (r) => raceCell(r, 'f', 'in') },
    { key: 'f_out', label: 'F RACE OUT', group: 'race', cls: 'r', render: (r) => raceCell(r, 'f', 'out') },
    { key: 'r_in', label: 'R RACE IN', group: 'race', cls: 'r', render: (r) => raceCell(r, 'r', 'in') },
    { key: 'r_out', label: 'R RACE OUT', group: 'race', cls: 'r', render: (r) => raceCell(r, 'r', 'out') },
    { key: 'intensity', label: 'Intensity', group: 'lain', cls: 'r', render: (r) => valCell(r.intensity_ref, null, 1) },
    { key: 'counter', label: 'Counter', group: 'lain', cls: 'r', render: (r) => el('td', { class: 'r' }, r.counter ?? '–') },
    { key: 'jig', label: 'Jig', group: 'lain', cls: 'c', render: (r) => el('td', { class: 'c' }, r.jig_no ?? '–') },
    { key: 'model', label: 'Model', group: 'lain', render: (r) => el('td', {}, r.model || '–') },
    { key: 'image', label: 'File gambar', group: 'lain', render: (r) => el('td', { class: 'muted' }, r.image_file || '–') },
];

/**
 * Tabel logging data per part.
 * base: parameter tetap (upload_id / date / model).
 */
export function createPartsTable(container, { base = {}, perPage = 50 } = {}) {
    const state = { base: { ...base }, page: 1, per_page: perPage, shift: '', result: '', set: '', q: '', sort: 'asc', groups: new Set(Object.keys(GROUPS)) };
    let controller = null;

    const summary = el('div', { class: 'toolbar', style: { gap: '6px' } });
    const shiftSel = el('select', { class: 'select sm', 'aria-label': 'Filter shift' },
        el('option', { value: '' }, 'Semua shift'), el('option', { value: '1' }, 'Shift 1 (07.30–20.00)'), el('option', { value: '2' }, 'Shift 2 (20.00–07.30)'));
    const resultSel = el('select', { class: 'select sm', 'aria-label': 'Filter hasil' },
        el('option', { value: '' }, 'Semua hasil'), el('option', { value: 'OK' }, 'OK'), el('option', { value: 'OK*' }, 'OK* (AI fail, race pass)'),
        el('option', { value: 'NG' }, 'NG'), el('option', { value: 'MISMATCH' }, 'Beda Total Status (R9)'));
    const setSel = el('select', { class: 'select sm', 'aria-label': 'Filter SET' },
        el('option', { value: '' }, 'Semua SET'), ...[1, 2, 3, 4].map((s) => el('option', { value: String(s) }, `SET ${s}`)));
    const sortSel = el('select', { class: 'select sm', 'aria-label': 'Urutan' }, el('option', { value: 'asc' }, 'Terlama dulu'), el('option', { value: 'desc' }, 'Terbaru dulu'));
    const perSel = el('select', { class: 'select sm', 'aria-label': 'Baris per halaman' }, ...[50, 100, 200, 500].map((n) => el('option', { value: String(n), selected: n === perPage }, `${n} baris`)));
    const search = el('input', { class: 'input sm', type: 'search', placeholder: 'Cari counter / file gambar', style: { width: '210px' } });
    const groupBtns = el('div', { class: 'tool-chips' }, Object.entries(GROUPS).map(([k, label]) => {
        const b = el('button', { class: 'tool-chip active', type: 'button', dataset: { g: k } }, label);
        b.addEventListener('click', () => {
            if (state.groups.has(k)) state.groups.delete(k);
            else state.groups.add(k);
            b.classList.toggle('active', state.groups.has(k));
            render(lastData);
        });
        return b;
    }));

    const tableWrap = el('div', { class: 'table-wrap tall' });
    const pager = el('div', { class: 'pager' });
    container.append(
        el('div', { class: 'toolbar', style: { justifyContent: 'space-between', marginBottom: '10px' } }, summary),
        el('div', { class: 'toolbar', style: { marginBottom: '10px' } }, shiftSel, resultSel, setSel, sortSel, perSel, search),
        el('div', { class: 'toolbar', style: { marginBottom: '10px' } }, el('span', { class: 'note' }, 'Kolom:'), groupBtns),
        tableWrap,
        pager,
    );

    let lastData = null;
    let tSearch = null;
    const reload = () => {
        state.page = 1;
        load();
    };
    shiftSel.addEventListener('change', () => { state.shift = shiftSel.value; reload(); });
    resultSel.addEventListener('change', () => { state.result = resultSel.value; reload(); });
    setSel.addEventListener('change', () => { state.set = setSel.value; reload(); });
    sortSel.addEventListener('change', () => { state.sort = sortSel.value; reload(); });
    perSel.addEventListener('change', () => { state.per_page = Number(perSel.value); reload(); });
    search.addEventListener('input', () => {
        clearTimeout(tSearch);
        tSearch = setTimeout(() => { state.q = search.value.trim(); reload(); }, 350);
    });

    function renderSummary(s) {
        clear(summary);
        if (!s) return;
        append(summary, [
            el('span', { class: 'chip chip-muted' }, `${fmtInt(s.n)} part`),
            el('span', { class: 'chip chip-ok' }, icon('check-circle', 12), `OK ${fmtInt(s.ok)}`),
            el('span', { class: 'chip chip-okstar' }, icon('alert-triangle', 12), `OK* ${fmtInt(s.okstar)}`),
            el('span', { class: 'chip chip-ng' }, icon('alert-octagon', 12), `NG ${fmtInt(s.ng)}`),
            s.mismatch ? el('span', { class: 'chip chip-ng' }, `Beda Total Status ${fmtInt(s.mismatch)}`) : null,
            s.first_at ? el('span', { class: 'note' }, `${fmtDT(s.first_at)} s.d. ${fmtDT(s.last_at)}`) : null,
        ]);
    }

    function render(data) {
        if (!data) return;
        const cols = COLUMNS.filter((c) => !c.group || state.groups.has(c.group));
        const headTop = [];
        let i = 0;
        while (i < cols.length) {
            const g = cols[i].group;
            let span = 1;
            while (i + span < cols.length && cols[i + span].group === g) span++;
            headTop.push(el('th', { class: 'grp', colspan: span }, g ? GROUPS[g] : ''));
            i += span;
        }
        const thead = el('thead', {},
            el('tr', {}, headTop),
            el('tr', {}, cols.map((c) => el('th', { class: c.cls || '', style: { top: '33px' } }, c.label))),
        );
        const offset = (data.meta.page - 1) * data.meta.per_page;
        const tbody = el('tbody', {});
        if (!data.data.length) {
            tbody.append(el('tr', {}, el('td', { colspan: cols.length, class: 'tbl-empty' }, 'Tidak ada data untuk filter ini.')));
        }
        data.data.forEach((row, idx) => {
            const tr = el('tr', { class: 'clickable', title: 'Klik untuk detail part' }, cols.map((c) => c.render(row, offset + idx + 1)));
            tr.addEventListener('click', () => showPart(row.id));
            tbody.append(tr);
        });
        clear(tableWrap).append(el('table', { class: 'tbl' }, thead, tbody));

        clear(pager);
        const m = data.meta;
        const prev = el('button', { class: 'btn sm', type: 'button', disabled: m.page <= 1 }, icon('chevron-left', 14), 'Sebelumnya');
        const next = el('button', { class: 'btn sm', type: 'button', disabled: m.page >= m.last_page }, 'Berikutnya', icon('chevron-right', 14));
        prev.addEventListener('click', () => { state.page = Math.max(1, m.page - 1); load(); });
        next.addEventListener('click', () => { state.page = Math.min(m.last_page, m.page + 1); load(); });
        pager.append(
            el('span', {}, `Menampilkan ${fmtInt(m.total ? offset + 1 : 0)}–${fmtInt(Math.min(offset + m.per_page, m.total))} dari ${fmtInt(m.total)} baris · halaman ${fmtInt(m.page)} / ${fmtInt(m.last_page)}`),
            el('div', { class: 'btns' }, prev, next),
        );
    }

    async function load() {
        controller?.abort();
        controller = new AbortController();
        tableWrap.classList.add('chart-loading');
        try {
            const params = { ...state.base, page: state.page, per_page: state.per_page, shift: state.shift, result: state.result, set: state.set, q: state.q, sort: state.sort };
            const data = await getJSON('/api/parts', params, { signal: controller.signal });
            lastData = data;
            renderSummary(data.summary);
            render(data);
        } catch (e) {
            if (e.name !== 'AbortError') toast(`Gagal memuat data logging: ${e.message}`, 'err');
        } finally {
            tableWrap.classList.remove('chart-loading');
        }
    }

    return {
        load,
        setBase(base) {
            state.base = { ...base };
            state.page = 1;
            return load();
        },
    };
}
