/**
 * Checksheet masalah harian (format kertas Comp Assy Line 1) + resume otomatis dari data tracing.
 */
import { getJSON, postNDJSON, sendJSON } from '../lib/api.js';
import { $, append, clear, el, icon } from '../lib/dom.js';
import { fmtDT } from '../lib/format.js';
import { closeModal, confirmDialog, openModal, toast } from '../lib/ui.js';
import { downloadFile } from './download.js';
import { qChip } from './trace-view.js';

const FIELDS = ['pos_key', 'pos_text', 'part_no', 'model', 'serial', 'qty', 'masalah', 'action', 'status'];
let POS = { W1: 'Weight 1', W2: 'Weight 2', CBT: 'Camera BT', PRV: 'PRV', EW: 'Empty Weight', LAIN: 'Lainnya (di luar 5 pos)' };
let current = null; // {checksheet, items}
let dirty = false;
let onOpenSerial = null;

const today = () => new Date().toISOString().slice(0, 10);

function blankRow() {
    return { pos_key: '', pos_text: '', part_no: '', model: '', serial: '', qty: 1, masalah: '', action: '', status: '' };
}

/* ------------------------------------------------------------------ tabel input */
function rowEl(item, idx) {
    const tr = el('tr', { class: 'cs-row' });
    const inp = (name, attrs = {}) => {
        const i = el(attrs.tag || 'input', { class: `input sm cs-${name}`, 'data-f': name, ...attrs, tag: null });
        i.value = item[name] ?? '';
        i.addEventListener('input', () => { dirty = true; });
        return i;
    };
    const pos = el('select', { class: 'select sm cs-pos_key', 'data-f': 'pos_key' }, el('option', { value: '' }, 'Pilih pos…'),
        Object.entries(POS).map(([k, v]) => el('option', { value: k }, v)));
    pos.value = item.pos_key || '';
    const posText = inp('pos_text', { placeholder: 'nama pos lain (mis. Camera thrust bearing)' });
    posText.classList.toggle('hidden', pos.value !== 'LAIN');
    pos.addEventListener('change', () => {
        dirty = true;
        posText.classList.toggle('hidden', pos.value !== 'LAIN');
    });
    const del = el('button', { class: 'icon-btn', type: 'button', title: 'Hapus baris', 'aria-label': 'Hapus baris' }, icon('x', 16));
    del.addEventListener('click', () => {
        tr.remove();
        dirty = true;
        renumber();
    });
    const resume = el('td', { class: `cs-resume q-${item.resume_state || 'empty'}` });
    fillResume(resume, item);
    append(tr, [
        el('td', { class: 'cs-no muted' }, String(idx + 1)),
        el('td', {}, pos, posText),
        el('td', {}, inp('part_no', { style: { width: '80px' } })),
        el('td', {}, inp('model', { style: { width: '80px' } })),
        el('td', {}, inp('serial', { inputmode: 'numeric', placeholder: 'mis. 2174', style: { width: '90px', fontWeight: '800' } })),
        el('td', {}, inp('qty', { type: 'number', min: 0, style: { width: '58px' } })),
        el('td', {}, inp('masalah', { tag: 'textarea', rows: 2 })),
        el('td', {}, inp('action', { tag: 'textarea', rows: 2 })),
        el('td', {}, inp('status', { style: { width: '90px' } })),
        resume,
        el('td', {}, del),
    ]);
    return tr;
}

function fillResume(td, item) {
    clear(td);
    if (!item.resume_state) {
        td.append(el('span', { class: 'note' }, 'Belum diresume'));
        return;
    }
    const st = item.resume_state === 'not_found' ? el('span', { class: 'qchip q-none' }, 'Tidak ditemukan') : qChip(item.resume_state);
    const lines = (item.resume_text || '').split('\n');
    const det = el('details', { class: 'cs-det' }, el('summary', {}, st, ' ', el('span', { class: 'note' }, lines.find((l) => l.startsWith('Kesimpulan')) || lines[0] || '')),
        el('ul', { class: 'resume-list' }, lines.map((l) => el('li', { class: /^NG LOLOS/.test(l) ? 'red' : /^NG diulang|^PERHATIAN/.test(l) ? 'yellow' : /^Kesimpulan/.test(l) ? 'final' : '' }, l))));
    td.append(det);
    if (item.trace_date && item.serial && onOpenSerial) {
        td.append(el('a', { href: '#tracing', class: 'note', onclick: (e) => { e.preventDefault(); onOpenSerial(item.trace_date, item.serial); } }, 'buka tracing serial ini ›'));
    }
}

function renumber() {
    [...$('#cs-body').querySelectorAll('tr.cs-row')].forEach((tr, i) => { tr.querySelector('.cs-no').textContent = String(i + 1); });
}

function collect() {
    const items = [...$('#cs-body').querySelectorAll('tr.cs-row')].map((tr) => {
        const o = {};
        for (const f of FIELDS) {
            const n = tr.querySelector(`[data-f="${f}"]`);
            o[f] = n ? n.value.trim() : '';
        }
        o.qty = o.qty === '' ? null : Number(o.qty);
        return o;
    });
    return {
        line: $('#cs-line').value.trim() || 'COMP. ASSY LINE 1',
        sheet_date: $('#cs-date').value,
        shift: $('#cs-shift').value || null,
        title: $('#cs-title').value.trim() || null,
        items,
    };
}

function render(data) {
    current = data;
    const c = data?.checksheet;
    $('#cs-line').value = c?.line || 'COMP. ASSY LINE 1';
    $('#cs-date').value = c?.sheet_date || today();
    $('#cs-shift').value = c?.shift ? String(c.shift) : '2';
    $('#cs-title').value = c?.title || '';
    const body = clear($('#cs-body'));
    const items = data?.items?.length ? data.items : [blankRow(), blankRow(), blankRow()];
    items.forEach((it, i) => body.append(rowEl(it, i)));
    $('#cs-state').textContent = c ? `Checksheet #${c.id} · ${c.status === 'resumed' ? `diresume ${fmtDT(c.resumed_at)}` : 'draft (belum diresume)'}` : 'Checksheet baru (belum disimpan)';
    $('#cs-export').disabled = !c;
    $('#cs-delete').disabled = !c;
    dirty = false;
}

async function save({ quiet = false } = {}) {
    const payload = collect();
    if (!payload.sheet_date) throw new Error('Tanggal checksheet wajib diisi.');
    const bad = payload.items.find((i) => i.serial && !/^\d{1,6}$/.test(i.serial));
    if (bad) throw new Error(`Serial "${bad.serial}" tidak valid — hanya angka.`);
    const r = current?.checksheet
        ? await sendJSON('PUT', `/api/trace/checksheets/${current.checksheet.id}`, payload)
        : await sendJSON('POST', '/api/trace/checksheets', payload);
    render(r);
    if (!quiet) toast(`Checksheet #${r.checksheet.id} tersimpan (${r.items.length} baris).`);
    loadList();
    return r;
}

/* ------------------------------------------------------------------ resume (progres 0-100%) */
async function resume() {
    let data;
    try {
        data = await save({ quiet: true });
    } catch (e) {
        toast(e.message, 'err', 7000);
        return;
    }
    if (!data.items.length) return toast('Isi minimal 1 baris dulu.', 'warn');
    const bar = el('span');
    const pct = el('b', {}, '0%');
    const stage = el('span', {}, 'Menyiapkan…');
    const list = el('ul', { class: 'cs-progress-list' });
    const note = el('div', { class: 'del-note' });
    const closeBtn = el('button', { class: 'btn', type: 'button', hidden: true, onclick: closeModal }, 'Tutup');
    const box = openModal(`Resume checksheet #${data.checksheet.id}`, el('div', {},
        el('p', { class: 'del-sub' }, `${data.items.length} baris · sistem mencari tiap serial di data log mesin lalu menyusun kesimpulan (jalur, pengulangan, selisih waktu, nilai & batas, NG).`),
        el('div', { class: 'up-progress', style: { marginTop: '0' } }, el('div', { class: 'row' }, stage, pct), el('div', { class: 'bar' }, bar)),
        list, note, el('div', { style: { display: 'flex', justifyContent: 'flex-end', marginTop: '12px' } }, closeBtn)), { width: 640, locked: true });
    const set = (p, m) => {
        bar.style.width = `${p}%`;
        pct.textContent = `${p}%`;
        if (m) stage.textContent = m;
    };
    let result = null;
    try {
        await postNDJSON(`/api/trace/checksheets/${data.checksheet.id}/resume`, (m) => {
            if (m.type === 'progress') set(m.pct, m.msg);
            else if (m.type === 'item') {
                list.append(el('li', {}, m.state === 'not_found' ? el('span', { class: 'qchip q-none' }, 'Tidak ditemukan') : qChip(m.state), ` Baris ${m.no}: `, (m.text || '').split('\n')[0].slice(0, 110)));
                list.scrollTop = list.scrollHeight;
            } else if (m.type === 'result') result = m;
        });
        if (!result) throw new Error('Koneksi terputus sebelum resume selesai. Klik Resume lagi.');
        if (!result.ok) throw new Error(result.error || 'Resume gagal.');
        set(100, 'Selesai');
        const c = result.counts;
        note.className = 'del-note ok';
        append(note, [icon('check-circle', 16), el('span', {}, `Resume selesai: ${result.items} baris — hijau ${c.green}, kuning ${c.yellow}, merah ${c.red}, tidak ditemukan ${c.not_found}. Hasil tampil di kolom "Resume sistem" dan bisa di-download Excel.`)]);
        toast('Resume checksheet selesai.');
    } catch (e) {
        bar.style.background = '#ef4444';
        stage.textContent = 'Gagal';
        note.className = 'del-note err';
        append(note, [icon('alert-octagon', 16), el('span', {}, e.message)]);
        toast(`Resume gagal: ${e.message}`, 'err', 8000);
    }
    $('#modal-root').dataset.locked = '';
    box.querySelector('.modal-head .icon-btn')?.removeAttribute('hidden');
    closeBtn.hidden = false;
    render(await getJSON(`/api/trace/checksheets/${data.checksheet.id}`));
    loadList();
}

/* ------------------------------------------------------------------ daftar checksheet tersimpan */
async function loadList() {
    try {
        const d = await getJSON('/api/trace/checksheets');
        if (d.pos_options) POS = d.pos_options;
        const sel = clear($('#cs-list'));
        sel.append(el('option', { value: '' }, d.data.length ? `Buka checksheet tersimpan (${d.data.length})…` : 'Belum ada checksheet tersimpan'));
        d.data.forEach((c) => sel.append(el('option', { value: c.id },
            `#${c.id} · ${c.sheet_date.split('-').reverse().join('-')} · ${Number(c.shift) === 2 ? 'Malam' : Number(c.shift) === 1 ? 'Pagi' : '-'} · ${c.items} baris`
            + `${c.status === 'resumed' ? ` · merah ${c.red || 0}, kuning ${c.yellow || 0}` : ' · draft'}${c.title ? ` · ${c.title}` : ''}`)));
        if (current?.checksheet) sel.value = String(current.checksheet.id);
    } catch (e) {
        toast(`Daftar checksheet gagal dimuat: ${e.message}`, 'err');
    }
}

export function initChecksheet({ openSerial }) {
    onOpenSerial = openSerial;
    render(null);
    loadList();
    $('#cs-add').addEventListener('click', () => {
        $('#cs-body').append(rowEl(blankRow(), $('#cs-body').children.length));
        dirty = true;
    });
    $('#cs-new').addEventListener('click', async () => {
        if (dirty && !(await confirmDialog('Buat checksheet baru?', 'Perubahan yang belum disimpan akan hilang.', { okText: 'Buat baru' }))) return;
        render(null);
        $('#cs-list').value = '';
    });
    $('#cs-save').addEventListener('click', () => save().catch((e) => toast(e.message, 'err', 7000)));
    $('#cs-resume').addEventListener('click', resume);
    $('#cs-list').addEventListener('change', async (e) => {
        if (!e.target.value) return;
        if (dirty && !(await confirmDialog('Buka checksheet lain?', 'Perubahan yang belum disimpan akan hilang.', { okText: 'Buka' }))) {
            e.target.value = current?.checksheet ? String(current.checksheet.id) : '';
            return;
        }
        render(await getJSON(`/api/trace/checksheets/${e.target.value}`));
    });
    $('#cs-export').addEventListener('click', async () => {
        if (!current?.checksheet) return;
        if (dirty) {
            try {
                await save({ quiet: true });
            } catch (e) {
                return toast(e.message, 'err', 7000);
            }
        }
        if (current.checksheet.status !== 'resumed') toast('Checksheet belum diresume — kolom resume di Excel masih kosong. Klik Resume dulu.', 'warn', 7000);
        downloadFile(`/api/trace/checksheets/${current.checksheet.id}/export`, 'Menyiapkan Excel checksheet (2 sheet)…');
    });
    $('#cs-delete').addEventListener('click', async () => {
        if (!current?.checksheet) return;
        const c = current.checksheet;
        if (!(await confirmDialog('Hapus checksheet?', `Checksheet #${c.id} (${c.sheet_date.split('-').reverse().join('-')}) beserta semua baris & hasil resume akan dihapus. Tidak bisa dibatalkan.`, { okText: 'Hapus', danger: true }))) return;
        try {
            await sendJSON('DELETE', `/api/trace/checksheets/${c.id}`);
            toast(`Checksheet #${c.id} dihapus.`);
            render(null);
            loadList();
        } catch (e) {
            toast(e.message, 'err');
        }
    });
}
