import '@fontsource/nunito/400.css';
import '@fontsource/nunito/600.css';
import '@fontsource/nunito/700.css';
import '@fontsource/nunito/800.css';
import '@fontsource/nunito/900.css';

import { getJSON } from './lib/api.js';
import { $, clear, el, icon } from './lib/dom.js';
import { initModalRoot } from './lib/ui.js';

/* ------------------------------------------------------------------ sidebar drawer */
function initSidebar() {
    const open = () => document.body.classList.add('sidebar-open');
    const close = () => document.body.classList.remove('sidebar-open');
    document.querySelectorAll('[data-sidebar-open]').forEach((b) => b.addEventListener('click', open));
    document.querySelectorAll('[data-sidebar-close]').forEach((b) => b.addEventListener('click', close));
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') close();
    });
    document.querySelectorAll('.sidebar a').forEach((a) => a.addEventListener('click', close));
}

/* ------------------------------------------------------------------ jam & shift berjalan */
function initClock() {
    const dateEl = $('#clock .clock-date');
    const timeEl = $('#clock .clock-time');
    const pill = $('#shift-pill span');
    const [h1, m1] = (document.body.dataset.shift1 || '07:30').split(':').map(Number);
    const [h2, m2] = (document.body.dataset.shift2 || '20:00').split(':').map(Number);
    const fmtDate = new Intl.DateTimeFormat('en-GB', { weekday: 'long', day: '2-digit', month: 'short', year: 'numeric' });
    const tick = () => {
        const now = new Date();
        const p = (n) => String(n).padStart(2, '0');
        if (dateEl) dateEl.textContent = `${fmtDate.format(now).replace(/,/g, '')}, `;
        if (timeEl) timeEl.textContent = `${p(now.getHours())}:${p(now.getMinutes())}:${p(now.getSeconds())}`;
        const tod = now.getHours() * 60 + now.getMinutes();
        const shift = tod >= h1 * 60 + m1 && tod < h2 * 60 + m2 ? 1 : 2;
        if (pill) pill.textContent = `Shift ${shift}`;
    };
    tick();
    setInterval(tick, 1000);
}

/* ------------------------------------------------------------------ lonceng temuan */
function initBell() {
    const btn = $('#bell-btn');
    const menu = $('#bell-menu');
    const badge = $('#bell-badge');
    const list = $('#bell-list');
    if (!btn) return;
    btn.addEventListener('click', (e) => {
        e.stopPropagation();
        menu.classList.toggle('hidden');
        btn.setAttribute('aria-expanded', String(!menu.classList.contains('hidden')));
    });
    document.addEventListener('click', (e) => {
        if (!menu.contains(e.target)) menu.classList.add('hidden');
    });
    const load = async () => {
        try {
            const s = await getJSON(document.body.dataset.statusUrl);
            const n = s.alerts?.count || 0;
            badge.textContent = n > 99 ? '99+' : String(n);
            badge.classList.toggle('hidden', n === 0);
            clear(list);
            if (!s.alerts?.items?.length) {
                list.append(el('div', { class: 'dropdown-empty' }, 'Tidak ada temuan kritis / perlu dicek.'));
                return;
            }
            for (const it of s.alerts.items) {
                list.append(el('a', { class: 'dropdown-item', href: `/analysis?date=${encodeURIComponent(s.latest_date)}` },
                    el('span', { class: `chip ${it.severity === 'critical' ? 'chip-ng' : 'chip-okstar'}` }, it.rule_code),
                    el('span', {}, it.title)));
            }
            list.append(el('a', { class: 'dropdown-item', href: `/analysis?date=${encodeURIComponent(s.latest_date)}`, style: { justifyContent: 'center', fontWeight: '800' } }, 'Lihat semua di Analisa →'));
        } catch {
            badge.classList.add('hidden');
        }
    };
    load();
    setInterval(load, 60000);
}

/* ------------------------------------------------------------------ page modules */
const pages = import.meta.glob('./pages/*.js');

function initTheme() {
    const select = $('#theme-select');
    const root = document.documentElement;
    select.value = root.dataset.theme || 'dark';
    select.addEventListener('change', () => {
        root.dataset.theme = select.value;
        try {
            localStorage.setItem('camera-theme', select.value);
        } catch {}
        document.dispatchEvent(new Event('camera-theme-change'));
    });
}

document.addEventListener('DOMContentLoaded', async () => {
    initTheme();
    initSidebar();
    initClock();
    initBell();
    initModalRoot();
    const page = document.body.dataset.page;
    const loader = pages[`./pages/${page}.js`];
    if (loader) {
        try {
            const mod = await loader();
            await mod.default?.();
        } catch (e) {
            console.error(e);
            const main = document.querySelector('main');
            main?.prepend(el('div', { class: 'callout', style: { marginBottom: '14px' } }, icon('alert-octagon', 16), `Gagal memuat halaman: ${e.message}`));
        }
    }
});
