import { Chart, registerables } from 'chart.js';
import { el } from './dom.js';
import { fmtInt, fmtNum, hhmm, hhmmss } from './format.js';

Chart.register(...registerables);

/* Warna: chrome & teks (token), seri kategorikal (urutan tetap), status (OK / OK* / NG / batas). */
export const C = {
    s1: '#3987e5',
    s2: '#d95926',
    s3: '#199e70',
    s4: '#c98500',
    good: '#0ca30c',
    warning: '#fab219',
    serious: '#ec835a',
    critical: '#d03b3b',
};
function readThemeColors() {
    const styles = getComputedStyle(document.documentElement);
    const color = (name) => styles.getPropertyValue(name).trim();
    Object.assign(C, {
        surface: color('--card'),
        grid: color('--chart-grid'),
        axis: color('--chart-axis'),
        ink: color('--ink'),
        text: color('--ink-2'),
        muted: color('--muted'),
        ma: color('--ink'),
        tooltip: color('--input'),
    });
}

readThemeColors();
document.addEventListener('camera-theme-change', () => {
    readThemeColors();
    for (const chart of Object.values(Chart.instances)) chart.update('none');
});

export const SET_COLORS = [C.s1, C.s2, C.s3, C.s4];
export const SHIFT_COLORS = { 1: C.s1, 2: C.s2 };
export const RESULT_COLORS = { OK: C.good, 'OK*': C.warning, NG: C.critical };

Chart.defaults.scale.ticks.color = () => C.muted;
Chart.defaults.font.family = '"Nunito", system-ui, "Segoe UI", sans-serif';
Chart.defaults.font.size = 11.5;
Chart.defaults.maintainAspectRatio = false;
Chart.defaults.animation = false;
Chart.defaults.plugins.legend.display = false;
Object.assign(Chart.defaults.plugins.tooltip, {
    backgroundColor: () => C.tooltip,
    borderColor: () => C.axis,
    borderWidth: 1,
    titleColor: () => C.ink,
    bodyColor: () => C.text,
    titleFont: { weight: '800', size: 12 },
    bodyFont: { size: 12 },
    padding: 10,
    cornerRadius: 8,
    boxWidth: 10,
    boxHeight: 2,
    boxPadding: 4,
    usePointStyle: false,
});

const alpha = (hex, a) => {
    const n = parseInt(hex.slice(1), 16);
    return `rgba(${(n >> 16) & 255}, ${(n >> 8) & 255}, ${n & 255}, ${a})`;
};

/* ------------------------------------------------------------------ plugins */

/** Arsir area Shift 2 + garis batas shift + penanda revisi program (dipasang per chart). */
const shiftBands = {
    id: 'shiftBands',
    beforeDatasetsDraw(chart, _args, opts) {
        const { ctx, chartArea: a, scales } = chart;
        const x = scales.x;
        if (!opts || !x || !a) return;
        ctx.save();
        if (opts.shift2 != null && opts.end != null && opts.show) {
            const x0 = Math.max(a.left, x.getPixelForValue(opts.shift2));
            const x1 = Math.min(a.right, x.getPixelForValue(opts.end));
            if (x1 > x0) {
                ctx.fillStyle = 'rgba(148, 163, 184, 0.05)';
                ctx.fillRect(x0, a.top, x1 - x0, a.bottom - a.top);
                ctx.strokeStyle = '#3a4a64';
                ctx.lineWidth = 1;
                ctx.beginPath();
                ctx.moveTo(x0 + 0.5, a.top);
                ctx.lineTo(x0 + 0.5, a.bottom);
                ctx.stroke();
                ctx.fillStyle = C.muted;
                ctx.font = '700 10.5px Nunito, system-ui, sans-serif';
                ctx.textBaseline = 'top';
                ctx.fillText('Shift 2 →', x0 + 6, a.top + 4);
                ctx.textAlign = 'right';
                ctx.fillText('← Shift 1', x0 - 6, a.top + 4);
            }
        }
        for (const m of opts.markers || []) {
            const px = x.getPixelForValue(m.t);
            if (px < a.left || px > a.right) continue;
            ctx.strokeStyle = '#7c8aa3';
            ctx.setLineDash([3, 3]);
            ctx.beginPath();
            ctx.moveTo(px + 0.5, a.top);
            ctx.lineTo(px + 0.5, a.bottom);
            ctx.stroke();
            ctx.setLineDash([]);
            ctx.fillStyle = C.text;
            ctx.font = '700 10.5px Nunito, system-ui, sans-serif';
            ctx.textAlign = 'left';
            ctx.textBaseline = 'bottom';
            ctx.fillText(`Rev: ${m.rev}`, px + 4, a.bottom - 4);
        }
        ctx.restore();
    },
};

/** Garis referensi horizontal (threshold, batas kendali, rata-rata) + label di tepi kanan. */
const refLines = {
    id: 'refLines',
    afterDatasetsDraw(chart, _args, opts) {
        const lines = opts?.lines || [];
        const { ctx, chartArea: a, scales } = chart;
        const axis = opts.axis === 'x' ? scales.x : scales.y;
        if (!axis || !a) return;
        ctx.save();
        ctx.font = '700 10.5px Nunito, system-ui, sans-serif';
        const taken = [];
        for (const ln of lines) {
            if (ln.value === null || ln.value === undefined || Number.isNaN(ln.value)) continue;
            const p = axis.getPixelForValue(ln.value);
            ctx.strokeStyle = ln.color;
            ctx.lineWidth = ln.width || 1.5;
            ctx.setLineDash(ln.dash || []);
            ctx.beginPath();
            if (opts.axis === 'x') {
                if (p < a.left || p > a.right) continue;
                ctx.moveTo(p + 0.5, a.top);
                ctx.lineTo(p + 0.5, a.bottom);
            } else {
                if (p < a.top || p > a.bottom) continue;
                ctx.moveTo(a.left, p + 0.5);
                ctx.lineTo(a.right, p + 0.5);
            }
            ctx.stroke();
            ctx.setLineDash([]);
            if (!ln.label || opts.axis === 'x') continue;
            // label: teks netral di atas pill gelap; warna hanya pada garis
            let y = p - 9;
            while (taken.some((t) => Math.abs(t - y) < 13)) y -= 13;
            taken.push(y);
            const txt = ln.label;
            const w = ctx.measureText(txt).width + 12;
            const xr = a.right - 4;
            ctx.fillStyle = 'rgba(10, 18, 32, 0.85)';
            ctx.fillRect(xr - w, y - 7, w, 14);
            ctx.fillStyle = C.text;
            ctx.textAlign = 'right';
            ctx.textBaseline = 'middle';
            ctx.fillText(txt, xr - 6, y);
        }
        ctx.restore();
    },
};

/** Garis rata-rata bergerak — digambar sebagai plugin supaya tidak ikut tooltip/klik. */
const maLine = {
    id: 'maLine',
    beforeDatasetsDraw(chart, _args, opts) {
        const pts = opts?.points;
        if (!pts?.length) return;
        const { ctx, chartArea: a, scales } = chart;
        ctx.save();
        ctx.beginPath();
        ctx.rect(a.left, a.top, a.right - a.left, a.bottom - a.top);
        ctx.clip();
        ctx.strokeStyle = alpha(C.ma, 0.9);
        ctx.lineWidth = 2;
        ctx.lineJoin = 'round';
        ctx.lineCap = 'round';
        ctx.beginPath();
        let pen = false;
        for (const p of pts) {
            if (p.y === null) {
                pen = false;
                continue;
            }
            const px = scales.x.getPixelForValue(p.x);
            const py = scales.y.getPixelForValue(p.y);
            if (pen) ctx.lineTo(px, py);
            else ctx.moveTo(px, py);
            pen = true;
        }
        ctx.stroke();
        ctx.restore();
    },
};

/** Garis vertikal tipis mengikuti titik yang di-hover. */
const crosshair = {
    id: 'crosshair',
    afterDatasetsDraw(chart, _args, opts) {
        if (!opts?.enabled) return;
        const act = chart.tooltip?.getActiveElements?.() || [];
        if (!act.length) return;
        const { ctx, chartArea: a } = chart;
        const x = act[0].element.x;
        ctx.save();
        ctx.strokeStyle = 'rgba(203, 213, 225, 0.35)';
        ctx.lineWidth = 1;
        ctx.beginPath();
        ctx.moveTo(x + 0.5, a.top);
        ctx.lineTo(x + 0.5, a.bottom);
        ctx.stroke();
        ctx.restore();
    },
};

/** Kotak batas threshold di scatter X–Y. */
const boxLimits = {
    id: 'boxLimits',
    beforeDatasetsDraw(chart, _args, opts) {
        const b = opts?.box;
        if (!b || [b.x0, b.x1, b.y0, b.y1].some((v) => v === null || v === undefined)) return;
        const { ctx, scales } = chart;
        const x0 = scales.x.getPixelForValue(b.x0);
        const x1 = scales.x.getPixelForValue(b.x1);
        const y0 = scales.y.getPixelForValue(b.y0);
        const y1 = scales.y.getPixelForValue(b.y1);
        ctx.save();
        ctx.strokeStyle = C.critical;
        ctx.lineWidth = 1.5;
        ctx.strokeRect(Math.min(x0, x1), Math.min(y0, y1), Math.abs(x1 - x0), Math.abs(y1 - y0));
        ctx.restore();
    },
};

/** Arsir kategori mulai indeks tertentu (mis. jam-jam Shift 2 pada grafik per jam). */
const catBand = {
    id: 'catBand',
    beforeDatasetsDraw(chart, _args, opts) {
        if (opts?.from === null || opts?.from === undefined) return;
        const { ctx, chartArea: a, scales } = chart;
        const x = scales.x;
        if (!x || x.type !== 'category') return;
        const n = chart.data.labels?.length || 0;
        if (opts.from >= n) return;
        const half = n > 1 ? (x.getPixelForValue(1) - x.getPixelForValue(0)) / 2 : 0;
        const x0 = Math.max(a.left, x.getPixelForValue(opts.from) - half);
        ctx.save();
        ctx.fillStyle = 'rgba(148, 163, 184, 0.05)';
        ctx.fillRect(x0, a.top, a.right - x0, a.bottom - a.top);
        ctx.strokeStyle = '#3a4a64';
        ctx.beginPath();
        ctx.moveTo(x0 + 0.5, a.top);
        ctx.lineTo(x0 + 0.5, a.bottom);
        ctx.stroke();
        ctx.fillStyle = C.muted;
        ctx.font = '700 10.5px Nunito, system-ui, sans-serif';
        ctx.textBaseline = 'top';
        ctx.fillText(opts.label || 'Shift 2 →', x0 + 6, a.top + 4);
        ctx.restore();
    },
};

/** Latar solid saat export PNG. */
const exportBg = {
    id: 'exportBg',
    beforeDraw(chart) {
        if (!chart.$exporting) return;
        const { ctx, width, height } = chart;
        ctx.save();
        ctx.fillStyle = C.surface;
        ctx.fillRect(0, 0, width, height);
        ctx.restore();
    },
};

Chart.register(shiftBands, refLines, maLine, crosshair, boxLimits, catBand, exportBg);

/* ------------------------------------------------------------------ util */

const gridOpts = { color: () => C.grid, lineWidth: 1, drawTicks: false };
const borderOpts = { color: () => C.axis };

function niceRange(values, pad = 0.06) {
    const v = values.filter((x) => x !== null && x !== undefined && Number.isFinite(x));
    if (!v.length) return {};
    let lo = Math.min(...v);
    let hi = Math.max(...v);
    if (lo === hi) {
        const d = Math.abs(lo) * 0.05 || 1;
        lo -= d;
        hi += d;
    }
    const span = hi - lo;
    return { min: lo - span * pad, max: hi + span * pad };
}

function minMax(arr) {
    let lo = Infinity;
    let hi = -Infinity;
    for (const v of arr) {
        if (v === null || v === undefined || !Number.isFinite(v)) continue;
        if (v < lo) lo = v;
        if (v > hi) hi = v;
    }
    return lo === Infinity ? [] : [lo, hi];
}

export function movingAverage(points, n = 25, gapMs = 10 * 60 * 1000) {
    const out = [];
    const win = [];
    let sum = 0;
    let prevX = null;
    for (const p of points) {
        if (prevX !== null && p.x - prevX > gapMs) {
            out.push({ x: p.x, y: null });
            win.length = 0;
            sum = 0;
        }
        prevX = p.x;
        win.push(p.y);
        sum += p.y;
        if (win.length > n) sum -= win.shift();
        if (win.length >= Math.min(n, 5)) out.push({ x: p.x, y: sum / win.length });
    }
    return out;
}

export function refLineSet(stats, threshold, { mean = true, control = true } = {}) {
    const lines = [];
    if (threshold?.lower !== null && threshold?.lower !== undefined) lines.push({ value: Number(threshold.lower), color: C.critical, width: 1.6, label: `Batas bawah ${fmtNum(threshold.lower)}` });
    if (threshold?.upper !== null && threshold?.upper !== undefined) lines.push({ value: Number(threshold.upper), color: C.critical, width: 1.6, label: `Batas atas ${fmtNum(threshold.upper)}` });
    if (control && stats?.ucl !== null && stats?.ucl !== undefined) lines.push({ value: Number(stats.ucl), color: C.warning, dash: [6, 4], width: 1.3, label: `UCL ${fmtNum(stats.ucl)}` });
    if (control && stats?.lcl !== null && stats?.lcl !== undefined) lines.push({ value: Number(stats.lcl), color: C.warning, dash: [6, 4], width: 1.3, label: `LCL ${fmtNum(stats.lcl)}` });
    if (mean && stats?.mean !== null && stats?.mean !== undefined) lines.push({ value: Number(stats.mean), color: '#94a3b8', dash: [2, 4], width: 1.2, label: `Rata-rata ${fmtNum(stats.mean)}` });
    return lines;
}

function timeAxis(window, isDay) {
    const step = (isDay ? 2 : 1) * 3600 * 1000;
    return {
        type: 'linear',
        min: window.start,
        max: window.end,
        grid: gridOpts,
        border: borderOpts,
        // tick di jam bulat (08:00, 10:00, …) — waktu "ms lokal" selaras jam dinding
        afterBuildTicks: (scale) => {
            const ticks = [];
            for (let t = Math.ceil(scale.min / step) * step; t <= scale.max; t += step) ticks.push({ value: t });
            scale.ticks = ticks;
        },
        ticks: {
            callback: (v) => hhmm(v),
            maxRotation: 0,
            padding: 6,
        },
    };
}

function pickHandler(onPick) {
    return (evt, _els, chart) => {
        if (!onPick) return;
        const els = chart.getElementsAtEventForMode(evt, 'nearest', { intersect: false }, true);
        if (!els.length) return;
        const raw = chart.data.datasets[els[0].datasetIndex].data[els[0].index];
        if (raw?.id) onPick(raw.id, raw);
    };
}

/* ------------------------------------------------------------------ builders */

/**
 * Run chart nilai per part terhadap waktu.
 * points: [{x(ms), y, id, jdg, shift, set, jig, cls}]
 */
export const FAIL_STYLE = {
    ng: { label: 'Judge NG / Fail', color: C.critical },
    routing: { label: 'Fail → pindah SET', color: '#94a3b8' },
};

export function runChart(canvas, cfg) {
    const { window, isDay, points, spikeIds = new Set(), stats, threshold, unit = '', yTitle = '', revisions = [], onPick, showMA = true, failMode = 'ng', yMax = null } = cfg;
    const failStyle = FAIL_STYLE[failMode] || FAIL_STYLE.ng;
    const main = points.filter((p) => p.jdg !== 0);
    const fails = points.filter((p) => p.jdg === 0);
    const spikes = points.filter((p) => spikeIds.has(p.id));
    const datasets = [];
    const mainStyle = (color, label) => ({
        label,
        data: [],
        backgroundColor: alpha(color, 0.78),
        borderColor: alpha(color, 0.78),
        pointRadius: 2.1,
        pointHoverRadius: 5,
        pointHoverBorderColor: () => C.surface,
        pointHoverBorderWidth: 2,
        _kind: 'main',
    });
    if (isDay) {
        const s1 = mainStyle(C.s1, 'Shift 1');
        const s2 = mainStyle(C.s2, 'Shift 2');
        for (const p of main) (p.shift === 2 ? s2 : s1).data.push(p);
        datasets.push(s1, s2);
    } else {
        const ds = mainStyle(C.s1, 'Nilai (judge OK)');
        ds.data = main;
        datasets.push(ds);
    }
    datasets.push({
        label: failStyle.label,
        data: fails,
        backgroundColor: failStyle.color,
        borderColor: () => C.surface,
        borderWidth: failMode === 'routing' ? 1.5 : 2,
        pointRadius: failMode === 'routing' ? 3.2 : 4,
        pointHoverRadius: 6,
        _kind: 'fail',
    });
    datasets.push({
        label: 'Lonjakan R1',
        data: spikes,
        backgroundColor: 'rgba(0,0,0,0)',
        borderColor: () => C.ink,
        borderWidth: 1.5,
        pointRadius: 6.5,
        pointHoverRadius: 8,
        _kind: 'spike',
    });

    const refs = refLineSet(stats, threshold);
    const [lo, hi] = minMax(points.map((p) => p.y));
    const range = niceRange([lo, hi, ...refs.map((r) => r.value).filter((v) => yMax === null || v <= yMax)]);
    if (yMax !== null && range.max > yMax) range.max = yMax;
    const ma = showMA ? movingAverage(main.slice().sort((a, b) => a.x - b.x)) : [];

    return new Chart(canvas, {
        type: 'scatter',
        data: { datasets },
        options: {
            parsing: false,
            normalized: true,
            interaction: { mode: 'nearest', intersect: false, axis: 'xy' },
            onClick: pickHandler(onPick),
            onHover: (evt, els) => {
                evt.native.target.style.cursor = els.length && onPick ? 'pointer' : 'default';
            },
            scales: {
                x: timeAxis(window, isDay),
                y: {
                    ...range,
                    grid: gridOpts,
                    border: borderOpts,
                    title: { display: !!yTitle, text: yTitle, color: () => C.muted, font: { weight: '700' } },
                    ticks: { padding: 6, callback: (v) => fmtNum(v, 2) },
                },
            },
            plugins: {
                shiftBands: { show: isDay, shift2: window.shift2, end: window.end, markers: revisions },
                refLines: { lines: refs },
                maLine: { points: ma },
                crosshair: { enabled: true },
                tooltip: {
                    callbacks: {
                        title: (items) => (items[0] ? hhmmss(items[0].raw.x) : ''),
                        label: (item) => {
                            const p = item.raw;
                            const bits = [`${fmtNum(p.y, 3)} ${unit}`.trim()];
                            if (p.jdg === 0) bits.push(failMode === 'routing' ? 'Fail → pindah SET' : 'judge NG');
                            if (spikeIds.has(p.id)) bits.push('lonjakan R1');
                            return bits.join(' · ');
                        },
                        afterLabel: (item) => {
                            const p = item.raw;
                            const bits = [];
                            if (p.set) bits.push(`SET ${p.set}`);
                            if (p.jig) bits.push(`Jig ${p.jig}`);
                            if (p.cls) bits.push(`Kelas ${p.cls}`);
                            bits.push(`Shift ${p.shift}`);
                            return `${bits.join(' · ')}\nKlik untuk detail part`;
                        },
                    },
                },
            },
        },
    });
}

/** Histogram distribusi nilai + garis threshold (vertikal). */
export function histogram(canvas, { values, threshold, stats, unit = '', bins = 30, outsideColor = C.critical }) {
    const lims = [threshold?.lower, threshold?.upper].filter((v) => v !== null && v !== undefined).map(Number);
    const [vlo, vhi] = minMax(values);
    let lo = Math.min(vlo, ...lims);
    let hi = Math.max(vhi, ...lims);
    if (!Number.isFinite(lo) || !Number.isFinite(hi)) return null;
    if (lo === hi) {
        lo -= 1;
        hi += 1;
    }
    const pad = (hi - lo) * 0.04;
    lo -= pad;
    hi += pad;
    const w = (hi - lo) / bins;
    const counts = new Array(bins).fill(0);
    for (const v of values) {
        if (!Number.isFinite(v)) continue;
        const i = Math.min(bins - 1, Math.max(0, Math.floor((v - lo) / w)));
        counts[i] += 1;
    }
    const lower = threshold?.lower ?? null;
    const upper = threshold?.upper ?? null;
    const data = counts.map((c, i) => ({ x: lo + w * (i + 0.5), y: c }));
    const colors = data.map((d) => ((lower !== null && d.x < lower) || (upper !== null && d.x > upper) ? outsideColor : C.s1));
    const refs = refLineSet(stats, threshold, { control: true }).map((r) => ({ ...r, label: null }));
    return new Chart(canvas, {
        type: 'bar',
        data: { datasets: [{ label: 'Jumlah part', data, backgroundColor: colors, borderRadius: { topLeft: 3, topRight: 3 }, barPercentage: 0.94, categoryPercentage: 1 }] },
        options: {
            parsing: false,
            scales: {
                x: { type: 'linear', min: lo, max: hi, offset: false, grid: { display: false }, border: borderOpts, ticks: { maxTicksLimit: 6, callback: (v) => fmtNum(v, 2) } },
                y: { beginAtZero: true, grid: gridOpts, border: borderOpts, ticks: { precision: 0, padding: 6 } },
            },
            plugins: {
                refLines: { axis: 'x', lines: refs },
                tooltip: {
                    callbacks: {
                        title: (items) => {
                            const x = items[0].raw.x;
                            return `${fmtNum(x - w / 2, 3)} – ${fmtNum(x + w / 2, 3)} ${unit}`.trim();
                        },
                        label: (item) => `${fmtInt(item.raw.y)} part`,
                    },
                },
            },
        },
    });
}

/** Peta centering: scatter EDGE X vs Y + kotak threshold. */
export function scatterXY(canvas, { points, isDay, thrX, thrY, onPick }) {
    const datasets = [];
    const mk = (color, label) => ({ label, data: [], backgroundColor: alpha(color, 0.7), borderColor: alpha(color, 0.7), pointRadius: 2.3, pointHoverRadius: 5 });
    const ok = points.filter((p) => p.jdg !== 0);
    if (isDay) {
        const a = mk(C.s1, 'Shift 1');
        const b = mk(C.s2, 'Shift 2');
        for (const p of ok) (p.shift === 2 ? b : a).data.push(p);
        datasets.push(a, b);
    } else {
        const a = mk(C.s1, 'Posisi (judge OK)');
        a.data = ok;
        datasets.push(a);
    }
    datasets.push({ label: 'Judge NG', data: points.filter((p) => p.jdg === 0), backgroundColor: C.critical, borderColor: () => C.surface, borderWidth: 2, pointRadius: 4 });
    const xs = niceRange([...points.map((p) => p.x), thrX?.lower, thrX?.upper].map((v) => (v === null || v === undefined ? null : Number(v))), 0.05);
    const ys = niceRange([...points.map((p) => p.y), thrY?.lower, thrY?.upper].map((v) => (v === null || v === undefined ? null : Number(v))), 0.05);
    return new Chart(canvas, {
        type: 'scatter',
        data: { datasets },
        options: {
            parsing: false,
            interaction: { mode: 'nearest', intersect: false },
            onClick: pickHandler(onPick),
            scales: {
                x: { ...xs, grid: gridOpts, border: borderOpts, title: { display: true, text: 'Posisi X (px)', color: () => C.muted, font: { weight: '700' } }, ticks: { callback: (v) => fmtNum(v, 1) } },
                y: { ...ys, grid: gridOpts, border: borderOpts, title: { display: true, text: 'Posisi Y (px)', color: () => C.muted, font: { weight: '700' } }, ticks: { callback: (v) => fmtNum(v, 1) } },
            },
            plugins: {
                boxLimits: { box: { x0: thrX?.lower, x1: thrX?.upper, y0: thrY?.lower, y1: thrY?.upper } },
                tooltip: {
                    callbacks: {
                        title: (items) => (items[0] ? hhmmss(items[0].raw.t) : ''),
                        label: (item) => `X ${fmtNum(item.raw.x, 3)} · Y ${fmtNum(item.raw.y, 3)}`,
                        afterLabel: (item) => [item.raw.jig ? `Jig ${item.raw.jig}` : null, `Shift ${item.raw.shift}`].filter(Boolean).join(' · '),
                    },
                },
            },
        },
    });
}

/** Bar / column chart umum (grouped atau stacked). */
export function bars(canvas, { labels, datasets, stacked = false, horizontal = false, yTitle = '', valueFmt = fmtInt, onIndex, refLines: lines = [], shadeFrom = null, tooltipTitle = null }) {
    const ds = datasets.map((d, i) => ({
        label: d.label,
        data: d.data,
        backgroundColor: d.color,
        hoverBackgroundColor: alpha(d.color, 0.85),
        maxBarThickness: 24,
        borderRadius: stacked ? (i === datasets.length - 1 ? { topLeft: 4, topRight: 4, bottomLeft: 0, bottomRight: 0 } : 0) : 4,
        borderSkipped: stacked ? false : 'start',
        borderWidth: stacked ? (horizontal ? { right: 2 } : { top: 2 }) : 0,
        borderColor: () => C.surface,
    }));
    const valueAxis = { stacked, beginAtZero: true, grid: gridOpts, border: borderOpts, title: { display: !!yTitle, text: yTitle, color: () => C.muted, font: { weight: '700' } }, ticks: { padding: 6, callback: (v) => valueFmt(v) } };
    const catAxis = { stacked, grid: { display: false }, border: borderOpts, ticks: { maxRotation: 0, autoSkipPadding: 8 } };
    return new Chart(canvas, {
        type: 'bar',
        data: { labels, datasets: ds },
        options: {
            indexAxis: horizontal ? 'y' : 'x',
            interaction: { mode: 'index', intersect: false },
            onClick: (evt, els) => {
                if (onIndex && els.length) onIndex(els[0].index);
            },
            scales: horizontal ? { x: valueAxis, y: catAxis } : { x: catAxis, y: valueAxis },
            plugins: {
                refLines: { lines },
                catBand: { from: shadeFrom },
                tooltip: {
                    callbacks: {
                        title: (items) => (tooltipTitle ? tooltipTitle(items[0].dataIndex) : items[0]?.label),
                        label: (item) => `${item.dataset.label}: ${valueFmt(item.raw)}`,
                    },
                },
            },
        },
    });
}

/* ------------------------------------------------------------------ HTML helpers */

/** Legenda HTML: items [{type:'dot'|'line'|'dash'|'rect'|'ring', color, label}] */
export function legend(items) {
    return el(
        'div',
        { class: 'legend' },
        items.map((it) => {
            let key;
            if (it.type === 'line' || it.type === 'dash') key = el('span', { class: `key-line ${it.type === 'dash' ? 'dash' : ''}`, style: { borderTopColor: it.color } });
            else if (it.type === 'rect') key = el('span', { class: 'key-rect', style: { background: it.color } });
            else if (it.type === 'ring') key = el('span', { class: 'key-ring' });
            else key = el('span', { class: 'key-dot', style: { background: it.color } });
            return el('span', { class: 'key' }, key, it.label);
        }),
    );
}

/** Segmented bar (satu keseluruhan dibagi beberapa bagian). parts [{label, value, color, darkText}] */
export function segbar(parts, { thin = false, showLabels = true } = {}) {
    const total = parts.reduce((s, p) => s + (p.value || 0), 0);
    const bar = el('div', { class: `segbar ${thin ? 'thin' : ''}`, role: 'img', 'aria-label': parts.map((p) => `${p.label} ${fmtInt(p.value)}`).join(', ') });
    if (!total) {
        bar.append(el('span', { style: { flex: '1', background: 'var(--border-2)' } }));
        return bar;
    }
    for (const p of parts) {
        if (!p.value) continue;
        const share = (p.value / total) * 100;
        const seg = el('span', { style: { flex: `${p.value} 1 0`, background: p.color }, title: `${p.label}: ${fmtInt(p.value)} (${share.toFixed(1)}%)` });
        if (p.darkText) seg.classList.add('dark-text');
        if (!thin && showLabels && share >= 9) seg.textContent = `${share.toFixed(share < 10 ? 1 : 0)}%`;
        bar.append(seg);
    }
    return bar;
}

export function downloadPNG(chart, filename) {
    if (!chart) return;
    chart.$exporting = true;
    chart.draw();
    const url = chart.toBase64Image('image/png', 1);
    chart.$exporting = false;
    chart.draw();
    const a = el('a', { href: url, download: filename });
    document.body.append(a);
    a.click();
    a.remove();
}

export function destroy(chart) {
    if (chart) chart.destroy();
    return null;
}

export { Chart };
