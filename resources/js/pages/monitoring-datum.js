import { $, clear, el, pageData } from '../lib/dom.js';
import { C, Chart, legend } from '../lib/charts.js';
import { fmtDT, fmtInt, fmtNum, fmtSigned, hhmm } from '../lib/format.js';

const edge = ['Posisi X', 'Posisi Y', 'Detect Point'];
const width = ['Lebar'];
const ai = ['Skor AI'];
const position = 'EDGE POSITION';

// Matrix Datum pp. 2–4. The VS Creator sequence also lists PART 1 = Pass for REAR 1.
const tools = {
    [position]: { metrics: edge },
    'JIG EDGE': { metrics: edge, datum: [position] },
    'FRONT EDGE 1': { metrics: edge, datum: [position] },
    'FRONT EDGE 2': { metrics: edge, datum: [position] },
    'FRONT EDGE 3': { metrics: edge, datum: [position] },
    'REAR EDGE 1': { metrics: edge, datum: [position] },
    'REAR EDGE 2': { metrics: edge, datum: [position] },
    'REAR EDGE 3': { metrics: edge, datum: [position] },
    'X-AXIS FRONT 1': { metrics: edge, datum: [position] },
    'X-AXIS FRONT 2': { metrics: edge, datum: [position] },
    'X-AXIS REAR 1': { metrics: edge, datum: [position] },
    'X-AXIS REAR 2': { metrics: edge, datum: [position] },
    'Y-AXIS WIDTH': { metrics: ['Nilai'], datum: [position] },
    'SWASH TO JIG': { metrics: width, datum: ['JIG EDGE'] },
    'PART 1': { metrics: width, datum: ['FRONT EDGE 2'], condition: ['SWASH TO JIG', 'Pass'] },
    'PART 2': { metrics: width, datum: ['FRONT EDGE 2'], condition: ['PART 1', 'Fail'] },
    'FRONT 1': { metrics: ai, datum: ['FRONT EDGE 1'], condition: ['PART 1', 'Pass'] },
    'FRONT 2': { metrics: ai, datum: ['FRONT EDGE 2'], condition: ['PART 2', 'Pass'] },
    'FRONT 3': { metrics: ai, datum: ['FRONT EDGE 1'], condition: ['PART 2', 'Fail'] },
    'FRONT 4': { metrics: ai, datum: ['FRONT EDGE 3'], condition: ['SWASH TO JIG', 'Fail'] },
    'REAR 1': { metrics: ai, datum: ['REAR EDGE 1'], condition: ['PART 1', 'Pass'] },
};

for (const side of ['FRONT', 'REAR']) {
    for (const result of ['Pass', 'Fail']) {
        for (const n of [1, 2]) {
            tools[`RACE ${side} ${result.toUpperCase()} ${n}`] = {
                metrics: width,
                datum: [`X-AXIS ${side} ${n}`, 'Y-AXIS WIDTH'],
                condition: [`${side} 1`, result],
            };
        }
    }
}

// Address assignments from Analisa Kamera.html, in its datum order.
const datumOrder = [
    position, 'JIG EDGE', 'FRONT EDGE 1', 'FRONT EDGE 2', 'FRONT EDGE 3', 'REAR EDGE 1',
    'REAR EDGE 2', 'REAR EDGE 3', 'X-AXIS FRONT 1', 'X-AXIS FRONT 2', 'X-AXIS REAR 1', 'X-AXIS REAR 2',
];
const registerCode = value => `W${value.toString(16).toUpperCase().padStart(4, '0')}`;
const toolRegisters = {
    ...Object.fromEntries(datumOrder.map((tool, i) =>
        [tool, edge.map((_, j) => registerCode(0x16 + 6 * i + 2 * j))])),
    'Y-AXIS WIDTH': ['W0060'],
    'SWASH TO JIG': ['W0062'],
    'PART 1': ['W0064'],
    'PART 2': ['W0066'],
    'FRONT 1': ['W0068'],
    'FRONT 2': ['W006C'],
    'FRONT 3': ['W0070'],
    'FRONT 4': ['W0074'],
    'REAR 1': ['W0078'],
    'RACE FRONT PASS 1': ['W007C'],
    'RACE FRONT FAIL 1': ['W007E'],
    'RACE FRONT PASS 2': ['W0080'],
    'RACE FRONT FAIL 2': ['W0082'],
    'RACE REAR PASS 1': ['W0084'],
    'RACE REAR FAIL 1': ['W0086'],
    'RACE REAR PASS 2': ['W0088'],
};
const colors = { anomaly: '#dc4545', normal: '#3987e5', median: '#ad7910' };
const option = (value, label = value) => el('option', { value }, label);
const direction = (value, mean) => {
    if (value === null || mean === null) return { label: '–', css: '' };
    if (Math.abs(value - mean) < 1e-8) return { label: 'Setara rata-rata', css: 'chip-muted' };
    return value < mean
        ? { label: '↓ Di bawah rata-rata', css: 'chip-ng' }
        : { label: '↑ Di atas rata-rata', css: 'chip-info' };
};

function seriesStats(values) {
    if (!values.length) return null;
    const n = values.length;
    const ordered = [...values].sort((a, b) => a - b);
    const middle = Math.floor(n / 2);
    const median = n % 2 ? ordered[middle] : (ordered[middle - 1] + ordered[middle]) / 2;
    const mean = ordered.reduce((sum, value) => sum + value, 0) / n;
    const sd = Math.sqrt(ordered.reduce((sum, value) => sum + (value - mean) ** 2, 0) / n);
    return { mean, median, sd, lower: median - 2 * sd, upper: median + 2 * sd };
}

const outsideBand = (value, stat) => Number.isFinite(value) && stat?.sd > 0 && (value < stat.lower || value > stat.upper);

function datumPaths(tool) {
    const parents = tools[tool].datum || [];
    return parents.length ? parents.flatMap(parent => datumPaths(parent).map(path => [...path, tool])) : [[tool]];
}

function prerequisites(tool, result = new Map()) {
    for (const parent of tools[tool].datum || []) {
        result.set(parent, [...(result.get(parent) || []), `Datum untuk ${tool}`]);
        prerequisites(parent, result);
    }
    const [gate, required] = tools[tool].condition || [];
    if (gate) {
        result.set(gate, [...(result.get(gate) || []), `${required} agar ${tool} berjalan`]);
        prerequisites(gate, result);
    }
    return result;
}

export default function init() {
    const log = pageData('datum-log');
    if (!log?.rows?.length) return;

    const { registers, rows } = log;
    const times = rows.map(row => Date.parse(`${row[0].replace(' ', 'T')}Z`));
    const samples = rows.map((row, index) => ({ row, index }))
        .filter(({ row }) => row.slice(1).some(value => value !== null && value !== 0));
    const stats = registers.map((_, column) =>
        seriesStats(samples.map(({ row }) => row[column + 1]).filter(value => value !== null && value !== 0)));
    const toolSelect = $('#datum-tool');
    const registerSelect = $('#datum-register');
    const recordSelect = $('#datum-record');
    const anomalySelect = $('#datum-anomaly');
    const detail = $('#datum-detail');
    const canvas = $('#datum-chart');
    let chart;
    let anomalies = [];

    const mappedRegister = (tool, metric) => toolRegisters[tool]?.[tools[tool].metrics.indexOf(metric)] || '';
    $('#datum-source').textContent = `${fmtInt(rows.length)} rekaman · ${fmtDT(rows[0][0])} hingga ${fmtDT(rows.at(-1)[0])}`
        + (samples.length !== rows.length ? ` · ${fmtInt(rows.length - samples.length)} rekaman semua-nol dikeluarkan dari grafik dan rata-rata` : '');
    toolSelect.append(...Object.keys(tools).map(tool => option(tool)), option('', 'Register referensi'));
    recordSelect.append(...samples.map(({ row, index }) => option(index, `${fmtDT(row[0])} · #${index + 1}`)));
    $('#datum-legend').append(legend([
        { type: 'dot', color: colors.anomaly, label: 'Di luar median ± 2σ' },
        { type: 'dot', color: colors.normal, label: 'Dalam batas' },
        { type: 'dash', color: colors.median, label: 'Median' },
    ]));

    function renderTool() {
        const tool = toolSelect.value;
        const fields = tools[tool]?.metrics || [];
        const entries = tool
            ? fields.map(metric => [metric, mappedRegister(tool, metric)])
            : registers.map(register => [register, register]);
        const choices = entries.filter(([, register]) => registers.includes(register));
        clear(registerSelect).append(...(choices.length
            ? choices.map(([metric, register]) => option(metric, tool ? `${metric} · ${register}` : register))
            : [option('', 'Tidak tersedia di referensi')]));
        registerSelect.disabled = !choices.length;
        renderChart();
    }

    function renderDetail() {
        const index = Number(recordSelect.value);
        const row = rows[index];
        const tool = toolSelect.value;
        const metric = registerSelect.value;
        const selectedRegister = tool ? mappedRegister(tool, metric) : metric;
        clear(detail).append(el('h2', { class: 'card-title' }, fmtDT(row[0]), ` · Rekaman #${index + 1}`));

        const lines = [];
        function addLine(name, metricLabel, register, relation) {
            const column = registers.indexOf(register);
            const value = column < 0 ? null : row[column + 1] || null;
            const stat = stats[column];
            const mean = metricLabel === 'Detect Point' ? null : stat?.mean ?? null;
            const mark = direction(value, mean);
            lines.push(el('tr', {},
                el('td', {}, el('b', {}, name), ' · ', metricLabel),
                el('td', {}, relation),
                el('td', {}, register || '–'),
                el('td', { class: 'r' }, fmtNum(value, 5)),
                el('td', { class: 'r' }, fmtNum(mean, 5)),
                el('td', { class: 'r' }, value === null || mean === null ? '–' : fmtSigned(value - mean, 5)),
                el('td', {}, mark.css
                    ? el('span', { class: `chip ${Math.abs(value - mean) > 2 * stat.sd ? 'chip-ng' : mark.css}` },
                        mark.label, Math.abs(value - mean) > 2 * stat.sd ? ' · jauh' : '')
                    : mark.label)));
        }

        if (selectedRegister) addLine(tool || 'Register referensi', metric, selectedRegister, 'Titik dipilih');
        if (tool) {
            for (const field of tools[tool].metrics.filter(field => field !== metric)) {
                addLine(tool, field, mappedRegister(tool, field), 'Tool yang sama');
            }
            const paths = datumPaths(tool);
            if (paths[0].length > 1) detail.append(el('p', { class: 'note' }, paths.map(path => path.join(' → ')).join(' · ')));
            else detail.append(el('p', { class: 'note' }, 'Datum utama dari Matrix Datum.'));
            for (const [parent, relations] of prerequisites(tool)) {
                for (const field of tools[parent].metrics) {
                    addLine(parent, field, mappedRegister(parent, field), [...new Set(relations)].join(' · '));
                }
            }
        }
        if (lines.length) detail.append(el('div', { class: 'table-wrap' },
            el('table', { class: 'tbl' },
                el('thead', {}, el('tr', {}, ['Tool / metrik', 'Hubungan', 'Register', 'Nilai', 'Rata-rata', 'Selisih', 'Posisi nilai']
                    .map((label, i) => el('th', { class: i >= 3 && i <= 5 ? 'r' : '' }, label)))),
                el('tbody', {}, lines))));
    }

    function renderChart() {
        chart?.destroy();
        chart = null;
        const tool = toolSelect.value;
        const metric = registerSelect.value;
        const register = tool ? mappedRegister(tool, metric) : metric;
        const column = registers.indexOf(register);
        const stat = stats[column];
        const points = column < 0 ? [] : rows.map((row, index) => ({ x: times[index], y: row[column + 1] || null, index }));
        anomalies = points.filter(point => point.y !== null && outsideBand(point.y, stat));
        clear(anomalySelect).append(option('', anomalies.length ? `Pilih dari ${anomalies.length} titik` : 'Tidak ada titik merah'),
            ...anomalies.map(({ index }) => option(index, fmtDT(rows[index][0]))));
        anomalySelect.disabled = !anomalies.length;
        const chartBox = canvas.parentElement;
        chartBox.querySelector('.chart-empty')?.remove();
        $('#datum-series-title').textContent = [tool, tool && metric, register].filter(Boolean).join(' · ') || 'Grafik nilai';
        $('#datum-legend').classList.toggle('hidden', !stat);
        if (!stat) {
            chartBox.append(el('div', { class: 'chart-empty' }, register ? 'Register ini tidak memiliki nilai.' : 'Data tool ini tidak tersedia di referensi.'));
            renderDetail();
            return;
        }
        const values = {
            type: 'scatter', label: register, data: points, showLine: true, spanGaps: false,
            borderColor: colors.normal, borderWidth: 1.3,
            pointRadius: ({ raw }) => outsideBand(raw?.y, stat) ? 5 : 2.5,
            pointHoverRadius: 7, pointHitRadius: 5,
            pointBackgroundColor: ({ raw }) => outsideBand(raw?.y, stat) ? colors.anomaly : colors.normal,
            pointBorderColor: () => C.ink,
            pointBorderWidth: ({ raw }) => raw?.index === Number(recordSelect.value) ? 2 : 0,
        };
        const guide = (label, y, style) => ({
            type: 'line', label, data: [{ x: times[0], y }, { x: times.at(-1), y }],
            pointRadius: 0, pointHitRadius: 0, ...style,
        });
        chart = new Chart(canvas, {
            type: 'scatter',
            data: { datasets: [
                values,
                guide('Batas bawah', stat.lower, { borderWidth: 0 }),
                guide('Batas atas', stat.upper, { borderWidth: 0, fill: '-1', backgroundColor: 'rgba(57, 135, 229, .13)' }),
                guide('Median', stat.median, { borderColor: colors.median, borderDash: [6, 4], borderWidth: 1.5 }),
            ] },
            options: {
                parsing: false,
                scales: {
                    x: { type: 'linear', ticks: { callback: value => hhmm(value), maxTicksLimit: 12 }, grid: { color: () => C.grid } },
                    y: { grid: { color: () => C.grid }, ticks: { callback: value => fmtNum(value, 4) } },
                },
                interaction: { mode: 'nearest', intersect: true },
                onClick: (_event, hits) => {
                    const point = hits.length && hits[0].datasetIndex === 0 ? points[hits[0].index] : null;
                    if (point) {
                        recordSelect.value = String(point.index);
                        selectRecord();
                    }
                },
                plugins: {
                    tooltip: {
                        filter: item => item.datasetIndex === 0,
                        callbacks: {
                            title: ([item]) => fmtDT(rows[item.raw.index][0]),
                            label: ({ raw }) => `${register} · ${fmtNum(raw.y, 5)}`,
                            afterLabel: ({ raw }) => [
                                direction(raw.y, stat.mean).label,
                                outsideBand(raw.y, stat) ? 'Di luar median ± 2σ' : '',
                            ].filter(Boolean),
                        },
                    },
                },
            },
        });
        selectRecord();
    }

    function selectRecord() {
        anomalySelect.value = anomalies.some(point => String(point.index) === recordSelect.value) ? recordSelect.value : '';
        chart?.update('none');
        renderDetail();
    }

    toolSelect.addEventListener('change', renderTool);
    registerSelect.addEventListener('change', renderChart);
    recordSelect.addEventListener('change', selectRecord);
    anomalySelect.addEventListener('change', () => {
        if (!anomalySelect.value) return;
        recordSelect.value = anomalySelect.value;
        selectRecord();
    });
    if (samples.length) renderTool();
}
