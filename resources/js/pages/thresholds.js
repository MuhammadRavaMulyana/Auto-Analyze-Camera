import { getJSON, sendJSON } from '../lib/api.js';
import { $, clear, el, icon, setBusy } from '../lib/dom.js';
import { fmtDT } from '../lib/format.js';
import { closeModal, openModal, toast } from '../lib/ui.js';

let data = null;

function numInput(value, label) {
    return el('input', { class: 'input sm', type: 'number', step: 'any', value: value ?? '', 'aria-label': label, style: { width: '110px', textAlign: 'right' } });
}

function render() {
    const tbl = clear($('#thr-table'));
    const rows = [];
    let group = null;
    for (const it of data.items) {
        if (it.group !== group) {
            group = it.group;
            rows.push(el('tr', {}, el('td', { colspan: 9, style: { background: 'var(--panel-2)', color: 'var(--muted)', fontWeight: '800', fontSize: '11px', letterSpacing: '.08em', textTransform: 'uppercase' } }, group)));
        }
        const lo = numInput(it.lower, `Batas bawah ${it.tool}`);
        const hi = numInput(it.upper, `Batas atas ${it.tool}`);
        const unit = el('input', { class: 'input sm', value: it.unit || '', style: { width: '70px' }, 'aria-label': 'Satuan' });
        const note = el('input', { class: 'input sm', value: it.note || '', style: { width: '260px' }, 'aria-label': 'Catatan' });
        it._inputs = { lo, hi, unit, note };
        rows.push(el('tr', {},
            el('td', {}, el('b', {}, it.tool)),
            el('td', { class: 'muted' }, it.type),
            el('td', {}, it.metric_label),
            el('td', {}, lo), el('td', {}, hi), el('td', {}, unit), el('td', {}, note),
            el('td', { class: 'muted', style: { whiteSpace: 'normal', minWidth: '150px' } }, it.runs_when),
            el('td', { class: 'muted', style: { whiteSpace: 'normal', minWidth: '200px' } }, it.purpose, it.updated_at ? el('div', { style: { fontSize: '11px' } }, `diubah ${fmtDT(it.updated_at)}`) : null),
        ));
    }
    tbl.append(el('table', { class: 'tbl' },
        el('thead', {}, el('tr', {}, ...['Tool', 'Jenis', 'Metrik', 'Batas bawah', 'Batas atas', 'Satuan', 'Catatan', 'Jalan saat', 'Dipakai untuk'].map((h) => el('th', {}, h)))),
        el('tbody', {}, rows)));
}

async function load(rev) {
    data = await getJSON('/api/thresholds', { rev });
    const sel = $('#f-rev');
    clear(sel).append(...data.revisions.map((r) => el('option', { value: r, selected: r === data.rev }, r + (r === data.default_rev ? ' (default)' : ''))));
    render();
}

function collect() {
    return data.items.map((it) => {
        const v = (x) => (x.value.trim() === '' ? null : Number(x.value));
        return { tool_code: it.tool_code, metric: it.metric, lower: v(it._inputs.lo), upper: v(it._inputs.hi), unit: it._inputs.unit.value.trim() || null, note: it._inputs.note.value.trim() || null };
    });
}

export default async function init() {
    await load();
    $('#f-rev').addEventListener('change', (e) => load(e.target.value));
    $('#default-btn').addEventListener('click', () => {
        for (const it of data.items) {
            it._inputs.lo.value = it.default?.lower ?? '';
            it._inputs.hi.value = it.default?.upper ?? '';
        }
        toast('Nilai default registry diisi — klik Simpan untuk menyimpan.', 'warn');
    });
    $('#save-btn').addEventListener('click', async (e) => {
        const btn = e.currentTarget;
        setBusy(btn, true, 'Menyimpan…');
        try {
            const r = await sendJSON('POST', '/api/thresholds', { rev: data.rev, items: collect(), reanalyze: $('#reanalyze').checked });
            toast(`${r.saved} threshold disimpan${r.reanalyzed?.length ? ` · analisa ulang ${r.reanalyzed.length} hari` : ''}.`);
            await load(data.rev);
        } catch (err) {
            toast(`Gagal menyimpan: ${err.message}`, 'err', 7000);
        } finally {
            setBusy(btn, false);
        }
    });
    $('#copy-btn').addEventListener('click', () => {
        const input = el('input', { class: 'input', placeholder: 'mis. SA Rev 03', style: { width: '100%' } });
        const ok = el('button', { class: 'btn btn-primary', type: 'button' }, icon('copy', 14), 'Salin');
        ok.addEventListener('click', async () => {
            const to = input.value.trim();
            if (!to) return;
            try {
                const r = await sendJSON('POST', '/api/thresholds/copy', { from: data.rev, to });
                closeModal();
                toast(`${r.copied} threshold disalin ke ${to}.`);
                await load(to);
            } catch (err) {
                toast(err.message, 'err');
            }
        });
        openModal(`Salin threshold ${data.rev} ke revisi baru`, el('div', { style: { display: 'flex', flexDirection: 'column', gap: '12px' } },
            el('div', { class: 'note' }, 'Nama revisi harus sama dengan kolom Program/Revisi di file kamera agar threshold dipakai otomatis.'), input,
            el('div', { style: { display: 'flex', justifyContent: 'flex-end' } }, ok)), { width: 520 });
        input.focus();
    });
}
