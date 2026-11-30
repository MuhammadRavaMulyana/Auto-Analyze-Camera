import { el, icon, clear, $ } from './dom.js';

/* ------------------------------------------------------------------ toast */
export function toast(message, kind = 'ok', ms = 4200) {
    const root = $('#toasts');
    if (!root) return;
    const ic = kind === 'err' ? 'alert-octagon' : kind === 'warn' ? 'alert-triangle' : 'check-circle';
    const node = el('div', { class: `toast ${kind}` }, icon(ic, 18), el('div', { style: { flex: '1' } }, message));
    root.append(node);
    setTimeout(() => node.remove(), ms);
}

/* ------------------------------------------------------------------ modal */
let onCloseCb = null;

/** locked: modal tidak bisa ditutup (Esc / klik luar / tombol X) sampai closeModal() dipanggil kode — dipakai saat proses berjalan. */
export function openModal(title, body, { width, locked = false } = {}) {
    const root = $('#modal-root');
    clear(root);
    root.dataset.locked = locked ? '1' : '';
    const closeBtn = el('button', { class: 'icon-btn', type: 'button', 'aria-label': 'Tutup', onclick: closeModal, hidden: locked }, icon('x', 20));
    const box = el('div', { class: 'modal', role: 'dialog', 'aria-modal': 'true', style: width ? { width: `min(${width}px, 100%)` } : null },
        el('div', { class: 'modal-head' }, el('h3', { text: title }), closeBtn),
        el('div', { class: 'modal-body' }, body),
    );
    root.append(box);
    root.classList.add('open');
    root.setAttribute('aria-hidden', 'false');
    closeBtn.focus();
    return box;
}

export function closeModal() {
    const root = $('#modal-root');
    root.classList.remove('open');
    root.setAttribute('aria-hidden', 'true');
    root.dataset.locked = '';
    clear(root);
    if (onCloseCb) {
        const cb = onCloseCb;
        onCloseCb = null;
        cb();
    }
}

export function onModalClose(cb) {
    onCloseCb = cb;
}

export function confirmDialog(title, message, { okText = 'Ya, lanjutkan', danger = false } = {}) {
    return new Promise((resolve) => {
        let done = false;
        const finish = (v) => {
            if (done) return;
            done = true;
            closeModal();
            resolve(v);
        };
        const body = el('div', {},
            el('p', { style: { margin: '0 0 18px', color: 'var(--ink-2)', lineHeight: '1.6' } }, message),
            el('div', { style: { display: 'flex', gap: '8px', justifyContent: 'flex-end' } },
                el('button', { class: 'btn', type: 'button', onclick: () => finish(false) }, 'Batal'),
                el('button', { class: `btn ${danger ? 'btn-danger' : 'btn-primary'}`, type: 'button', onclick: () => finish(true) }, okText),
            ),
        );
        openModal(title, body, { width: 480 });
        onModalClose(() => {
            if (!done) {
                done = true;
                resolve(false);
            }
        });
    });
}

export function initModalRoot() {
    const root = $('#modal-root');
    root?.addEventListener('mousedown', (e) => {
        if (e.target === root && !root.dataset.locked) closeModal();
    });
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape' && root?.classList.contains('open') && !root.dataset.locked) closeModal();
    });
}

/* ------------------------------------------------------------------ chips */
export function resultChip(total, front, rear) {
    if (total === 'NG') return el('span', { class: 'chip chip-ng' }, icon('alert-octagon', 12), 'NG');
    if (total === 'OK' && (front === 'OK*' || rear === 'OK*')) return el('span', { class: 'chip chip-okstar' }, icon('alert-triangle', 12), 'OK*');
    if (total === 'OK') return el('span', { class: 'chip chip-ok' }, icon('check-circle', 12), 'OK');
    return el('span', { class: 'chip chip-muted' }, '–');
}

export function sideChip(v) {
    if (v === 'NG') return el('span', { class: 'chip chip-ng' }, 'NG');
    if (v === 'OK*') return el('span', { class: 'chip chip-okstar' }, 'OK*');
    if (v === 'OK') return el('span', { class: 'chip chip-ok' }, 'OK');
    return el('span', { class: 'chip chip-muted' }, '–');
}

export function statusChip(status) {
    const map = {
        normal: ['chip-ok', 'check-circle', 'Normal'],
        perhatian: ['chip-okstar', 'alert-triangle', 'Perhatian'],
        kritis: ['chip-ng', 'alert-octagon', 'Kritis'],
        kosong: ['chip-muted', 'info', 'Belum ada data'],
    };
    const [cls, ic, label] = map[status] || map.kosong;
    return el('span', { class: `chip ${cls}` }, icon(ic, 12), label);
}

export function sevChip(sev) {
    const map = { critical: ['chip-ng', 'alert-octagon', 'Kritis'], warning: ['chip-okstar', 'alert-triangle', 'Perlu dicek'], info: ['chip-info', 'info', 'Info'] };
    const [cls, ic, label] = map[sev] || map.info;
    return el('span', { class: `chip ${cls}` }, icon(ic, 12), label);
}
