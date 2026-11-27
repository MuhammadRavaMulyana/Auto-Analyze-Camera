import icons from '../../icons.json';

/** Buat elemen. Teks selalu lewat textContent (data dari file/CSV tidak pernah jadi HTML). */
export function el(tag, attrs = {}, ...children) {
    const node = document.createElement(tag);
    for (const [k, v] of Object.entries(attrs || {})) {
        if (v === null || v === undefined || v === false) continue;
        if (k === 'class') node.className = v;
        else if (k === 'text') node.textContent = v;
        else if (k === 'style' && typeof v === 'object') Object.assign(node.style, v);
        else if (k === 'dataset') Object.assign(node.dataset, v);
        else if (k.startsWith('on') && typeof v === 'function') node.addEventListener(k.slice(2), v);
        else node.setAttribute(k, v === true ? '' : String(v));
    }
    append(node, children);
    return node;
}

export function append(node, children) {
    for (const c of [children].flat(Infinity)) {
        if (c === null || c === undefined || c === false) continue;
        node.append(c instanceof Node ? c : document.createTextNode(String(c)));
    }
    return node;
}

/** Ikon SVG dari resources/icons.json (markup statis tepercaya). */
export function icon(name, size = 16, cls = '') {
    const ns = 'http://www.w3.org/2000/svg';
    const svg = document.createElementNS(ns, 'svg');
    svg.setAttribute('viewBox', '0 0 24 24');
    svg.setAttribute('width', size);
    svg.setAttribute('height', size);
    svg.setAttribute('fill', 'none');
    svg.setAttribute('stroke', 'currentColor');
    svg.setAttribute('stroke-width', '2');
    svg.setAttribute('stroke-linecap', 'round');
    svg.setAttribute('stroke-linejoin', 'round');
    svg.setAttribute('aria-hidden', 'true');
    svg.setAttribute('class', `ic ${cls}`.trim());
    svg.innerHTML = icons[name] || '';
    return svg;
}

export const $ = (sel, root = document) => root.querySelector(sel);
export const $$ = (sel, root = document) => [...root.querySelectorAll(sel)];

export function clear(node) {
    while (node.firstChild) node.removeChild(node.firstChild);
    return node;
}

export function setBusy(btn, busy, labelBusy) {
    if (!btn) return;
    if (busy) {
        btn.dataset.label = btn.dataset.label || btn.innerHTML;
        btn.disabled = true;
        btn.replaceChildren(el('span', { class: 'spinner' }), document.createTextNode(' ' + (labelBusy || 'Memproses…')));
    } else {
        btn.disabled = false;
        if (btn.dataset.label) btn.innerHTML = btn.dataset.label;
    }
}

/** Baca JSON yang disisipkan server di <script type="application/json" id="...">. */
export function pageData(id) {
    const node = document.getElementById(id);
    if (!node) return null;
    try {
        return JSON.parse(node.textContent);
    } catch {
        return null;
    }
}
