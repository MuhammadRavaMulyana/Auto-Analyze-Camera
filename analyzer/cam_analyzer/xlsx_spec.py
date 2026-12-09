"""Render workbook Excel dari spec JSON (dibuat Laravel: isi + analisa sudah jadi, di sini hanya menggambar).

Spec:
{
  "styles": {"nama": {"bold": true, "size": 11, "color": "FFFFFF", "fill": "1F2937", "align": "center",
                      "valign": "center", "wrap": true, "border": true, "italic": false}},
  "sheets": [{"title": "Tracking", "widths": [6, 12, ...], "freeze": "A3",
              "heights": {"5": 60}, "cells": [[row, col, value, "style"], ...],
              "merges": [[r1, c1, r2, c2], ...]}]
}

Cepat untuk ribuan baris: style dibuat sekali lalu disalin (StyleArray), merge ditambahkan langsung
(openpyxl.merge_cells memeriksa tumpang tindih ke semua merge lain -> O(n^2), sangat lambat).
"""
from __future__ import annotations

import json
from copy import copy
from pathlib import Path


def cache_formula_results(out, sheets):
    from tempfile import TemporaryDirectory
    from xml.etree import ElementTree as ET
    from zipfile import ZipFile

    if not sheets:
        return
    namespace = "{http://schemas.openxmlformats.org/spreadsheetml/2006/main}"
    with TemporaryDirectory(dir=out.parent) as temp:
        cached = Path(temp) / out.name
        with ZipFile(out) as source, ZipFile(cached, "w") as target:
            for entry in source.infolist():
                payload = source.read(entry)
                if entry.filename in sheets:
                    root = ET.fromstring(payload)
                    for cell in root.iter(namespace + "c"):
                        address = cell.get("r")
                        if address in sheets[entry.filename]:
                            result = sheets[entry.filename][address]
                            cell.set("t", "str" if isinstance(result, str) else "n")
                            cell.find(namespace + "v").text = str(result)
                    payload = ET.tostring(root, encoding="utf-8")
                target.writestr(entry, payload)
        cached.replace(out)


def scatter_chart(data, item):
    from openpyxl.chart import Reference, ScatterChart, Series
    from openpyxl.chart.axis import ChartLines
    from openpyxl.chart.data_source import NumData, NumVal
    from openpyxl.chart.shapes import GraphicalProperties

    chart = ScatterChart(scatterStyle="lineMarker", varyColors=False)
    chart.visible_cells_only = False
    chart.x_axis.numFmt = "hh:mm"
    chart.y_axis.title = item["unit"]
    chart.x_axis.tickLblPos = "low"
    chart.y_axis.tickLblPos = "low"
    chart.x_axis.majorGridlines = None
    chart.y_axis.majorGridlines = ChartLines(spPr=GraphicalProperties())
    chart.y_axis.majorGridlines.spPr.line.solidFill = "D9E2EC"
    for source in item["scatter"]:
        last_row = source["lastRow"]
        x_values = Reference(data, min_col=source["x"], min_row=2, max_row=last_row)
        y_values = Reference(data, min_col=source["y"], min_row=2, max_row=last_row)
        series = Series(y_values, x_values, title=source["title"])
        series.smooth = False
        color = "D53032" if source.get("limit") else "17365D" if source["line"] else "9DC5F1"
        series.marker.symbol = "none" if source.get("limit") else "circle"
        series.marker.size = 5 if source["line"] else 3
        series.marker.graphicalProperties.solidFill = color
        series.marker.graphicalProperties.line.noFill = True
        if source["line"]:
            series.graphicalProperties.line.solidFill = color
        else:
            series.graphicalProperties.line.noFill = True
        for col, axis in ((source["x"], series.xVal), (source["y"], series.yVal)):
            points = [NumVal(idx=i, v=data.cell(row, col).value)
                      for i, row in enumerate(range(2, last_row + 1))]
            axis.numRef.numCache = NumData(ptCount=len(points), pt=points)
        chart.series.append(series)
    chart.legend = None
    return chart


def render(spec: dict, out: Path) -> dict:
    from openpyxl import Workbook
    from openpyxl.chart import LineChart, Reference
    from openpyxl.chart.data_source import AxDataSource, NumData, NumVal, StrData, StrRef, StrVal
    from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
    from openpyxl.utils import get_column_letter
    from openpyxl.worksheet.cell_range import CellRange

    wb = Workbook()
    proto_ws = wb.active
    proto_ws.title = "_proto"
    thin = Side(style="thin", color="9CA3AF")
    border = Border(left=thin, right=thin, top=thin, bottom=thin)

    # 1 sel prototipe per style -> StyleArray disalin ke sel lain (jauh lebih cepat dari set font/fill per sel)
    protos = {}
    for i, (name, st) in enumerate((spec.get("styles") or {}).items(), start=1):
        c = proto_ws.cell(row=i, column=1)
        c.font = Font(bold=bool(st.get("bold")), italic=bool(st.get("italic")), size=st.get("size", 10),
                      color=st.get("color"))
        if st.get("fill"):
            c.fill = PatternFill("solid", fgColor=st["fill"])
        c.alignment = Alignment(horizontal=st.get("align", "left"), vertical=st.get("valign", "center"),
                                wrap_text=bool(st.get("wrap")))
        if st.get("border"):
            c.border = border
        if st.get("numfmt"):
            c.number_format = st["numfmt"]
        protos[name] = c._style

    total_cells = 0
    cached_sheets = {}
    for index, sh in enumerate(spec.get("sheets") or [], start=1):
        ws = wb.create_sheet(title=str(sh.get("title", "Sheet"))[:31])
        for j, w in enumerate(sh.get("widths") or [], start=1):
            if w:
                ws.column_dimensions[get_column_letter(j)].width = w
        for r, h in (sh.get("heights") or {}).items():
            ws.row_dimensions[int(r)].height = h
        for cell in sh.get("cells") or []:
            r, col, val = int(cell[0]), int(cell[1]), cell[2]
            c = ws.cell(row=r, column=col, value=val)
            st = cell[3] if len(cell) > 3 else None
            if sh.get("literalStrings") and isinstance(val, str):
                c.data_type = "s"
            if st and st in protos:
                c._style = copy(protos[st])
            total_cells += 1
        merged = ws.merged_cells
        for m in sh.get("merges") or []:
            r1, c1, r2, c2 = (int(x) for x in m)
            if r1 == r2 and c1 == c2:
                continue
            merged.ranges.add(CellRange(min_row=r1, min_col=c1, max_row=r2, max_col=c2))
        if sh.get("freeze"):
            ws.freeze_panes = sh["freeze"]
        for row, col, formula, *result in sh.get("formulas", []):
            cell = ws.cell(row=row, column=col, value=formula)
            if result:
                cached_sheets.setdefault(f"xl/worksheets/sheet{index}.xml", {})[cell.coordinate] = result[0]
        if sh.get("hidden"):
            ws.sheet_state = "hidden"
        if sh.get("hideGrid"):
            ws.sheet_view.showGridLines = False
        if sh.get("landscape"):
            ws.page_setup.orientation = "landscape"
            ws.page_setup.fitToWidth = 1
    for sh in spec.get("sheets") or []:
        if not sh.get("charts"):
            continue
        ws = wb[sh["title"]]
        for i, item in enumerate(sh["charts"]):
            data = wb[item.get("sheet", "Data")]
            anchor = item.get("anchor") or f"{'A' if i % 2 == 0 else 'M'}{sh.get('chartStart', 1) + (i // 2) * 19}"
            if "scatter" in item:
                chart = scatter_chart(data, item)
                chart.width = 20
                chart.height = 9
                ws.add_chart(chart, anchor)
                continue
            last_row = item.get("lastRow", data.max_row)
            if last_row < 2:
                continue
            chart = LineChart()
            chart.title = item["title"]
            chart.display_blanks = "gap"
            columns = item["columns"] if "columns" in item else [item["column"]]
            if len(columns) == 1:
                chart.legend = None
            chart.width = 21
            chart.height = 9
            chart.x_axis.title = "Waktu kamera"
            category_column = item.get("categoryColumn", 1)
            categories = Reference(data, min_col=category_column, min_row=2, max_row=last_row)
            for column in columns:
                chart.add_data(Reference(data, min_col=column, min_row=1, max_row=last_row), titles_from_data=True)
            if "lastRow" in item:
                chart.visible_cells_only = False
                labels = [StrVal(idx=i, v=str(data.cell(row, category_column).value))
                          for i, row in enumerate(range(2, last_row + 1))]
                for column, series in zip(columns, chart.series):
                    points = [NumVal(idx=i, v=data.cell(row, column).value)
                              for i, row in enumerate(range(2, last_row + 1))]
                    series.cat = AxDataSource(strRef=StrRef(f=str(categories),
                        strCache=StrData(ptCount=len(labels), pt=labels)))
                    series.val.numRef.numCache = NumData(ptCount=len(points), pt=points)
            else:
                chart.set_categories(categories)
            chart.x_axis.tickLblSkip = max(1, (last_row - 1) // 8)
            ws.add_chart(chart, anchor)
    wb.remove(proto_ws)
    if not wb.worksheets:
        wb.create_sheet("Kosong")
    out.parent.mkdir(parents=True, exist_ok=True)
    wb.save(out)
    cache_formula_results(out, cached_sheets)
    return {"path": str(out), "sheets": len(wb.worksheets), "cells": total_cells, "size": out.stat().st_size}


def render_file(spec_path: Path, out: Path) -> dict:
    with open(spec_path, encoding="utf-8") as fh:
        spec = json.load(fh)
    return render(spec, out)
