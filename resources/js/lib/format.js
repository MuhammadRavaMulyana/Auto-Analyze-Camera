const cache = new Map();
function nf(min, max) {
    const key = `${min}:${max}`;
    if (!cache.has(key)) cache.set(key, new Intl.NumberFormat('id-ID', { minimumFractionDigits: min, maximumFractionDigits: max }));
    return cache.get(key);
}

export const isNum = (v) => v !== null && v !== undefined && v !== '' && !Number.isNaN(Number(v));

export function fmtInt(v) {
    return isNum(v) ? nf(0, 0).format(Math.round(Number(v))) : '–';
}

export function fmtNum(v, digits = 3) {
    return isNum(v) ? nf(0, digits).format(Number(v)) : '–';
}

export function fmtFixed(v, digits = 2) {
    return isNum(v) ? nf(digits, digits).format(Number(v)) : '–';
}

export function fmtPct(v, digits = 1) {
    return isNum(v) ? `${nf(0, digits).format(Number(v))}%` : '–';
}

export function fmtSigned(v, digits = 2) {
    if (!isNum(v)) return '–';
    const n = Number(v);
    return (n > 0 ? '+' : '') + nf(digits, digits).format(n);
}

export function fmtBytes(b) {
    if (!isNum(b)) return '–';
    const n = Number(b);
    if (n < 1024) return `${n} B`;
    if (n < 1024 * 1024) return `${nf(0, 1).format(n / 1024)} KB`;
    return `${nf(0, 1).format(n / 1024 / 1024)} MB`;
}

const pad = (n) => String(n).padStart(2, '0');

/* Waktu grafik = "ms lokal" (jam dinding pabrik diperlakukan sebagai UTC) -> format pakai getUTC*. */
export function hhmm(ms) {
    const d = new Date(ms);
    return `${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}`;
}

export function hhmmss(ms) {
    const d = new Date(ms);
    return `${pad(d.getUTCHours())}:${pad(d.getUTCMinutes())}:${pad(d.getUTCSeconds())}`;
}

export function dmyFromMs(ms) {
    const d = new Date(ms);
    return `${pad(d.getUTCDate())}-${pad(d.getUTCMonth() + 1)}-${d.getUTCFullYear()}`;
}

/** "2026-11-25 09:15:22" -> "25-11-2026 09:15:22" */
export function fmtDT(s) {
    if (!s) return '–';
    const m = String(s).match(/^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::(\d{2}))?)?/);
    if (!m) return String(s);
    const date = `${m[3]}-${m[2]}-${m[1]}`;
    return m[4] ? `${date} ${m[4]}:${m[5]}${m[6] ? ':' + m[6] : ''}` : date;
}

export function fmtTime(s) {
    if (!s) return '–';
    const m = String(s).match(/(\d{2}):(\d{2})(?::(\d{2}))?/);
    return m ? `${m[1]}:${m[2]}${m[3] ? ':' + m[3] : ''}` : String(s);
}

const DAYS = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
const MONTHS = ['Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

/** "2026-11-25" -> "Rabu, 25 Nov 2026" */
export function fmtDateLong(s) {
    const m = String(s || '').match(/^(\d{4})-(\d{2})-(\d{2})/);
    if (!m) return s || '–';
    const d = new Date(Date.UTC(+m[1], +m[2] - 1, +m[3]));
    return `${DAYS[d.getUTCDay()]}, ${m[3]} ${MONTHS[+m[2] - 1]} ${m[1]}`;
}

export function todayISO() {
    const d = new Date();
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
}

export function addDays(iso, n) {
    const [y, m, d] = iso.split('-').map(Number);
    const dt = new Date(Date.UTC(y, m - 1, d + n));
    return `${dt.getUTCFullYear()}-${pad(dt.getUTCMonth() + 1)}-${pad(dt.getUTCDate())}`;
}

export const SCOPE_LABEL = { shift1: 'Shift 1', shift2: 'Shift 2', day: 'Harian (2 Shift)' };
export const STATUS_LABEL = { normal: 'Normal', perhatian: 'Perhatian', kritis: 'Kritis', kosong: 'Belum ada data' };
export const SEV_LABEL = { critical: 'Kritis', warning: 'Perlu dicek', info: 'Info' };
