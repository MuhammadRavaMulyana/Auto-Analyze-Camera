"""Export hasil grafik parameter monitoring per Shift 1, Shift 2, dan Harian (2 shift).

Excel (.xlsx) berisi grafik native Excel (bisa diedit):
  Ringkasan | Statistik | Grafik Nilai Part | Grafik Posisi XY | Grafik AI | Temuan | Data
CSV berisi data mentah per part untuk scope yang dipilih.
"""
from __future__ import annotations

import json
import math
from datetime import date, datetime
from pathlib import Path

import pandas as pd
from openpyxl import Workbook
from openpyxl.chart import BarChart, Reference, ScatterChart, Series
from openpyxl.chart.label import DataLabelList
from openpyxl.chart.marker import Marker
from openpyxl.chart.series import DataPoint
from openpyxl.chart.shapes import GraphicalProperties
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.utils import get_column_letter
from openpyxl.utils.datetime import to_excel

from . import analysis
from . import shift as shiftmod
from .config import metric_list, settings, tools, tools_config
from .db import query_all, query_one

C_S1 = "2563EB"     # Shift 1
C_S2 = "7C3AED"     # Shift 2
C_LIMIT = "DC2626"  # threshold
C_CTRL = "F59E0B"   # batas kendali ±3σ
C_MEAN = "64748B"
C_OK, C_OKS, C_NG = "16A34A", "F59E0B", "DC2626"
SET_COLORS = ["2563EB", "0EA5E9", "A855F7", "F97316"]

HEAD_FILL = PatternFill("solid", fgColor="0F172A")
HEAD_FONT = Font(bold=True, color="FFFFFF")
TITLE_FONT = Font(bold=True, size=15, color="0F172A")
SUB_FONT = Font(size=10, color="475569")
BOLD = Font(bold=True)
THIN = Side(style="thin", color="CBD5E1")
BORDER = Border(left=THIN, right=THIN, top=THIN, bottom=THIN)
SEV_FILL = {"critical": PatternFill("solid", fgColor="FEE2E2"), "warning": PatternFill("solid", fgColor="FEF3C7"),
            "info": PatternFill("solid", fgColor="E0F2FE")}
STATUS_FILL = {"kritis": "FEE2E2", "perhatian": "FEF3C7", "normal": "DCFCE7", "kosong": "F1F5F9"}


def _f(v):
    try:
        fv = float(v)
    except (TypeError, ValueError):
        return None
    return None if (math.isnan(fv) or math.isinf(fv)) else fv


def _json(v):
    if not v:
        return {}
    try:
        return json.loads(v)
    except (TypeError, ValueError):
        return {}


# --------------------------------------------------------------------------------------
# Data
# --------------------------------------------------------------------------------------
def load_scope(conn, prod_date: date, scope: str, model: str) -> pd.DataFrame:
    start, end = shiftmod.window(prod_date, scope)
    cols = analysis._part_columns()
    sql = (f"SELECT {', '.join(cols)} FROM parts WHERE prod_date=%s AND measured_at >= %s AND measured_at < %s"
           + (" AND model=%s" if model != "*" else "") + " ORDER BY measured_at, id")
    params = [prod_date, start, end] + ([model] if model != "*" else [])
    from .db import query_df
    return analysis._normalize(query_df(conn, sql, tuple(params)))


def load_run(conn, prod_date: date, scope: str, model: str) -> dict | None:
    run = query_one(conn, "SELECT * FROM analysis_runs WHERE prod_date=%s AND scope=%s AND model=%s",
                    (prod_date, scope, model))
    if not run:
        return None
    run["summary"] = _json(run.get("summary"))
    run["baseline_info"] = _json(run.get("baseline_info"))
    run["stats"] = query_all(conn, "SELECT * FROM analysis_stats WHERE run_id=%s ORDER BY id", (run["id"],))
    for s in run["stats"]:
        s["extra"] = _json(s.get("extra"))
    run["findings"] = query_all(conn, "SELECT * FROM anomalies WHERE run_id=%s ORDER BY FIELD(severity,"
                                      "'critical','warning','info'), rule_code, id", (run["id"],))
    return run


def ensure_runs(conn, prod_date: date, scope: str, model: str) -> dict:
    scopes = ["shift1", "shift2", "day"] if scope == "day" else [scope]
    runs = {s: load_run(conn, prod_date, s, model) for s in scopes}
    if any(r is None for r in runs.values()):
        analysis.analyze_date(conn, prod_date)
        runs = {s: load_run(conn, prod_date, s, model) for s in scopes}
    return runs


# --------------------------------------------------------------------------------------
# Helper tulis sheet
# --------------------------------------------------------------------------------------
def _header(ws, row: int, values: list, widths: list | None = None) -> None:
    for j, v in enumerate(values, start=1):
        c = ws.cell(row=row, column=j, value=v)
        c.fill = HEAD_FILL
        c.font = HEAD_FONT
        c.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)
        c.border = BORDER
    if widths:
        for j, w in enumerate(widths, start=1):
            ws.column_dimensions[get_column_letter(j)].width = w


def _row(ws, row: int, values: list, fmt: dict | None = None, fill=None) -> None:
    for j, v in enumerate(values, start=1):
        c = ws.cell(row=row, column=j, value=v)
        c.border = BORDER
        if fmt and j in fmt:
            c.number_format = fmt[j]
        if fill is not None:
            c.fill = fill


def _title(ws, title: str, subtitle: str) -> None:
    ws["A1"] = title
    ws["A1"].font = TITLE_FONT
    ws["A2"] = subtitle
    ws["A2"].font = SUB_FONT


def _tidy(ch, legend_pos: str = "r") -> None:
    """Judul & legenda tidak menimpa area plot, grid tipis abu-abu."""
    from openpyxl.chart.axis import ChartLines

    if ch.title is not None:
        ch.title.overlay = False
    for ax in (ch.x_axis, ch.y_axis):
        if ax.title is not None:
            ax.title.overlay = False
    if ch.legend is not None:
        ch.legend.position = legend_pos
        ch.legend.overlay = False
    grid = ChartLines()
    grid.spPr = GraphicalProperties()
    grid.spPr.line.solidFill = "D9DEE5"
    grid.spPr.line.width = 6350
    ch.y_axis.majorGridlines = grid
    ch.x_axis.majorGridlines = None


def _hour_floor(x: float) -> float:
    return math.floor(x * 24 + 1e-9) / 24


def _hour_ceil(x: float) -> float:
    return math.ceil(x * 24 - 1e-9) / 24


def _marker_series(yref, xref, title: str, color: str, size: int = 3) -> Series:
    s = Series(yref, xref, title=title)
    s.marker = Marker(symbol="circle", size=size)
    s.marker.graphicalProperties = GraphicalProperties(solidFill=color)
    s.marker.graphicalProperties.line.solidFill = color
    s.graphicalProperties = GraphicalProperties()
    s.graphicalProperties.line.noFill = True
    s.smooth = False
    return s


def _line_series(yref, xref, title: str, color: str, dash: str | None = None, width: int = 19050) -> Series:
    s = Series(yref, xref, title=title)
    s.marker = Marker(symbol="none")
    s.graphicalProperties = GraphicalProperties()
    s.graphicalProperties.line.solidFill = color
    s.graphicalProperties.line.width = width
    if dash:
        s.graphicalProperties.line.prstDash = dash
    s.smooth = False
    return s


class RefSheet:
    """Sheet bantu (tersembunyi) untuk garis threshold / batas kendali di grafik."""

    def __init__(self, wb: Workbook):
        self.ws = wb.create_sheet("_ref")
        self.ws.sheet_state = "hidden"
        self.row = 1

    def hline(self, x0: float, x1: float, y: float) -> tuple[Reference, Reference]:
        r = self.row
        self.ws.cell(row=r, column=1, value=x0)
        self.ws.cell(row=r + 1, column=1, value=x1)
        self.ws.cell(row=r, column=2, value=y)
        self.ws.cell(row=r + 1, column=2, value=y)
        self.row += 2
        return (Reference(self.ws, min_col=2, min_row=r, max_row=r + 1),
                Reference(self.ws, min_col=1, min_row=r, max_row=r + 1))

    def polyline(self, pts: list[tuple[float, float]]) -> tuple[Reference, Reference]:
        r = self.row
        for i, (x, y) in enumerate(pts):
            self.ws.cell(row=r + i, column=1, value=x)
            self.ws.cell(row=r + i, column=2, value=y)
        self.row += len(pts)
        return (Reference(self.ws, min_col=2, min_row=r, max_row=r + len(pts) - 1),
                Reference(self.ws, min_col=1, min_row=r, max_row=r + len(pts) - 1))


def _axis_range(values: list[float]) -> tuple[float, float] | None:
    vals = [v for v in values if v is not None]
    if not vals:
        return None
    lo, hi = min(vals), max(vals)
    if hi == lo:
        pad = abs(hi) * 0.05 or 1.0
    else:
        pad = (hi - lo) * 0.08
    lo, hi = lo - pad, hi + pad
    span = hi - lo
    mag = 10 ** math.floor(math.log10(span)) if span > 0 else 1
    step = mag / 2 if span / mag < 3 else mag
    return math.floor(lo / step) * step, math.ceil(hi / step) * step


# --------------------------------------------------------------------------------------
# Builder workbook
# --------------------------------------------------------------------------------------
class ReportBuilder:
    def __init__(self, conn, prod_date: date, scope: str, model: str):
        self.conn = conn
        self.prod_date = prod_date
        self.scope = scope
        self.model = model
        self.start, self.end = shiftmod.window(prod_date, scope)
        self.df = load_scope(conn, prod_date, scope, model)
        self.runs = ensure_runs(conn, prod_date, scope, model)
        self.run = self.runs.get(scope)
        self.stats = {(s["tool_code"], s["metric"]): s for s in (self.run or {}).get("stats", [])}
        self.wb = Workbook()
        self.ref = None
        self.data_ws = None
        self.col_of: dict[str, int] = {}
        self.shift_rows: dict[int, tuple[int, int]] = {}
        self.x0 = to_excel(self.start)
        self.x1 = to_excel(self.end)

    # ------------------------------------------------------------------ public
    def build_xlsx(self, out: Path) -> dict:
        ws = self.wb.active
        ws.title = "Ringkasan"
        self._data_sheet()           # dibuat dulu supaya grafik bisa merujuk
        self.ref = RefSheet(self.wb)
        self._summary_sheet(ws)
        self._stats_sheet()
        self._chart_sheet("Grafik Nilai Part", [m for m in metric_list() if m["type"] in ("edge_width", "intensity")],
                          "Nilai part (Edge Width) per waktu — garis merah = threshold, jingga = batas kendali ±3σ")
        self._xy_sheet()
        self._chart_sheet("Grafik AI", [m for m in metric_list() if m["type"] == "ai"],
                          "Skor AI Classification per waktu — garis merah = threshold skor", ai=True)
        self._findings_sheet()
        order = ["Ringkasan", "Statistik", "Grafik Nilai Part", "Grafik Posisi XY", "Grafik AI", "Temuan", "Data",
                 "_ref"]
        self.wb._sheets = [self.wb[n] for n in order]  # noqa: SLF001
        self.wb.active = 0
        out.parent.mkdir(parents=True, exist_ok=True)
        self.wb.save(out)
        return {"parts": int(len(self.df))}

    def build_csv(self, out: Path) -> dict:
        out.parent.mkdir(parents=True, exist_ok=True)
        df = self.df.copy()
        df.insert(0, "scope", shiftmod.scope_label(self.scope))
        df["measured_at"] = df["measured_at"].dt.strftime("%Y-%m-%d %H:%M:%S")
        df.to_csv(out, index=False, encoding="utf-8-sig")
        return {"parts": int(len(df))}

    # ------------------------------------------------------------------ sheets
    def _data_sheet(self) -> None:
        ws = self.wb.create_sheet("Data")
        self.data_ws = ws
        ctx = [("measured_at", "Waktu"), ("shift", "Shift"), ("model", "Model"), ("program_rev", "Revisi"),
               ("counter", "Counter"), ("jig_no", "Jig"), ("set_no", "SET"), ("front_result", "FRONT"),
               ("rear_result", "REAR"), ("total_status", "Total (hitung)"), ("total_status_cam", "Total (kamera)"),
               ("image_file", "File gambar")]
        cols = list(ctx)
        for t in tools():
            for m in t["metrics"]:
                cols.append((m["column"], f"{t['label']} {m['label']}" if len(t["metrics"]) > 1 or t["type"] == "ai"
                             else t["label"]))
            if t.get("class"):
                cols.append((t["class"], f"{t['label']} Kelas"))
            if t.get("jdg"):
                cols.append((t["jdg"], f"{t['label']} Judge"))
        _header(ws, 1, [c[1] for c in cols])
        ws.freeze_panes = "B2"
        ws.column_dimensions["A"].width = 19
        for j in range(2, len(cols) + 1):
            ws.column_dimensions[get_column_letter(j)].width = 12
        ws.column_dimensions[get_column_letter(12)].width = 28
        self.col_of = {c[0]: j for j, c in enumerate(cols, start=1)}
        df = self.df
        jdg_cols = {t["jdg"] for t in tools() if t.get("jdg")}
        r = 2
        for rec in df.itertuples(index=False):
            for j, (key, _) in enumerate(cols, start=1):
                v = getattr(rec, key)
                if v is None or (isinstance(v, float) and math.isnan(v)) or v is pd.NA or v is pd.NaT:
                    continue
                if key == "measured_at":
                    v = pd.Timestamp(v).to_pydatetime()
                elif key in jdg_cols:
                    v = "OK" if v >= 0.5 else "NG"
                elif key in ("shift", "counter", "jig_no", "set_no"):
                    v = int(v)
                elif isinstance(v, float):
                    v = float(v)
                elif not isinstance(v, (int, str, datetime)):
                    v = str(v)
                c = ws.cell(row=r, column=j, value=v)
                if key == "measured_at":
                    c.number_format = "yyyy-mm-dd hh:mm:ss"
            r += 1
        last = r - 1
        if len(df):
            shifts = df["shift"].to_numpy()
            for sh in (1, 2):
                idx = [i for i, s in enumerate(shifts) if s == sh]
                if idx:
                    self.shift_rows[sh] = (idx[0] + 2, idx[-1] + 2)
        ws.auto_filter.ref = f"A1:{get_column_letter(len(cols))}{max(last, 1)}"

    def _summary_sheet(self, ws) -> None:
        cfg = tools_config()
        label = shiftmod.scope_label(self.scope)
        model_txt = "Semua model" if self.model == "*" else self.model
        _title(ws, f"Laporan Auto Analysis Parameter Kamera — {label}",
               f"{cfg.get('line', '')} · Program {cfg.get('revision', '')} · Tanggal produksi "
               f"{self.prod_date:%d-%m-%Y} · {self.start:%d-%m-%Y %H:%M} s.d. {self.end:%d-%m-%Y %H:%M} · "
               f"{model_txt} · dibuat {datetime.now():%d-%m-%Y %H:%M}")
        ws.column_dimensions["A"].width = 30
        for col in "BCDEFGH":
            ws.column_dimensions[col].width = 15

        scopes = ["shift1", "shift2", "day"] if self.scope == "day" else [self.scope]
        r = 4
        ws.cell(row=r, column=1, value="RINGKASAN HASIL").font = BOLD
        r += 1
        _header(ws, r, ["Indikator"] + [shiftmod.scope_label(s) for s in scopes])
        rows = [("Total part", "parts_count"), ("OK", "ok_count"), ("OK* (AI fail, race pass)", "okstar_count"),
                ("NG", "ng_count"), ("Tidak terhitung", "unknown_count"), ("Yield (%)", "yield_pct"),
                ("Jumlah temuan (R1–R9)", "anomaly_count"), ("Status", "status"), ("Baseline", "baseline_mode")]
        for name, key in rows:
            r += 1
            vals = []
            for s in scopes:
                run = self.runs.get(s) or {}
                v = run.get(key)
                if key == "yield_pct":
                    v = round(_f(v), 2) if _f(v) is not None else None
                if key in ("status", "baseline_mode") and v:
                    v = str(v).upper()
                vals.append(v)
            _row(ws, r, [name] + vals)
            if key == "status":
                for j, s in enumerate(scopes, start=2):
                    st = (self.runs.get(s) or {}).get("status")
                    if st in STATUS_FILL:
                        ws.cell(row=r, column=j).fill = PatternFill("solid", fgColor=STATUS_FILL[st])

        summ = (self.run or {}).get("summary", {})
        # Komposisi SET
        r += 2
        ws.cell(row=r, column=1, value="KOMPOSISI ROUTING SET").font = BOLD
        r += 1
        _header(ws, r, ["SET"] + [shiftmod.scope_label(s) for s in scopes])
        set_row0 = r + 1
        for k, name in (("1", "SET 1 · normal (AI + race)"), ("2", "SET 2 · AI saja"), ("3", "SET 3 · AI saja"),
                        ("4", "SET 4 · AI saja"), ("-", "Tidak terbaca")):
            r += 1
            _row(ws, r, [name] + [((self.runs.get(s) or {}).get("summary", {}).get("sets", {}) or {}).get(k, 0)
                                  for s in scopes])
        set_row1 = set_row0 + 3

        # Hasil sisi
        r += 2
        ws.cell(row=r, column=1, value="HASIL SISI (scope laporan)").font = BOLD
        r += 1
        _header(ws, r, ["Sisi", "OK", "OK*", "NG"])
        for side in ("front", "rear"):
            r += 1
            sc = summ.get(side, {})
            _row(ws, r, [side.upper(), sc.get("OK", 0), sc.get("OK*", 0), sc.get("NG", 0)])

        # Catatan engine
        r += 2
        ws.cell(row=r, column=1, value="CATATAN ENGINE").font = BOLD
        for note in summ.get("notes", []) or []:
            r += 1
            ws.cell(row=r, column=1, value=f"• {note}")
        r += 2
        ws.cell(row=r, column=1, value="TEMUAN PER ATURAN").font = BOLD
        r += 1
        _header(ws, r, ["Aturan", "Jumlah", "Dugaan penyebab"])
        counts: dict[str, int] = {}
        for f in (self.run or {}).get("findings", []):
            counts[f["rule_code"]] = counts.get(f["rule_code"], 0) + 1
        for code, rr in settings()["rules"].items():
            r += 1
            _row(ws, r, [f"{code} · {rr['name']}", counts.get(code, 0), rr["cause"]])
            if counts.get(code):
                for j in range(1, 4):
                    ws.cell(row=r, column=j).fill = SEV_FILL["warning"]

        # Tabel per jam + grafik
        hourly = summ.get("hourly", [])
        hr0 = 5
        hc = 10  # kolom J
        ws.cell(row=hr0 - 1, column=hc, value="TREN PER JAM").font = BOLD
        heads = ["Jam", "Shift", "Part", "OK", "OK*", "NG", "SET 2–4"]
        for j, h in enumerate(heads):
            c = ws.cell(row=hr0, column=hc + j, value=h)
            c.fill = HEAD_FILL
            c.font = HEAD_FONT
            c.border = BORDER
        for i, h in enumerate(hourly, start=1):
            vals = [h["label"], h["shift"], h["n"], h["ok"], h["okstar"], h["ng"], h["set24"]]
            for j, v in enumerate(vals):
                ws.cell(row=hr0 + i, column=hc + j, value=v).border = BORDER
        for j in range(len(heads)):
            ws.column_dimensions[get_column_letter(hc + j)].width = 9
        if hourly:
            bar = BarChart()
            bar.type = "col"
            bar.grouping = "stacked"
            bar.overlap = 100
            bar.title = "Hasil per jam (OK / OK* / NG)"
            bar.y_axis.title = "Part"
            bar.height, bar.width = 8, 18
            data = Reference(ws, min_col=hc + 3, max_col=hc + 5, min_row=hr0, max_row=hr0 + len(hourly))
            bar.add_data(data, titles_from_data=True)
            bar.set_categories(Reference(ws, min_col=hc, min_row=hr0 + 1, max_row=hr0 + len(hourly)))
            for s, col in zip(bar.series, (C_OK, C_OKS, C_NG)):
                s.graphicalProperties.solidFill = col
                s.graphicalProperties.line.solidFill = col
            bar.x_axis.delete = False
            bar.y_axis.delete = False
            _tidy(bar, "t")
            bar.gapWidth = 60
            ws.add_chart(bar, f"{get_column_letter(hc)}{hr0 + len(hourly) + 3}")

        # Komposisi SET (bar horizontal: lebih mudah dibaca daripada pie)
        col_idx = 1 + len(scopes)  # kolom scope laporan (terakhir)
        setbar = BarChart()
        setbar.type = "bar"
        setbar.title = f"Komposisi routing SET — {shiftmod.scope_label(self.scope)}"
        setbar.height, setbar.width = 7, 13
        setbar.add_data(Reference(ws, min_col=col_idx, min_row=set_row0 - 1, max_row=set_row1), titles_from_data=True)
        setbar.set_categories(Reference(ws, min_col=1, min_row=set_row0, max_row=set_row1))
        setbar.legend = None
        setbar.varyColors = False
        for i, colr in enumerate(SET_COLORS):
            pt = DataPoint(idx=i)
            pt.graphicalProperties.solidFill = colr
            pt.graphicalProperties.line.solidFill = colr
            setbar.series[0].dPt.append(pt)
        setbar.dataLabels = DataLabelList()
        setbar.dataLabels.showVal = True
        setbar.dataLabels.showPercent = False
        setbar.dataLabels.showCatName = False
        setbar.dataLabels.showSerName = False
        setbar.dataLabels.showLegendKey = False
        setbar.x_axis.delete = False
        setbar.y_axis.delete = False
        _tidy(setbar, "r")
        setbar.x_axis.scaling.orientation = "maxMin"
        ws.add_chart(setbar, f"A{r + 3}")
        ws.freeze_panes = "A4"

    def _stats_sheet(self) -> None:
        ws = self.wb.create_sheet("Statistik")
        _title(ws, f"Statistik parameter per tool — {shiftmod.scope_label(self.scope)}",
               "Batas kendali = rata-rata ± 3σ · Mepet = % part dalam pita ±5% dari threshold · "
               "Cpk dihitung dari threshold (bila ada)")
        heads = ["Kelompok", "Tool", "Metrik", "Satuan", "n (tool jalan)", "Rata-rata", "σ", "Min", "Maks", "LCL",
                 "UCL", "Batas bawah", "Batas atas", "Cpk", "Mepet (%)", "Fail (judge)", "Di luar batas",
                 "Lonjakan R1"]
        if self.scope == "day":
            heads += ["Rata-rata Shift 1", "Rata-rata Shift 2", "Selisih (σ)"]
        _header(ws, 4, heads, [14, 16, 12, 8] + [11] * (len(heads) - 4))
        ws.freeze_panes = "D5"
        groups = tools_config().get("groups", {})
        s1 = {(s["tool_code"], s["metric"]): s for s in (self.runs.get("shift1") or {}).get("stats", [])}
        s2 = {(s["tool_code"], s["metric"]): s for s in (self.runs.get("shift2") or {}).get("stats", [])}
        r = 4
        num = "0.000"
        for m in metric_list():
            st = self.stats.get((m["tool"], m["metric"]), {})
            r += 1
            vals = [groups.get(m["group"], m["group"]), m["tool_label"], m["label"], m["unit"], st.get("n"),
                    _f(st.get("mean")), _f(st.get("std")), _f(st.get("min")), _f(st.get("max")), _f(st.get("lcl")),
                    _f(st.get("ucl")), _f(st.get("lower_limit")), _f(st.get("upper_limit")), _f(st.get("cpk")),
                    _f(st.get("near_pct")), st.get("fail_count"), st.get("out_of_limit"), st.get("spike_count")]
            if self.scope == "day":
                a = _f((s1.get((m["tool"], m["metric"])) or {}).get("mean"))
                b = _f((s2.get((m["tool"], m["metric"])) or {}).get("mean"))
                sd = _f(st.get("std"))
                vals += [a, b, ((b - a) / sd) if (a is not None and b is not None and sd) else None]
            fmt = {j: num for j in range(6, 14)}
            fmt.update({14: "0.00", 15: "0.0"})
            if self.scope == "day":
                fmt.update({19: num, 20: num, 21: "+0.00;-0.00"})
            _row(ws, r, vals, fmt)
            cpk = _f(st.get("cpk"))
            if cpk is not None:
                fill = "FEE2E2" if cpk < 1.0 else ("FEF3C7" if cpk < 1.33 else "DCFCE7")
                ws.cell(row=r, column=14).fill = PatternFill("solid", fgColor=fill)

    def _run_chart(self, m: dict, title: str) -> ScatterChart | None:
        col = self.col_of.get(m["column"])
        ws = self.data_ws
        if not col or not self.shift_rows:
            return None
        series_vals = self.df[m["column"]].dropna()
        if series_vals.empty:
            return None
        st = self.stats.get((m["tool"], m["metric"]), {})
        lo, hi = _f(st.get("lower_limit")), _f(st.get("upper_limit"))
        lcl, ucl, mean = _f(st.get("lcl")), _f(st.get("ucl")), _f(st.get("mean"))
        ch = ScatterChart()
        ch.title = title
        ch.style = 2
        ch.height, ch.width = 8.2, 18.5
        ch.y_axis.title = f"{m['label']} ({m['unit']})" if m["unit"] else m["label"]
        ch.x_axis.title = "Waktu"
        ch.x_axis.number_format = "hh:mm"
        ch.x_axis.majorUnit = 1 / 24 if self.scope != "day" else 2 / 24
        ch.x_axis.scaling.min = _hour_floor(self.x0)
        ch.x_axis.scaling.max = _hour_ceil(self.x1)
        ch.x_axis.delete = False
        ch.y_axis.delete = False
        _tidy(ch, "r")
        is_score = m["type"] == "ai"
        rng = _axis_range([float(series_vals.min()), float(series_vals.max()), lo, hi, lcl,
                           (min(ucl, 100.0) if (is_score and ucl is not None) else ucl)])
        if rng:
            ymin, ymax = rng
            if is_score:
                ymax = min(ymax, 100.0)
                ymin = max(ymin, 0.0)
            ch.y_axis.scaling.min, ch.y_axis.scaling.max = ymin, ymax
        for sh, color in ((1, C_S1), (2, C_S2)):
            if sh not in self.shift_rows:
                continue
            r0, r1 = self.shift_rows[sh]
            yref = Reference(ws, min_col=col, min_row=r0, max_row=r1)
            xref = Reference(ws, min_col=1, min_row=r0, max_row=r1)
            ch.series.append(_marker_series(yref, xref, f"Shift {sh}", color))
        x0, x1 = _hour_floor(self.x0), _hour_ceil(self.x1)
        if lo is not None:
            ch.series.append(_line_series(*self.ref.hline(x0, x1, lo), "Batas bawah", C_LIMIT))
        if hi is not None:
            ch.series.append(_line_series(*self.ref.hline(x0, x1, hi), "Batas atas", C_LIMIT))
        if lcl is not None:
            ch.series.append(_line_series(*self.ref.hline(x0, x1, lcl), "LCL (−3σ)", C_CTRL, "dash"))
        if ucl is not None and not (m["type"] == "ai" and ucl > 100):
            ch.series.append(_line_series(*self.ref.hline(x0, x1, ucl), "UCL (+3σ)", C_CTRL, "dash"))
        if mean is not None:
            ch.series.append(_line_series(*self.ref.hline(x0, x1, mean), "Rata-rata", C_MEAN, "sysDot", 12700))
        return ch

    def _chart_sheet(self, name: str, metrics: list[dict], subtitle: str, ai: bool = False) -> None:
        ws = self.wb.create_sheet(name)
        _title(ws, f"{name} — {shiftmod.scope_label(self.scope)} · {self.prod_date:%d-%m-%Y}", subtitle)
        _header(ws, 4, ["Tool", "Metrik", "n", "Rata-rata", "σ", "Min", "Maks", "Batas bawah", "Batas atas", "Cpk",
                        "Mepet (%)", "Fail"], [16, 11, 8, 11, 9, 10, 10, 11, 11, 8, 10, 8])
        r = 4
        for m in metrics:
            st = self.stats.get((m["tool"], m["metric"]), {})
            r += 1
            _row(ws, r, [m["tool_label"], m["label"], st.get("n"), _f(st.get("mean")), _f(st.get("std")),
                         _f(st.get("min")), _f(st.get("max")), _f(st.get("lower_limit")), _f(st.get("upper_limit")),
                         _f(st.get("cpk")), _f(st.get("near_pct")), st.get("fail_count")],
                 {4: "0.000", 5: "0.000", 6: "0.000", 7: "0.000", 8: "0.000", 9: "0.000", 10: "0.00", 11: "0.0"})
        r += 2
        if ai:
            # distribusi kelas AI
            ws.cell(row=r, column=1, value="DISTRIBUSI KELAS AI").font = BOLD
            r += 1
            classes = sorted({k for m in metrics for k in
                              (self.stats.get((m["tool"], m["metric"]), {}).get("extra", {}) or {})
                              .get("classes", {}).keys()})
            if classes:
                _header(ws, r, ["Tool"] + classes)
                c0 = r
                for m in metrics:
                    r += 1
                    cls = (self.stats.get((m["tool"], m["metric"]), {}).get("extra", {}) or {}).get("classes", {})
                    _row(ws, r, [m["tool_label"]] + [cls.get(c, 0) for c in classes])
                bar = BarChart()
                bar.type = "bar"
                bar.grouping = "stacked"
                bar.overlap = 100
                bar.title = "Kelas AI per tool"
                bar.height, bar.width = 7.4, 16.5
                bar.add_data(Reference(ws, min_col=2, max_col=1 + len(classes), min_row=c0, max_row=r),
                             titles_from_data=True)
                bar.set_categories(Reference(ws, min_col=1, min_row=c0 + 1, max_row=r))
                palette = [C_OK, C_NG, "0EA5E9", "A855F7", "F97316", "64748B"]
                for i, s in enumerate(bar.series):
                    colr = palette[i % len(palette)]
                    if classes[i].upper() in ("OK", "PASS", "GOOD"):
                        colr = C_OK
                    elif classes[i].upper() in ("NG", "FAIL", "BAD"):
                        colr = C_NG
                    s.graphicalProperties.solidFill = colr
                bar.x_axis.delete = False
                bar.y_axis.delete = False
                _tidy(bar, "r")
                bar.x_axis.scaling.orientation = "maxMin"
                ws.add_chart(bar, f"N{r - len(metrics) - 1}")
            r += 2
        anchor_row = r + 1
        i = 0
        for m in metrics:
            title = (f"{m['tool_label']} · {m['label']}" if m["type"] != "edge_width" else m["tool_label"])
            ch = self._run_chart(m, f"{title} — {shiftmod.scope_label(self.scope)}")
            if ch is None:
                continue
            colpos = "A" if i % 2 == 0 else "M"
            rowpos = anchor_row + (i // 2) * 18
            ws.add_chart(ch, f"{colpos}{rowpos}")
            i += 1
        if i == 0:
            ws.cell(row=anchor_row, column=1, value="Tidak ada data nilai untuk tool di halaman ini.")

    def _xy_sheet(self) -> None:
        ws = self.wb.create_sheet("Grafik Posisi XY")
        _title(ws, f"Grafik Posisi X, Y (EDGE) — {shiftmod.scope_label(self.scope)} · {self.prod_date:%d-%m-%Y}",
               "Run chart posisi X dan Y + peta centering X vs Y (kotak merah = batas threshold)")
        mx = next(m for m in metric_list() if m["column"] == "edge_x")
        my = next(m for m in metric_list() if m["column"] == "edge_y")
        _header(ws, 4, ["Metrik", "n", "Rata-rata", "σ", "Min", "Maks", "Batas bawah", "Batas atas", "Cpk"],
                [12, 8, 11, 9, 10, 10, 11, 11, 8])
        for i, m in enumerate((mx, my), start=5):
            st = self.stats.get((m["tool"], m["metric"]), {})
            _row(ws, i, [m["label"], st.get("n"), _f(st.get("mean")), _f(st.get("std")), _f(st.get("min")),
                         _f(st.get("max")), _f(st.get("lower_limit")), _f(st.get("upper_limit")), _f(st.get("cpk"))],
                 {3: "0.000", 4: "0.000", 5: "0.000", 6: "0.000", 7: "0.000", 8: "0.000", 9: "0.00"})
        chx = self._run_chart(mx, f"EDGE Posisi X — {shiftmod.scope_label(self.scope)}")
        chy = self._run_chart(my, f"EDGE Posisi Y — {shiftmod.scope_label(self.scope)}")
        if chx:
            ws.add_chart(chx, "A9")
        if chy:
            ws.add_chart(chy, "M9")
        # Scatter X vs Y
        cx, cy = self.col_of.get("edge_x"), self.col_of.get("edge_y")
        if cx and cy and self.shift_rows and self.df["edge_x"].notna().any():
            sc = ScatterChart()
            sc.title = "Peta centering EDGE X vs Y"
            sc.style = 2
            sc.height, sc.width = 10, 16.5
            sc.x_axis.title = "Posisi X (px)"
            sc.y_axis.title = "Posisi Y (px)"
            sc.x_axis.delete = False
            sc.y_axis.delete = False
            _tidy(sc, "r")
            sx = self.stats.get(("EDGE", "x"), {})
            sy = self.stats.get(("EDGE", "y"), {})
            xlo, xhi = _f(sx.get("lower_limit")), _f(sx.get("upper_limit"))
            ylo, yhi = _f(sy.get("lower_limit")), _f(sy.get("upper_limit"))
            xr = _axis_range([float(self.df["edge_x"].min()), float(self.df["edge_x"].max()), xlo, xhi])
            yr = _axis_range([float(self.df["edge_y"].min()), float(self.df["edge_y"].max()), ylo, yhi])
            if xr:
                sc.x_axis.scaling.min, sc.x_axis.scaling.max = xr
            if yr:
                sc.y_axis.scaling.min, sc.y_axis.scaling.max = yr
            for sh, color in ((1, C_S1), (2, C_S2)):
                if sh not in self.shift_rows:
                    continue
                r0, r1 = self.shift_rows[sh]
                sc.series.append(_marker_series(Reference(self.data_ws, min_col=cy, min_row=r0, max_row=r1),
                                                Reference(self.data_ws, min_col=cx, min_row=r0, max_row=r1),
                                                f"Shift {sh}", color, 3))
            if None not in (xlo, xhi, ylo, yhi):
                yref, xref = self.ref.polyline([(xlo, ylo), (xhi, ylo), (xhi, yhi), (xlo, yhi), (xlo, ylo)])
                sc.series.append(_line_series(yref, xref, "Batas threshold", C_LIMIT))
            ws.add_chart(sc, "A28")
        # Rata-rata per jig
        if self.df["jig_no"].notna().any():
            g = self.df.groupby("jig_no")[["edge_x", "edge_y"]].agg(["mean", "count"])
            r0 = 28
            ws.cell(row=r0 - 1, column=13, value="RATA-RATA PER JIG (R5)").font = BOLD
            for j, h in enumerate(["Jig", "Part", "Rata-rata X", "Rata-rata Y", "Δ X", "Δ Y"]):
                c = ws.cell(row=r0, column=13 + j, value=h)
                c.fill = HEAD_FILL
                c.font = HEAD_FONT
                c.border = BORDER
            mxv = float(self.df["edge_x"].mean())
            myv = float(self.df["edge_y"].mean())
            rr = r0
            for jig, row in g.iterrows():
                rr += 1
                vals = [int(jig), int(row[("edge_x", "count")]), _f(row[("edge_x", "mean")]),
                        _f(row[("edge_y", "mean")]),
                        (_f(row[("edge_x", "mean")]) or mxv) - mxv, (_f(row[("edge_y", "mean")]) or myv) - myv]
                for j, v in enumerate(vals):
                    c = ws.cell(row=rr, column=13 + j, value=v)
                    c.border = BORDER
                    if j >= 2:
                        c.number_format = "0.000" if j < 4 else "+0.000;-0.000"
            bar = BarChart()
            bar.type = "col"
            bar.title = "Selisih rata-rata EDGE per jig"
            bar.height, bar.width = 7.4, 16.5
            bar.add_data(Reference(ws, min_col=17, max_col=18, min_row=r0, max_row=rr), titles_from_data=True)
            bar.set_categories(Reference(ws, min_col=13, min_row=r0 + 1, max_row=rr))
            bar.series[0].graphicalProperties.solidFill = C_S1
            bar.series[1].graphicalProperties.solidFill = "0EA5E9"
            bar.x_axis.delete = False
            bar.y_axis.delete = False
            _tidy(bar, "t")
            ws.add_chart(bar, f"M{rr + 2}")
            for col in "MNOPQR":
                ws.column_dimensions[col].width = 12

    def _findings_sheet(self) -> None:
        ws = self.wb.create_sheet("Temuan")
        _title(ws, f"Temuan auto analysis (R1–R9) — {shiftmod.scope_label(self.scope)} · {self.prod_date:%d-%m-%Y}",
               "Severity: critical = prioritas tinggi · warning = perlu dicek · Dugaan penyebab adalah usulan awal "
               "dan divalidasi saat review")
        scopes = ["shift1", "shift2", "day"] if self.scope == "day" else [self.scope]
        _header(ws, 4, ["Scope", "Severity", "Kode", "Aturan", "Tool", "Judul", "Detail", "Dugaan penyebab",
                        "Waktu"], [12, 10, 7, 20, 14, 34, 80, 34, 18])
        r = 4
        for s in scopes:
            for f in (self.runs.get(s) or {}).get("findings", []):
                r += 1
                _row(ws, r, [shiftmod.scope_label(s), f["severity"].upper(), f["rule_code"], f["rule_name"],
                             f.get("tool_code") or "-", f["title"], f["message"], f["suspected_cause"],
                             f.get("occurred_at")], fill=SEV_FILL.get(f["severity"]))
                ws.cell(row=r, column=7).alignment = Alignment(wrap_text=True, vertical="top")
        if r == 4:
            ws.cell(row=5, column=1, value="Tidak ada temuan — semua aturan dalam batas normal.")
        ws.freeze_panes = "A5"


def export_report(conn, prod_date: date, scope: str, model: str, fmt: str, out: Path) -> dict:
    b = ReportBuilder(conn, prod_date, scope, model)
    info = b.build_csv(out) if fmt == "csv" else b.build_xlsx(out)
    return {"path": str(out), "size": out.stat().st_size, "parts": info["parts"], "format": fmt, "scope": scope,
            "prod_date": prod_date.isoformat(), "model": model}
