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


def render(spec: dict, out: Path) -> dict:
    from openpyxl import Workbook
    from openpyxl.chart import LineChart, Reference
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
    for sh in spec.get("sheets") or []:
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
        if sh.get("landscape"):
            ws.page_setup.orientation = "landscape"
            ws.page_setup.fitToWidth = 1
    for sh in spec.get("sheets") or []:
        if not sh.get("charts"):
            continue
        data = wb["Data"]
        ws = wb[sh["title"]]
        for i, item in enumerate(sh["charts"]):
            chart = LineChart()
            chart.title = item["title"]
            chart.display_blanks = "gap"
            chart.legend = None
            chart.width = 21
            chart.height = 9
            chart.x_axis.title = "Waktu kamera"
            chart.add_data(Reference(data, min_col=item["column"], min_row=1, max_row=data.max_row), titles_from_data=True)
            chart.set_categories(Reference(data, min_col=1, min_row=2, max_row=data.max_row))
            chart.x_axis.tickLblSkip = max(1, (data.max_row - 1) // 8)
            ws.add_chart(chart, f"{'A' if i % 2 == 0 else 'M'}{1 + (i // 2) * 19}")
    wb.remove(proto_ws)
    if not wb.worksheets:
        wb.create_sheet("Kosong")
    out.parent.mkdir(parents=True, exist_ok=True)
    wb.save(out)
    return {"path": str(out), "sheets": len(wb.worksheets), "cells": total_cells, "size": out.stat().st_size}


def render_file(spec_path: Path, out: Path) -> dict:
    with open(spec_path, encoding="utf-8") as fh:
        spec = json.load(fh)
    return render(spec, out)
