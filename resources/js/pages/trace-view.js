/**
 * Tampilan analisa tracing: kotak kode berwarna (hijau/kuning/merah), tooltip, pop-up lebar per kode / per pos /
 * antar pos, dan tabel tracking (format Log Tracking) yang dipakai di bagian 02 & 03.
 */
import { $, append, clear, el, icon } from '../lib/dom.js';
import { fmtInt } from '../lib/format.js';
import { openModal } from '../lib/ui.js';
import { downloadFile } from './download.js';

/** Nama file standar yang bisa diklik untuk langsung mengunduh file CSV-nya (bukti mentah). */
export function stdFileLink(name, fileId) {
    if (!name) return '–';
    if (!fileId) return el('span', { class: 'std-name' }, name);
    const a = el('button', { type: 'button', class: 'std-dl', title: `Unduh ${name} (file standar hasil rename)` },
        icon('download', 12), el('span', {}, name));
    a.addEventListener('click', (e) => {
        e.stopPropagation();
        downloadFile(`/api/trace/files/${fileId}/download`, `Menyiapkan ${name}…`);
    });
    return a;
}

export const Q_LABEL = { green: 'Good', yellow: 'Diulang → OK', red: 'NG lolos', none: 'Tidak ada data' };
export const Q_LONG = {
    green: 'HIJAU — lewat 1× tanpa pengulangan, nilai (bila ada) dalam batas',
    yellow: 'KUNING — diulang di log yang sama, hasil akhir OK (termasuk NG yang diulang sampai OK)',
    red: 'MERAH — nilai NG (out of range) dan tidak diulang lagi → lolos padahal NG',
    none: 'ABU — tidak ada catatan di log ini',
};
const STATE_TXT = {
    lewat: 'Lewat', tidak_lewat: 'Tidak lewat', tidak_bisa: 'Tidak bisa ditrace',
    tidak_ada_log: 'Log tidak ada', tanpa_serial: 'Log tanpa serial', tidak_mencakup: 'Log belum mencakup tanggal',
    perbaikan: 'Log diperbaiki di mesin', belum_aktif: 'Log belum aktif',
};

export const dur = (s) => {
    if (s === null || s === undefined) return '–';
    const neg = s < 0 ? '-' : '';
    s = Math.abs(s);
    if (s < 60) return `${neg}${s} dtk`;
    if (s < 3600) return `${neg}${Math.floor(s / 60)} mnt${s % 60 ? ` ${s % 60} dtk` : ''}`;
    return `${neg}${Math.floor(s / 3600)} jam${Math.floor((s % 3600) / 60) ? ` ${Math.floor((s % 3600) / 60)} mnt` : ''}`;
};
const num = (v) => (v === null || v === undefined ? '–' : Number.isInteger(Number(v)) ? String(Number(v)) : Number(v).toFixed(2));
const hms = (at) => (at ? at.slice(11, 19) : '–');

export function qChip(q, text) {
    return el('span', { class: `qchip q-${q || 'none'}` }, text || Q_LABEL[q || 'none']);
}

export function qLegend() {
    return el('div', { class: 'q-legend' }, ['green', 'yellow', 'red', 'none'].map((q) => el('span', {}, el('i', { class: `q-dot q-${q}` }), Q_LONG[q])));
}

/* ------------------------------------------------------------------ tooltip */
let tipEl = null;
export function tip(node, content) {
    node.addEventListener('mouseenter', () => {
        tipEl ??= document.body.appendChild(el('div', { class: 'qtip', role: 'tooltip' }));
        clear(tipEl);
        append(tipEl, typeof content === 'function' ? content() : content);
        tipEl.classList.add('show');
        const r = node.getBoundingClientRect();
        const w = tipEl.offsetWidth;
        const h = tipEl.offsetHeight;
        let left = r.left + r.width / 2 - w / 2;
        left = Math.max(8, Math.min(left, window.innerWidth - w - 8));
        let top = r.top - h - 10;
        if (top < 8) top = r.bottom + 10;
        tipEl.style.left = `${left}px`;
        tipEl.style.top = `${top}px`;
    });
    node.addEventListener('mouseleave', () => tipEl?.classList.remove('show'));
    node.addEventListener('click', () => tipEl?.classList.remove('show'));
    return node;
}

/* 3 alasan kotak kosong — dibedakan supaya tidak tertukar saat presentasi */
export const KIND = {
    tidak_lewat: { tag: 'TIDAK LEWAT', note: 'File log tanggal itu ada, serial ini tidak ada di dalamnya' },
    file_belum_ada: { tag: 'FILE BELUM ADA', note: 'File log-nya belum diunduh/diupload — bukan berarti part tidak lewat' },
    status_mesin: { tag: 'STATUS MESIN', note: 'Mesin memang belum mengeluarkan data (perbaikan / belum aktif / tanpa serial)' },
};

export function kindLegend() {
    return el('div', { class: 'q-legend' }, Object.entries(KIND).map(([k, v]) =>
        el('span', {}, el('i', { class: `q-dot k-${k}` }), el('b', {}, v.tag), ` — ${v.note}`)));
}

function codeTip(c, t) {
    const ev = c.events || [];
    const k = KIND[c.kind] || null;
    const dmy = (d) => (d ? d.split('-').reverse().join('-') : '–');
    return [
        el('b', {}, `Kode ${c.code} · ${c.pos} · ${c.log_label}`),
        // bukti: tanggal + shift + jam (pengganti dropdown tanggal/shift)
        el('div', { class: 'qtip-row' }, ev.length ? qChip(c.quality) : el('span', { class: `qchip k-${c.kind}` }, k ? k.tag : 'TIDAK ADA DATA'),
            ev.length ? ` ${ev.length}× · tanggal QR ${dmy(t?.date)} · Shift ${[...new Set(ev.map((e) => e.shift).filter(Boolean))].join(', ') || '–'}` : ''),
        ev.length ? el('div', { class: 'qtip-times' }, ev.slice(0, 6).map((e) => el('div', {}, `${e.cycle}. ${dmy((e.at || '').slice(0, 10))} ${e.time}`,
            e.shift ? ` · Shift ${e.shift}` : '',
            e.value !== null && e.value !== undefined ? ` = ${num(e.value)}${e.judgement ? ` ${e.judgement}` : ''}` : '',
            e.gap_prev !== null && e.gap_prev !== undefined ? ` (+${dur(e.gap_prev)})` : ''))) : null,
        el('div', { class: 'qtip-txt' }, c.explain || c.reason || ''),
        el('div', { class: 'qtip-hint' }, 'Klik untuk detail lengkap'),
    ];
}

/* ------------------------------------------------------------------ alur pos (kotak + panah) */
export function renderFlow(t) {
    const codes = Object.fromEntries(t.codes.map((c) => [c.code, c]));
    const steps = Object.fromEntries((t.analysis?.between?.steps || []).map((s) => [s.to, s]));
    const flow = el('div', { class: 'flow' });
    t.flow.forEach((f, i) => {
        if (i) {
            const s = steps[f.key];
            flow.append(el('div', { class: 'flow-arrow' }, el('span', { class: 'arr' }, '→'), s ? el('small', { class: s.negative ? 'neg' : '' }, dur(s.gap)) : null));
        }
        const card = el('div', { class: `flow-step ${f.state} q-${f.quality || 'none'}`, tabindex: '0', role: 'button', 'aria-label': `Detail pos ${f.name}` },
            el('h4', {}, el('span', {}, f.name), el('span', { class: 'note' }, `${f.base}–${f.base + 3}`)),
            el('div', { class: 'st' }, STATE_TXT[f.state] || f.state, f.quality && f.quality !== 'none' ? qChip(f.quality) : null),
            el('div', { class: 'tm' }, f.first ? `${hms(f.first)}${f.last && f.last !== f.first ? ` – ${hms(f.last)}` : ''}` : '–'),
            el('div', { class: 'tm sub' }, f.first ? `${f.cycles} cycle · di pos ${dur(f.dwell)} · Shift ${f.shifts?.join(', ') || '–'}` : ''),
            el('div', { class: 'flow-logs' }, f.logs.map((l) => {
                const c = codes[l.code];
                const box = el('button', {
                    type: 'button', 'aria-label': `Detail kode ${l.code}`,
                    class: `flow-log q-${l.count ? l.quality : 'none'} ${l.count ? '' : `empty k-${l.kind || 'tidak_lewat'}`}`,
                }, String(l.code), el('span', { class: 'x' }, l.count > 1 ? `${l.count}×` : l.count ? '✓' : '–'));
                tip(box, () => codeTip(c, t));
                box.addEventListener('click', (e) => {
                    e.stopPropagation();
                    openCodePopup(t, l.code);
                });
                return box;
            })),
            el('div', { class: 'flow-more' }, 'Detail pos ›'));
        tip(card, () => [el('b', {}, f.name), el('div', { class: 'qtip-txt' }, f.summary || ''), el('div', { class: 'qtip-hint' }, 'Klik kotak pos untuk resume pos ini')]);
        card.addEventListener('click', () => openPosPopup(t, f.key));
        card.addEventListener('keydown', (e) => (e.key === 'Enter' ? openPosPopup(t, f.key) : null));
        flow.append(card);
    });
    return flow;
}

/* ------------------------------------------------------------------ pop-up kode (1 log) */
export function openCodePopup(t, code) {
    const c = t.codes.find((x) => x.code === code);
    if (!c) return;
    const ev = c.events || [];
    const body = el('div', { class: 'pop' });
    body.append(el('div', { class: 'pop-head' },
        ev.length ? qChip(c.quality) : el('span', { class: `qchip k-${c.kind || 'tidak_lewat'}` }, (KIND[c.kind] || {}).tag || 'TIDAK ADA DATA'),
        el('span', { class: 'chip chip-muted' }, `${ev.length}× tercatat`),
        ev.length ? el('span', { class: 'chip chip-info' }, `Shift ${[...new Set(ev.map((e) => e.shift).filter(Boolean))].join(', ') || '–'}`) : null,
        c.total_gap !== null && c.total_gap !== undefined ? el('span', { class: 'chip chip-set' }, `Total jeda cycle 1 → ${ev.length}: ${dur(c.total_gap)}`) : null,
        el('span', { class: 'note' }, `Serial ${t.serial} · tanggal QR ${t.date.split('-').reverse().join('-')}`)));
    body.append(el('div', { class: ev.length ? `pop-explain q-${c.quality}` : `pop-explain k-${c.kind || 'tidak_lewat'}` },
        icon(c.quality === 'red' ? 'alert-octagon' : c.quality === 'yellow' ? 'alert-triangle' : 'info', 16),
        el('span', {}, c.explain || c.reason || '')));
    if (ev.length) {
        const chain = el('div', { class: 'chain' });
        ev.forEach((e, i) => {
            if (i) chain.append(el('div', { class: 'chain-arrow' }, el('span', {}, '→'), el('small', {}, `jeda ${dur(e.gap_prev)}`)));
            chain.append(el('div', { class: `chain-box j-${(e.judgement || 'x').toLowerCase()}` },
                el('div', { class: 'cb-t' }, `Cycle ${e.cycle}`),
                el('div', { class: 'cb-time' }, e.clock_ok ? e.time : `${e.at} (jam salah)`),
                el('div', { class: 'cb-sub' }, `Shift ${e.shift ?? '–'}${e.dc !== null && e.dc !== undefined ? ` · DC ${e.dc}` : ''}`),
                e.value !== null && e.value !== undefined ? el('div', { class: 'cb-val' }, `${e.label || 'Nilai'}: `, el('b', {}, num(e.value))) : null,
                e.upper !== null && e.upper !== undefined ? el('div', { class: 'cb-sub' }, `batas ${num(e.lower)} – ${num(e.upper)}`) : null,
                e.judgement ? el('span', { class: `qchip ${e.judgement === 'NG' ? 'q-red' : 'q-green'}` }, e.judgement) : null,
                e.abnormal ? el('div', { class: 'cb-warn' }, 'nilai tidak wajar') : null));
        });
        body.append(el('div', { class: 'pop-sec' }, 'Urutan cycle di log ini (kotak → panah = jeda antar cycle)'), chain);
        body.append(el('div', { class: 'table-wrap' }, el('table', { class: 'tbl' },
            el('thead', {}, el('tr', {}, ...['Cycle', 'Jam', 'Shift', 'DC', 'Nilai', 'Lower', 'Upper', 'Hasil', 'Jeda dari cycle sebelumnya', 'File standar'].map((h) => el('th', {}, h)))),
            el('tbody', {}, ev.map((e) => el('tr', {},
                el('td', {}, el('b', {}, String(e.cycle))), el('td', { class: 'mono' }, e.clock_ok ? e.time : `${e.at}*`), el('td', {}, e.shift ?? '–'), el('td', {}, e.dc ?? '–'),
                el('td', {}, e.value !== null && e.value !== undefined ? `${num(e.value)}${e.label ? ` (${e.label})` : ''}` : '–'),
                el('td', {}, num(e.lower)), el('td', {}, num(e.upper)),
                el('td', {}, e.judgement ? el('span', { class: `qchip ${e.judgement === 'NG' ? 'q-red' : 'q-green'}` }, e.judgement) : '–'),
                el('td', {}, e.gap_prev !== null && e.gap_prev !== undefined ? dur(e.gap_prev) : '–'),
                el('td', {}, stdFileLink(e.file, e.file_id))))))));
        if (ev.length > 1) {
            body.append(el('div', { class: 'pop-total' }, `Kesimpulan: ${ev.length} cycle di kode ${c.code}, total jeda cycle 1 → ${ev.length} = ${dur(c.total_gap)}`,
                ev.length > 2 ? ` (${ev.slice(1).map((e) => `${e.cycle - 1}→${e.cycle}: ${dur(e.gap_prev)}`).join(', ')})` : '', '.'));
        }
    }
    if ([13, 23].includes(c.code)) append(body, [weightPanel(t)]);
    body.append(qLegend());
    openModal(`Kode ${c.code} · ${c.pos} · ${c.log_label}`, body, { width: 1180 });
}

/* ------------------------------------------------------------------ pop-up pos (antar log dalam 1 pos) */
export function openPosPopup(t, key) {
    const p = t.analysis?.positions?.[key];
    const f = t.flow.find((x) => x.key === key);
    if (!p || !f) return;
    const codes = t.codes.filter((c) => c.pos_key === key);
    const body = el('div', { class: 'pop' });
    body.append(el('div', { class: 'pop-head' }, qChip(p.quality),
        p.n_events ? el('span', { class: 'chip chip-muted' }, `Masuk ${hms(p.first)} · keluar ${hms(p.last)}`) : null,
        p.n_events ? el('span', { class: 'chip chip-set' }, `Lama di pos ${dur(p.dwell)}`) : null,
        p.n_events ? el('span', { class: 'chip chip-info' }, `${p.cycles.length} cycle · Shift ${f.shifts?.join(', ') || '–'}`) : null));
    body.append(el('div', { class: `pop-explain q-${p.quality}` }, icon('info', 16), el('span', {}, p.summary)));
    // per cycle: log0 -> log1 -> log2 -> log3 dengan jeda
    p.cycles.forEach((cy, i) => {
        if (i) body.append(el('div', { class: 'cycle-gap' }, `↓ jeda antar cycle ${cy.no - 1} → ${cy.no}: ${dur(cy.gap_from_prev)}`));
        const chain = el('div', { class: 'chain' });
        cy.steps.forEach((s, j) => {
            if (j) chain.append(el('div', { class: 'chain-arrow' }, el('span', {}, '→'), el('small', {}, dur(s.gap_prev))));
            const c = codes.find((x) => x.code === s.code);
            chain.append(el('div', { class: `chain-box j-${(s.judgement || 'x').toLowerCase()}` },
                el('div', { class: 'cb-t' }, `Kode ${s.code} · log ${s.log_no}`),
                el('div', { class: 'cb-sub' }, c?.log_label || ''),
                el('div', { class: 'cb-time' }, s.time),
                s.value !== null && s.value !== undefined ? el('div', { class: 'cb-val' }, `${s.label}: `, el('b', {}, num(s.value))) : null,
                s.upper !== null && s.upper !== undefined ? el('div', { class: 'cb-sub' }, `batas ${num(s.lower)} – ${num(s.upper)}`) : null,
                s.judgement ? el('span', { class: `qchip ${s.judgement === 'NG' ? 'q-red' : 'q-green'}` }, s.judgement) : null));
        });
        body.append(el('div', { class: 'pop-sec' }, `Cycle ${cy.no} · ${hms(cy.start)} – ${hms(cy.end)} · durasi ${dur(cy.span)} · Shift ${cy.shift ?? '–'}`), chain);
    });
    if (!p.cycles.length) body.append(el('div', { class: 'callout' }, icon('info', 16), 'Serial ini tidak punya catatan dengan jam valid di pos ini.'));
    // ringkasan per kode
    body.append(el('div', { class: 'pop-sec' }, 'Ringkasan per log (klik kode untuk detail)'),
        el('div', { class: 'table-wrap' }, el('table', { class: 'tbl' },
            el('thead', {}, el('tr', {}, ...['Kode', 'Log mesin', 'Status', 'Tercatat', 'Jam', 'Total jeda', 'Penjelasan'].map((h) => el('th', {}, h)))),
            el('tbody', {}, codes.map((c) => {
                const tr = el('tr', { class: 'clickable' },
                    el('td', {}, el('span', { class: `qbox q-${c.n ? c.quality : 'none'}` }, String(c.code))), el('td', {}, c.log_label), el('td', {}, qChip(c.n ? c.quality : 'none')),
                    el('td', {}, c.n ? `${c.n}×` : '–'), el('td', { class: 'mono' }, c.events.map((e) => e.time).join(', ') || '–'),
                    el('td', {}, c.n > 1 ? dur(c.total_gap) : '–'), el('td', { class: 'wrap note' }, c.explain || c.reason || ''));
                tr.addEventListener('click', () => openCodePopup(t, c.code));
                return tr;
            })))));
    if (p.measures?.length) {
        body.append(el('div', { class: 'pop-sec' }, 'Nilai ukur di pos ini'),
            el('div', { class: 'table-wrap' }, el('table', { class: 'tbl' },
                el('thead', {}, el('tr', {}, ...['Kode', 'Cycle', 'Jam', 'Nilai', 'Lower', 'Upper', 'Hasil'].map((h) => el('th', {}, h)))),
                el('tbody', {}, p.measures.map((m) => el('tr', {}, el('td', {}, String(m.code)), el('td', {}, String(m.cycle)), el('td', { class: 'mono' }, m.time),
                    el('td', {}, `${num(m.value)} (${m.label || ''})`), el('td', {}, num(m.lower)), el('td', {}, num(m.upper)),
                    el('td', {}, m.judgement ? el('span', { class: `qchip ${m.judgement === 'NG' ? 'q-red' : 'q-green'}` }, m.judgement) : 'tanpa batas')))))));
    }
    body.append(qLegend());
    openModal(`Resume pos ${p.name} · serial ${t.serial}`, body, { width: 1180 });
}

/* ------------------------------------------------------------------ pop-up antar pos + resume total */
export function openBetweenPopup(t) {
    const a = t.analysis;
    if (!a) return;
    const b = a.between;
    const body = el('div', { class: 'pop' });
    body.append(el('div', { class: 'pop-head' }, qChip(a.overall.quality, `Kesimpulan: ${Q_LABEL[a.overall.quality]}`),
        el('span', { class: 'note' }, `Serial ${t.serial} · tanggal QR ${t.date.split('-').reverse().join('-')} · DC ${t.dc_codes.join(', ') || '–'}`)));
    const chain = el('div', { class: 'chain big' });
    const posList = t.flow.map((f) => a.positions[f.key]);
    const steps = Object.fromEntries(b.steps.map((s) => [s.to, s]));
    posList.forEach((p, i) => {
        if (i) {
            const s = steps[p.key];
            chain.append(el('div', { class: 'chain-arrow' }, el('span', {}, '→'), el('small', { class: s?.negative ? 'neg' : '' }, s ? dur(s.gap) : '')));
        }
        chain.append(el('div', { class: `chain-box pos q-${p.n_events ? p.quality : 'none'}` },
            el('div', { class: 'cb-t' }, p.name),
            p.n_events ? el('div', { class: 'cb-time' }, `${hms(p.first)} – ${hms(p.last)}`) : el('div', { class: 'cb-sub' }, 'tidak ada data'),
            p.n_events ? el('div', { class: 'cb-sub' }, `di pos ${dur(p.dwell)} · ${p.cycles.length} cycle`) : null,
            p.n_events ? qChip(p.quality) : null));
    });
    body.append(el('div', { class: 'pop-sec' }, 'Alur antar pos (panah = jeda keluar pos → masuk pos berikutnya)'), chain);
    const repeatsPos = posList.reduce((s, p) => s + (p.repeats || 0), 0);
    const repeatsLog = t.codes.reduce((s, c) => s + Math.max(0, c.n - 1), 0);
    body.append(el('div', { class: 'kv', style: { marginTop: '12px' } },
        ...[['Total perpindahan antar pos', dur(b.transfer_total)], ['Total waktu di dalam pos', dur(b.dwell_total)],
            ['Total keseluruhan (masuk pertama → keluar terakhir)', dur(b.total)], ['Pengulangan cycle (antar log, per pos)', `${repeatsPos}×`],
            ['Pengulangan di log yang sama', `${repeatsLog}×`], ['NG lolos / NG diulang', `${a.overall.ng_lolos.length} / ${a.overall.ng_diulang.length}`]]
            .map(([k, v]) => el('div', {}, el('div', { class: 'k' }, k), el('div', { class: 'v' }, v)))));
    if (b.steps.length) {
        body.append(el('div', { class: 'pop-sec' }, 'Selisih antar pos'), el('div', { class: 'table-wrap' }, el('table', { class: 'tbl' },
            el('thead', {}, el('tr', {}, ...['Dari', 'Keluar', 'Ke', 'Masuk', 'Selisih'].map((h) => el('th', {}, h)))),
            el('tbody', {}, b.steps.map((s) => el('tr', {}, el('td', {}, el('b', {}, s.from_name)), el('td', { class: 'mono' }, hms(s.from_last)),
                el('td', {}, el('b', {}, s.to_name)), el('td', { class: 'mono' }, hms(s.to_first)),
                el('td', {}, s.negative ? el('span', { class: 'qchip q-yellow' }, `tumpang tindih ${dur(-s.gap)}`) : dur(s.gap)))),
                el('tr', { class: 'total' }, el('td', { colspan: 4 }, el('b', {}, 'Total perpindahan')), el('td', {}, el('b', {}, dur(b.transfer_total))))))));
    }
    append(body, [weightPanel(t, { compact: true })]);
    // ringkasan per log (dalam 1 log) & per pos (antar log)
    body.append(el('div', { class: 'pop-sec' }, 'Resume lengkap (dalam 1 log, antar log, antar pos)'),
        el('ul', { class: 'resume-list' }, a.overall.lines.map((l) => el('li', { class: /^NG LOLOS/.test(l) ? 'red' : /^NG diulang/.test(l) ? 'yellow' : /^Kesimpulan/.test(l) ? 'final' : '' }, l))));
    body.append(qLegend());
    openModal(`Selisih antar pos & resume · serial ${t.serial}`, body, { width: 1180 });
}

/* ------------------------------------------------------------------ selisih timbangan final (log 3) */
const signed = (v) => (v === null || v === undefined ? '–' : `${v > 0 ? '+' : v < 0 ? '−' : ''}${num(Math.abs(v))}`);

/**
 * Panel selisih timbangan Weight 1 log 3 (kode 13) & Weight 2 log 3 (kode 23):
 * antar cycle di 1 log (cycle n − cycle n-1) dan antar weight (W2 cycle n − W1 cycle n).
 */
export function weightPanel(t, { compact = false } = {}) {
    const w = t.analysis?.weights;
    if (!w || (!w.W1.n && !w.W2.n)) return null;
    const nMax = Math.max(w.W1.n, w.W2.n, 1);
    const cyc = [...Array(nMax).keys()];
    const valCell = (side, i) => {
        const c = side.cycles[i];
        if (!c) return el('td', { class: 'muted' }, side.n ? `tidak ada cycle ${i + 1}` : '–');
        return el('td', { class: 'wv' }, el('b', {}, num(c.value)), el('small', { class: 'mono' }, ` ${c.time}`),
            c.judgement ? el('span', { class: `qchip ${c.judgement === 'NG' ? 'q-red' : 'q-green'}` }, c.judgement) : null,
            c.abnormal ? el('span', { class: 'cb-warn' }, ' tidak wajar') : null);
    };
    const diffCell = (side) => el('td', {}, side.diffs.length
        ? side.diffs.map((d) => el('div', { class: d.abnormal ? 'w-abn' : '' }, `cycle ${d.to} − cycle ${d.from} = `, el('b', {}, signed(d.diff)), d.abnormal ? ' (nilai tidak wajar)' : ''))
        : el('span', { class: 'muted' }, side.n ? '1 cycle — tidak ada selisih' : '–'));
    const row = (side) => {
        const tr = el('tr', {}, el('th', {}, `${side.name}`, el('span', { class: 'codes' }, `kode ${side.code}`)),
            ...(side.n ? cyc.map((i) => valCell(side, i)) : [el('td', { colspan: nMax, class: 'muted wrap' }, side.note || 'tidak ada data')]),
            diffCell(side));
        tr.classList.add('clickable');
        tr.addEventListener('click', () => openCodePopup(t, side.code));
        return tr;
    };
    const crossTxt = !w.W2.n ? 'belum bisa dihitung — Weight 2 log 3 belum ada data serial (program kamera)' : !w.W1.n ? 'belum bisa dihitung — Weight 1 log 3 tidak ada data' : null;
    const cross = el('tr', { class: 'w-cross' }, el('th', {}, 'Selisih W2 − W1', el('span', { class: 'codes' }, 'kode 23 − kode 13')),
        ...(crossTxt ? [el('td', { colspan: nMax + 1, class: 'wrap' }, el('span', { class: 'qchip q-none' }, 'Bahan analisa'), ` ${crossTxt}.`)]
            : [...cyc.map((i) => {
                const x = w.cross[i];
                if (!x) return el('td', {}, '–');
                return x.state === 'ok'
                    ? el('td', {}, `${num(x.w2)} − ${num(x.w1)} = `, el('b', {}, signed(x.diff)), x.abnormal ? el('span', { class: 'cb-warn' }, ' tidak wajar') : null)
                    : el('td', {}, el('span', { class: 'qchip q-yellow' }, 'HOLD'), ' bahan analisa');
            }), el('td', { class: 'note wrap' }, w.hold ? `${w.hold} cycle di-HOLD: jumlah cycle Weight 1 & Weight 2 tidak sama.` : 'Selalu Weight 2 dikurangi Weight 1, cycle yang sama.')]));
    const tbl = el('table', { class: 'tbl wtbl' },
        el('thead', {}, el('tr', {}, el('th', {}, 'Timbangan final (log 3)'), ...cyc.map((i) => el('th', {}, `Cycle ${i + 1}`)), el('th', {}, 'Selisih antar cycle (log yang sama)'))),
        el('tbody', {}, row(w.W1), row(w.W2), cross));
    return el('div', { class: `wpanel${compact ? ' compact' : ''}` },
        el('div', { class: 'pop-sec' }, 'Selisih timbangan final — Weight 1 log 3 & Weight 2 log 3 (Proses)'),
        el('div', { class: 'table-wrap' }, tbl),
        compact ? null : el('ul', { class: 'resume-list' }, w.lines.map((l) => el('li', {}, l))));
}

/* ------------------------------------------------------------------ tabel tracking (bagian 02 & 03) */
const LOG_LABELS = ['Barcode (Log 0)', 'Request (Log 1)', 'Completed (Log 2)', 'Proses (Log 3)'];

export function buildTrackingTable(d, { positions, onSerial, startNo = 1 }) {
    const multi = d.all_dates || (d.summary?.dates ?? 1) > 1;
    const thead = el('thead', {},
        el('tr', {}, ...['#', ...(multi ? ['Tanggal QR'] : []), 'DC code', 'Serial', 'Shift', 'Masuk', 'Status', 'Log mesin'].map((h) => el('th', {}, h)),
            ...positions.map((p) => el('th', {}, p.name, el('span', { class: 'codes' }, `kode ${p.base}–${p.base + 3}`))),
            el('th', {}, 'Selisih timbangan', el('span', { class: 'codes' }, 'log 3 · W1, W2, W2 − W1'))));
    const tbody = el('tbody', {});
    d.rows.forEach((r, i) => {
        for (let n = 0; n < 4; n++) {
            const tr = el('tr', { class: n === 0 ? 'grp-start' : '' });
            if (n === 0) {
                const sc = el('td', { rowspan: 4, class: 'serial-cell', title: 'Klik untuk tracing lengkap' }, r.serial);
                sc.addEventListener('click', () => onSerial?.(r.date, r.serial));
                const st = el('td', { rowspan: 4 }, qChip(r.overall));
                if (r.verdict) tip(st, () => [el('b', {}, `Serial ${r.serial}`), el('div', { class: 'qtip-txt pre' }, r.resume || r.verdict)]);
                append(tr, [el('td', { rowspan: 4, class: 'muted' }, String(startNo + i)),
                    multi ? el('td', { rowspan: 4 }, r.date.split('-').reverse().join('-')) : null,
                    el('td', { rowspan: 4 }, r.dc_code ?? '–'), sc,
                    el('td', { rowspan: 4 }, r.shift ? `Shift ${r.shift}` : '–'), el('td', { rowspan: 4 }, r.first_at ? r.first_at.slice(11, 19) : '–'), st]);
            }
            tr.append(el('td', { class: 'logname' }, LOG_LABELS[n]));
            for (const p of positions) {
                const code = p.base + n;
                const times = r.cells[code] || [];
                const q = r.quality?.[code];
                const ms = r.miss?.[code];
                const td = el('td', { class: `tcell ${times.length ? `qc q-${q?.q || 'green'}` : `nodata k-${ms?.kind || 'tidak_lewat'}`}` });
                if (!times.length) {
                    td.textContent = '–';
                    const k = KIND[ms?.kind] || null;
                    tip(td, () => [el('b', {}, `Kode ${code} · ${p.name} · ${LOG_LABELS[n]}`),
                        el('div', { class: 'qtip-row' }, el('span', { class: `qchip k-${ms?.kind || 'tidak_lewat'}` }, k ? k.tag : 'TIDAK ADA DATA')),
                        el('div', { class: 'qtip-txt' }, ms?.reason || 'Tidak ada catatan di log ini.')]);
                } else {
                    times.forEach((t, k) => {
                        const v = q?.values?.find((x) => x.time === t.slice(0, 8));
                        td.append(el('span', { class: `time-chip ${t.endsWith('*') ? 'bad' : ''} ${v?.j === 'NG' ? 'ng' : ''}` }, t, v ? el('small', {}, ` ${num(v.value)}`) : null));
                        if (k < times.length - 1) td.append(' ');
                    });
                    if (times.length > 1) td.append(el('span', { class: 'rep-badge' }, `${times.length}×`));
                    if (q) {
                        tip(td, () => [el('b', {}, `Kode ${code} · ${p.name} · ${LOG_LABELS[n]}`),
                            el('div', { class: 'qtip-row' }, qChip(q.q), ` tanggal QR ${r.date.split('-').reverse().join('-')} · Shift ${r.shift ?? '–'} · jam ${times.join(', ')}`),
                            el('div', { class: 'qtip-txt' }, q.explain)]);
                    }
                }
                tr.append(td);
            }
            if (n === 0) tr.append(el('td', { rowspan: 4, class: 'wcell' }, r.weight ? r.weight.split('\n').map((l) => el('div', { class: /HOLD/.test(l) ? 'w-hold' : '' }, l)) : '–'));
            tbody.append(tr);
        }
    });
    if (!d.rows.length) tbody.append(el('tr', {}, el('td', { colspan: 9 + positions.length, class: 'tbl-empty' }, 'Tidak ada data untuk filter ini.')));
    return el('table', { class: 'tbl trk' }, thead, tbody);
}

export function notFoundNote(d) {
    if (!d.not_found?.length) return null;
    return el('div', { class: 'callout warn', style: { marginBottom: '8px' } }, icon('alert-triangle', 16),
        `${fmtInt(d.not_found.length)} serial tidak ditemukan${d.date ? ` di tanggal QR ${d.date.split('-').reverse().join('-')}` : ''}: ${d.not_found.join(', ')}.`
        + (d.date ? ' Coba pilih "Semua tanggal" untuk mencari di tanggal lain.' : ''));
}

export const scrollTo = (sel) => $(sel)?.scrollIntoView({ behavior: 'smooth', block: 'start' });
