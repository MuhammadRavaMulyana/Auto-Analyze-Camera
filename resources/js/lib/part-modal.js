import { getJSON } from './api.js';
import { el, icon } from './dom.js';
import { fmtDT, fmtNum, fmtInt } from './format.js';
import { openModal, resultChip, sideChip, toast } from './ui.js';

const GROUP_LABEL = { posisi: 'Posisi', routing: 'Routing', ai: 'AI Classification', race: 'Race', tambahan: 'Tambahan' };

function jdgCell(j, group) {
    if (j === null || j === undefined) return el('td', { class: 'c null' }, '–');
    if (group === 'routing') {
        // tool routing: Fail = pindah SET, bukan NG
        return el('td', { class: 'c' }, Number(j) === 1 ? el('span', { class: 'chip chip-info' }, 'Pass') : el('span', { class: 'chip chip-muted', title: 'Pindah SET' }, 'Fail'));
    }
    return Number(j) === 1 ? el('td', { class: 'c' }, el('span', { class: 'chip chip-ok' }, 'OK')) : el('td', { class: 'c' }, el('span', { class: 'chip chip-ng' }, 'NG'));
}

function routeStep(label, jdg) {
    const cls = jdg === null || jdg === undefined ? '' : Number(jdg) === 1 ? 'pass' : 'fail';
    const txt = jdg === null || jdg === undefined ? `${label}: –` : `${label}: ${Number(jdg) === 1 ? 'Pass' : 'Fail'}`;
    return el('span', { class: `route-step ${cls}` }, txt);
}

/** Modal detail satu part: konteks, jalur routing SET, dan nilai semua tool vs threshold. */
export async function showPart(id) {
    let d;
    try {
        d = await getJSON(`/api/parts/${id}`);
    } catch (e) {
        toast(`Gagal memuat part: ${e.message}`, 'err');
        return;
    }
    const p = d.part;
    const byCode = Object.fromEntries(d.tools.map((t) => [t.code, t]));
    const arrow = () => el('span', { class: 'route-arrow' }, '→');

    const route = el('div', { class: 'route-path' }, routeStep('EDGE', byCode.EDGE?.jdg), arrow(), routeStep('SWASH TO JIG', byCode.SWASH_TO_JIG?.jdg));
    if (byCode.PART?.ran) route.append(arrow(), routeStep('PART', byCode.PART.jdg));
    if (byCode.PART_2?.ran) route.append(arrow(), routeStep('PART 2', byCode.PART_2.jdg));
    route.append(arrow(), el('span', { class: 'route-step set' }, p.set_no ? `SET ${p.set_no}${Number(p.set_inferred) ? ' (disimpulkan)' : ''}` : 'SET ?'));

    const img = d.image_url
        ? el('a', { href: d.image_url, target: '_blank', rel: 'noopener', class: 'btn sm' }, icon('image', 15), 'Buka gambar')
        : el('span', { class: 'note' }, p.image_file ? 'Atur IMAGE_BASE_URL di .env agar nama file bisa dibuka sebagai link.' : 'Nama file gambar tidak ada di data.');

    const kv = el('div', { class: 'kv' },
        ...[
            ['Waktu', fmtDT(p.measured_at)],
            ['Tanggal produksi · Shift', `${fmtDT(p.prod_date)} · ${d.shift_label}`],
            ['Model · Revisi', `${p.model || '–'} · ${p.program_rev || '–'}`],
            ['Counter · Jig', `${p.counter ?? '–'} · ${p.jig_no ?? '–'}`],
            ['File gambar', p.image_file || '–'],
            ['File upload', d.upload ? `#${d.upload.id} ${d.upload.original_name}` : '–'],
        ].map(([k, v]) => el('div', {}, el('div', { class: 'k' }, k), el('div', { class: 'v' }, v))),
    );

    const results = el('div', { style: { display: 'flex', gap: '10px', flexWrap: 'wrap', alignItems: 'center' } },
        el('span', { class: 'note' }, 'FRONT'), sideChip(p.front_result),
        el('span', { class: 'note' }, 'REAR'), sideChip(p.rear_result),
        el('span', { class: 'note' }, 'Total (hitung ulang)'), resultChip(p.total_status, p.front_result, p.rear_result),
        el('span', { class: 'note' }, 'Total kamera'), p.total_status_cam ? sideChip(p.total_status_cam) : el('span', { class: 'chip chip-muted' }, '–'),
    );
    const warn = [];
    if (Number(p.logic_mismatch)) warn.push(el('div', { class: 'callout' }, icon('alert-octagon', 16), 'Audit logika (R9): Total Status hitung ulang berbeda dengan Total Status kamera — cek centang Total Status / Execute Condition.'));
    if (p.exec_violation) warn.push(el('div', { class: 'callout' }, icon('alert-triangle', 16), `Execute Condition: ${p.exec_violation}`));

    const rows = [];
    let group = null;
    for (const t of d.tools) {
        if (t.group !== group) {
            group = t.group;
            rows.push(el('tr', {}, el('td', { colspan: 7, style: { background: 'var(--panel-2)', color: 'var(--muted)', fontWeight: '800', fontSize: '11px', letterSpacing: '.08em', textTransform: 'uppercase' } }, GROUP_LABEL[group] || group)));
        }
        t.metrics.forEach((m, i) => {
            const v = m.value === null || m.value === undefined ? null : Number(m.value);
            const out = t.group !== 'routing' && v !== null && ((m.lower !== null && v < m.lower) || (m.upper !== null && v > m.upper));
            const name = t.metrics.length > 1 ? `${t.label} ${m.key.toUpperCase()}` : t.label;
            rows.push(el('tr', { class: t.ran ? '' : 'dim' },
                el('td', {}, el('b', {}, name), t.ran ? null : el('span', { class: 'note' }, '  (tidak jalan)')),
                el('td', { class: 'c' }, i === 0 && t.class ? t.class : '–'),
                el('td', { class: `r ${out ? 'fail' : v === null ? 'null' : ''}` }, v === null ? '–' : fmtNum(v, 3)),
                el('td', { class: 'r' }, m.lower !== null ? fmtNum(m.lower) : '–'),
                el('td', { class: 'r' }, m.upper !== null ? fmtNum(m.upper) : '–'),
                el('td', {}, m.unit || ''),
                i === 0 ? jdgCell(t.jdg, t.group) : el('td', { class: 'c null' }, ''),
            ));
        });
    }
    const table = el('div', { class: 'table-wrap', style: { maxHeight: '420px' } },
        el('table', { class: 'tbl' },
            el('thead', {}, el('tr', {}, ...['Tool', 'Kelas AI', 'Nilai', 'Batas bawah', 'Batas atas', 'Satuan', 'Judge'].map((h, i) => el('th', { class: i >= 2 && i <= 4 ? 'r' : i === 6 || i === 1 ? 'c' : '' }, h)))),
            el('tbody', {}, rows),
        ),
    );

    openModal(`Detail part #${fmtInt(p.id)} — ${fmtDT(p.measured_at)}`,
        el('div', { style: { display: 'flex', flexDirection: 'column', gap: '14px' } },
            kv,
            el('div', { class: 'card' }, el('div', { class: 'card-title', style: { marginBottom: '10px' } }, icon('git-branch', 16), 'Jalur routing (hitung ulang)'), route, el('div', { style: { marginTop: '12px' } }, results)),
            ...warn,
            el('div', { style: { display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: '10px' } }, el('div', { class: 'card-title' }, icon('table', 16), 'Nilai 20 tool'), img),
            table,
        ),
    );
}
