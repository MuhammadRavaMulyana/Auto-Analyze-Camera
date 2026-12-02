/** Download file dari server dengan indikator proses & pesan error yang jelas (bukan halaman error). */
import { el } from '../lib/dom.js';
import { toast } from '../lib/ui.js';

export async function downloadFile(url, label = 'Menyiapkan file…') {
    const t = el('div', { class: 'dl-busy' }, el('span', { class: 'spinner' }), ` ${label}`);
    document.body.append(t);
    const t0 = Date.now();
    const timer = setInterval(() => { t.lastChild.textContent = ` ${label} (${Math.round((Date.now() - t0) / 1000)} dtk)`; }, 1000);
    try {
        const res = await fetch(url, { headers: { Accept: 'application/json, application/octet-stream' } });
        if (!res.ok) {
            let msg = `Server error (HTTP ${res.status})`;
            try {
                const j = await res.json();
                msg = j.message || msg;
            } catch {
                /* bukan JSON */
            }
            throw new Error(msg);
        }
        const blob = await res.blob();
        const cd = res.headers.get('Content-Disposition') || '';
        const m = /filename\*?=(?:UTF-8'')?"?([^";]+)"?/i.exec(cd);
        const name = m ? decodeURIComponent(m[1]) : 'download.xlsx';
        const a = el('a', { href: URL.createObjectURL(blob), download: name });
        document.body.append(a);
        a.click();
        setTimeout(() => {
            URL.revokeObjectURL(a.href);
            a.remove();
        }, 2000);
        toast(`${name} berhasil di-download.`);
    } catch (e) {
        toast(`Download gagal: ${e.message}`, 'err', 8000);
    } finally {
        clearInterval(timer);
        t.remove();
    }
}
