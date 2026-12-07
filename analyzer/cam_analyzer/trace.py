"""Tracing log mesin Comp Assy Line 1 (5 pos x 4 log mesin).

Standar (analyzer/config/stations.json):
  kode = pos (Weight 1=10, Weight 2=20, Camera BT=30, PRV=40, Empty Weight=50) + nomor log (0..3)
  log 0 Barcode (QR_READ) | log 1 Request | log 2 Completed (file "Complete") | log 3 Proses (WEIGHT1, Tightening, ...)

Untuk setiap file yang diupload engine ini:
  1. membaca tabel log mesin (CSV / TXT / XLSX / XLSM; baris judul + header "DATA No, DATE, TIME, ...")
  2. menentukan pos & log secara berlapis, tanpa menebak:
       nama file standar -> struktur folder -> tanda khas isi file -> cocok dengan data yang sudah ada
       -> bila tetap ragu: status "butuh_pos" (user memilih pos di web)
  3. membaca serial / tanggal QR / DC code per baris (termasuk format khusus, mis. Tightening:
     DM01200 = tahun, DM01201 = bulan-tanggal, DM01202 = serial)
  4. menulis salinan file standar: nama {POS}_MC{log}_{B|R|P|C}_{yymmdd} + kolom "kode" di paling kanan
  5. menyimpan event per serial ke tabel trace_events (duplikat otomatis dilewati)
"""
from __future__ import annotations

import csv
import hashlib
import io
import json
import re
import time
from collections import defaultdict
from dataclasses import dataclass, field
from datetime import date, datetime, timedelta
from functools import lru_cache
from pathlib import Path

from . import emit
from . import shift as shiftmod
from .config import CONFIG_DIR, PROJECT_DIR
from .db import execute, query_all, query_one

STORAGE = PROJECT_DIR / "storage" / "app" / "private"
STD_DIR = "trace/standar"
MAX_SAMPLE = 300
FP_WINDOW_S = 60          # selisih waktu maksimum untuk "cocok data" antar log dalam 1 pos
RELINK_WINDOW_S = 900     # cari pasangan tanggal QR untuk log tanpa kolom mmdd


# ----------------------------------------------------------------------------- konfigurasi
@lru_cache(maxsize=1)
def cfg() -> dict:
    return json.loads((CONFIG_DIR / "stations.json").read_text(encoding="utf-8"))


def norm(s) -> str:
    return re.sub(r"[^A-Z0-9]", "", str(s or "").upper())


def lnorm(s) -> str:
    return re.sub(r"[^a-z0-9]", "", str(s or "").lower())


def positions() -> list[dict]:
    return sorted(cfg()["positions"], key=lambda p: p["order"])


def pos(key: str) -> dict:
    for p in positions():
        if p["key"] == key:
            return p
    raise KeyError(key)


def code_of(pos_key: str, log_no: int) -> int:
    return int(pos(pos_key)["base"]) + int(log_no)


def log_info(no: int) -> dict:
    return next(l for l in cfg()["logs"] if l["no"] == no)


@lru_cache(maxsize=1)
def type_table() -> list[tuple[str, int]]:
    """(judul ternormalisasi, nomor log) — terpanjang dulu agar 'WEIGHT1' tidak kalah oleh prefix lain."""
    out = []
    for l in cfg()["logs"]:
        for t in l["titles"]:
            out.append((norm(t), int(l["no"])))
    return sorted(set(out), key=lambda x: -len(x[0]))


@lru_cache(maxsize=1)
def col_aliases() -> dict[str, str]:
    """Nama kolom mentah (alamat PLC) -> peran kolom, mis. D08082 -> serial (stations.json)."""
    return {norm(k): v for k, v in (cfg().get("column_aliases") or {}).items() if not k.startswith("_")}


@lru_cache(maxsize=1)
def log3_owner() -> dict[str, str]:
    return {norm(p["log3_title"]): p["key"] for p in positions() if p.get("log3_title")}


# ----------------------------------------------------------------------------- baca tabel log
@dataclass
class LogTable:
    title: str
    header: list[str]
    rows: list[list[str]]
    header_index: int
    fmt: str                      # text | xlsx
    delimiter: str = ","
    encoding: str = "utf-8"
    lines: list[str] | None = None


class NotMachineLog(Exception):
    pass


def _decode(raw: bytes) -> tuple[str, str]:
    for enc in ("utf-8-sig", "cp1252"):
        try:
            return raw.decode(enc), enc
        except UnicodeDecodeError:
            continue
    return raw.decode("latin-1", errors="replace"), "latin-1"


def _cells(line: str, delim: str) -> list[str]:
    try:
        return [c.strip().strip('"').strip() for c in next(csv.reader([line], delimiter=delim))]
    except (csv.Error, StopIteration):
        return [line.strip()]


def _is_header(cells: list[str]) -> bool:
    n = {norm(c) for c in cells}
    return "DATANO" in n or ("DATE" in n and "TIME" in n and "INTERVAL" in n)


def _synth_header(lines: list[str], delim: str) -> tuple[int, str, list[str]] | None:
    """File log tanpa baris header (mis. Empty Weight log0 lama): judul lalu langsung baris data.

    Hanya diterima bila judulnya memang judul log mesin yang dikenal (QR_Read / REQUEST / ...)
    dan baris-barisnya berbentuk "nomor, tanggal, jam, interval, ..." supaya file lain tidak ikut
    terbaca sebagai log mesin. Nama kolom dikosongkan: isinya dikenali dari pola data (parse_rows).
    """
    ti = next((i for i, ln in enumerate(lines[:5]) if ln.strip()), None)
    if ti is None:
        return None
    title = " ".join(c for c in _cells(lines[ti], delim) if c)
    if not title or not any(norm(title).startswith(t) for t, _ in type_table()):
        return None
    data = [_cells(ln, delim) for ln in lines[ti + 1:ti + 21] if ln.strip()]
    ok = [r for r in data if len(r) >= 6 and re.fullmatch(r"\d+", r[0].strip() or "x") and _scan(r[1], r[2]) is not None]
    if len(ok) < 3 or len(ok) < 0.8 * len(data):
        return None
    width = max(len(r) for r in data)
    return ti, title, ["DATA No", "DATE", "TIME", "INTERVAL"] + [""] * max(0, width - 4)


def read_table(path: Path) -> LogTable:
    ext = path.suffix.lower()
    if ext in (".xlsx", ".xlsm"):
        from openpyxl import load_workbook

        wb = load_workbook(path, read_only=True, data_only=True)
        ws = wb.worksheets[0]
        raw_rows = []
        for r in ws.iter_rows(values_only=True):
            raw_rows.append(["" if v is None else (v.strftime("%Y/%m/%d") if isinstance(v, datetime) and
                                                   v.hour == v.minute == v.second == 0 else
                                                   v.strftime("%H:%M:%S") if hasattr(v, "hour") and not isinstance(v, datetime)
                                                   else v.strftime("%Y/%m/%d %H:%M:%S") if isinstance(v, datetime)
                                                   else (str(int(v)) if isinstance(v, float) and v.is_integer() else str(v)).strip())
                             for v in r])
        wb.close()
        hi = next((i for i, r in enumerate(raw_rows[:20]) if _is_header(r)), None)
        if hi is None:
            raise NotMachineLog("header DATA No / DATE / TIME tidak ditemukan")
        title = next((" ".join(c for c in raw_rows[i] if c) for i in range(hi - 1, -1, -1) if any(raw_rows[i])), "")
        rows = [r for r in raw_rows[hi + 1:] if any(c for c in r)]
        return LogTable(title=title, header=raw_rows[hi], rows=rows, header_index=hi, fmt="xlsx")
    if ext == ".xls":
        raise NotMachineLog("format .xls lama belum didukung — simpan ulang sebagai .xlsx / .csv")

    text, enc = _decode(path.read_bytes())
    lines = text.splitlines()
    delim = ","
    hi = None
    for i, ln in enumerate(lines[:20]):
        for d in (",", ";", "\t"):
            if d in ln and _is_header(_cells(ln, d)):
                hi, delim = i, d
                break
        if hi is not None:
            break
    if hi is None:
        for d in (",", ";", "	"):
            syn = _synth_header(lines, d)
            if syn:
                ti, title, header = syn
                rows = [_cells(ln, d) for ln in lines[ti + 1:] if ln.strip()]
                return LogTable(title=title, header=header, rows=rows, header_index=ti, fmt="text",
                                delimiter=d, encoding=enc, lines=lines)
        raise NotMachineLog("header DATA No / DATE / TIME tidak ditemukan")
    title = ""
    for i in range(hi - 1, -1, -1):
        if lines[i].strip():
            title = " ".join(c for c in _cells(lines[i], delim) if c)
            break
    rows = [_cells(ln, delim) for ln in lines[hi + 1:] if ln.strip()]
    return LogTable(title=title, header=_cells(lines[hi], delim), rows=rows, header_index=hi, fmt="text",
                    delimiter=delim, encoding=enc, lines=lines)


# ----------------------------------------------------------------------------- deteksi pos & log
@dataclass
class Detection:
    kind: str = "log_mesin"           # log_mesin | diabaikan | tidak_dikenal | kamera_ai
    pos_key: str | None = None
    log_no: int | None = None
    method: str | None = None
    note: str = ""
    date_token: str | None = None     # yymmdd dari nama file
    time_token: str | None = None     # hhmmss dari nama file (bila ada)
    title_type: str | None = None
    warnings: list = field(default_factory=list)
    candidates: list = field(default_factory=list)


STD_RE = re.compile(r"^(W1|W2|CBT|PRV|EW)_MC([0-3])_([BRPC])_(\d{6})(?:_(\d{6}))?(?:-\d+)?$", re.I)


def ignored_reason(rel_path: str, name: str) -> str | None:
    segs = [lnorm(s) for s in re.split(r"[\\/]", rel_path or "")[:-1]]
    for rule in cfg().get("ignored_folders", []):
        if any(k in s for s in segs for k in rule["keywords"]):
            return rule["reason"]
    for rule in cfg().get("ignored_file_patterns", []):
        if re.search(rule["regex"], name, re.I):
            return rule["reason"]
    return None


def path_hint(rel_path: str) -> tuple[str | None, int | None, str]:
    """Pos & log dari nama folder (folder terdalam yang cocok menang)."""
    segs = re.split(r"[\\/]", rel_path or "")[:-1]
    pos_key, log_no, where = None, None, []
    for seg in segs:
        s = lnorm(seg)
        m = re.fullmatch(r"log([0-3])", s)
        if m:
            log_no = int(m.group(1))
            where.append(seg)
            continue
        for p in positions():
            if any(k in s for k in p["keywords"]):
                pos_key = p["key"]
                where.append(seg)
                break
    return pos_key, log_no, "/".join(where)


def name_pos_hint(name: str) -> str | None:
    """Pos dari nama file (mis. W1_log0_..., "Weight 1 - log0.csv", CAMERA_BOLT_THROUGH...).

    Dipakai hanya bila folder tidak memberi pos, supaya file hasil drag & drop tanpa
    folder pos masih bisa dikenali selama namanya menyebut posnya.
    """
    s = lnorm(Path(name).stem)
    for p in positions():
        if any(k in s for k in p["keywords"]):
            return p["key"]
    if re.search(r"(^|[^a-z0-9])(w1|w2|cbt|prv|ew)([^a-z0-9]|$)", str(Path(name).stem).lower()):
        return re.search(r"(^|[^a-z0-9])(w1|w2|cbt|prv|ew)([^a-z0-9]|$)", str(Path(name).stem).lower()).group(2).upper()
    return None


def name_type(name: str) -> tuple[str | None, int | None, str | None, str | None]:
    """Jenis log dari nama file asli mesin: log005_QR_READ_261124 -> (QRREAD, 0, '261124', None)."""
    stem = Path(name).stem
    m = re.match(r"(?i)^log\d+_(.+)$", stem)
    rest = norm(m.group(1) if m else stem)
    for t, no in type_table():
        if rest.startswith(t):
            digits = re.sub(r"\D", "", rest[len(t):])
            d = digits[:6] if len(digits) >= 6 else None
            tm = digits[6:12] if len(digits) >= 12 else None
            return t, no, d, tm
    return None, None, None, None


def detect(table: LogTable, name: str, rel_path: str) -> Detection:
    det = Detection()
    # 1) nama file sudah standar
    sm = STD_RE.match(Path(name).stem)
    if sm:
        det.pos_key, det.log_no = sm.group(1).upper(), int(sm.group(2))
        det.date_token, det.time_token = sm.group(4), sm.group(5)
        det.method, det.note = "nama standar", f"nama file sudah standar ({Path(name).stem})"
        det.title_type = norm(table.title) or None
        return det

    # 2) tanda khas isi file + nama file
    t_title = norm(table.title)
    title_log = next((no for t, no in type_table() if t_title.startswith(t)), None) if t_title else None
    n_type, n_log, d_tok, t_tok = name_type(name)
    det.date_token, det.time_token = d_tok, t_tok
    det.title_type = (next((t for t, _ in type_table() if t_title.startswith(t)), None) if t_title else None) or n_type
    content_log = title_log if title_log is not None else n_log
    if title_log is not None and n_log is not None and title_log != n_log:
        det.warnings.append(f"judul di dalam file ({table.title}) dan nama file berbeda jenis — dipakai judul di dalam file")

    hdr = {norm(h) for h in table.header}
    sig_pos = None
    owner = log3_owner()
    if det.title_type in owner:
        sig_pos = owner[det.title_type]
    elif {"DM01200", "DM01201", "DM01202"} <= hdr:
        sig_pos, content_log = "PRV", 3
    elif det.title_type == "COMPLETE" and "DM20814" in hdr:
        sig_pos = "W2"
    elif "TIMBAGNAN" in hdr:
        sig_pos, content_log = "W2", 3

    # 3) struktur folder
    p_pos, p_log, where = path_hint(rel_path)

    det.log_no = content_log if content_log is not None else p_log
    if content_log is not None and p_log is not None and content_log != p_log:
        det.warnings.append(f"file jenis log {content_log} berada di folder log{p_log} — dipakai jenis dari isi file")

    if sig_pos and p_pos and sig_pos != p_pos:
        det.warnings.append(f"isi file khas {pos(sig_pos)['name']} tetapi berada di folder {pos(p_pos)['name']} "
                            f"— dipakai {pos(sig_pos)['name']} (isi file)")
    if sig_pos:
        det.pos_key, det.method = sig_pos, "isi file"
        det.note = f"isi file khas {pos(sig_pos)['name']} ({table.title or det.title_type})"
    elif p_pos:
        det.pos_key, det.method = p_pos, "folder"
        det.note = f"dari folder {where}"
    else:
        n_pos = name_pos_hint(name)
        if n_pos:
            det.pos_key, det.method = n_pos, "nama file"
            det.note = f"nama file menyebut {pos(n_pos)['name']}"
    if det.log_no is None:
        det.kind = "tidak_dikenal"
        det.note = "jenis log (QR_READ / Request / Complete / log3) tidak dikenali dari judul maupun nama file"
    return det


# ----------------------------------------------------------------------------- baca baris -> event
@dataclass
class Parsed:
    events: list = field(default_factory=list)
    has_serial: bool = True
    rows_total: int = 0
    skipped: int = 0
    bad_clock: int = 0
    scan_from: datetime | None = None
    scan_to: datetime | None = None
    notes: list = field(default_factory=list)
    first_valid_qr: date | None = None


EXTRA_SKIP = {"DATANO", "DATE", "TIME", "INTERVAL", "YYYY", "MMDD", "SERIAL", "DCCODE"}
MEASURES = {"WEIGHT": "Berat", "TORQUE": "Torsi", "TIMBAGNAN": "Berat akhir", "TIMBANGAN": "Berat kosong"}


def _int(s) -> int | None:
    s = str(s or "").strip()
    return int(s) if re.fullmatch(r"-?\d+", s) else None


def _float(s) -> float | None:
    try:
        return float(str(s).strip())
    except (TypeError, ValueError):
        return None


def _scan(d: str, t: str) -> datetime | None:
    d, t = (d or "").strip(), (t or "").strip()
    for fmt in ("%Y/%m/%d %H:%M:%S", "%Y-%m-%d %H:%M:%S", "%m/%d/%Y %H:%M:%S", "%d/%m/%Y %H:%M:%S", "%Y/%m/%d %H:%M"):
        try:
            return datetime.strptime(f"{d} {t}", fmt)
        except ValueError:
            continue
    try:  # sel Excel bisa sudah berisi tanggal+jam
        return datetime.strptime(d, "%Y/%m/%d %H:%M:%S")
    except ValueError:
        return None


def _find_cols(r: list[str], start: int = 4) -> tuple[int, int, int] | None:
    """Kolom (tahun, bulan-tanggal, serial) dari pola isi 1 baris, untuk file tanpa nama kolom.

    Dicari tiga kolom berurutan: tahun 2015-2099, lalu mmdd yang membentuk tanggal sah, lalu angka
    serial. Lebar baris boleh berbeda-beda dalam 1 file (mesin Empty Weight menambah kolom dc_code
    di tengah file), karena itu dihitung per baris.
    """
    for i in range(start, len(r) - 2):
        y, md = _int(r[i]), _int(r[i + 1])
        if y is None or md is None or not (2015 <= y <= 2099):
            continue
        try:
            date(y, md // 100, md % 100)
        except ValueError:
            continue
        if re.fullmatch(r"\d{1,6}", (r[i + 2] or "").strip()):
            return i, i + 1, i + 2
    return None


def parse_rows(table: LogTable) -> Parsed:
    out = Parsed()
    idx = {}
    for i, h in enumerate(table.header):
        idx.setdefault(norm(h), i)
    special_dm = {"DM01200", "DM01201", "DM01202"} <= set(idx)
    alias = col_aliases()
    role = {}
    for i, h in enumerate(table.header):
        if norm(h) in alias:
            role.setdefault(alias[norm(h)], i)
    c_serial = idx.get("SERIAL", idx.get("DM01202") if special_dm else role.get("serial"))
    c_yyyy = idx.get("YYYY", idx.get("DM01200") if special_dm else role.get("yyyy"))
    c_mmdd = idx.get("MMDD", idx.get("DM01201") if special_dm else role.get("mmdd"))
    c_dc = idx.get("DCCODE", role.get("dc_code"))
    c_date, c_time = idx.get("DATE"), idx.get("TIME")
    measure = next(((idx[k], lbl) for k, lbl in MEASURES.items() if k in idx), None)
    if special_dm and "SERIAL" not in idx:
        out.notes.append("format khusus dikenali: DM01200 = tahun, DM01201 = bulan-tanggal, DM01202 = serial")
    if role and "SERIAL" not in idx:
        out.notes.append("nama kolom mentah dikenali: "
                         + ", ".join(f"{h.strip()} = {alias[norm(h)]}" for h in table.header if norm(h) in alias))
    used = {c for c in (c_serial, c_yyyy, c_mmdd, c_dc) if c is not None}
    extra_cols = [(h, i) for i, h in enumerate(table.header)
                  if norm(h) and norm(h) not in EXTRA_SKIP and i not in used
                  and (measure is None or i != measure[0])]

    # file tanpa nama kolom sama sekali: kolom tahun/bulan-tanggal/serial dikenali dari pola isi baris
    named = [h for h in table.header if norm(h) and norm(h) not in {"DATANO", "DATE", "TIME", "INTERVAL"}]
    sample = [r for r in table.rows[:50] if any(c.strip() for c in r)]
    infer = (c_serial is None and not named and len(sample) >= 5
             and sum(_find_cols(r) is not None for r in sample) >= 0.5 * len(sample))
    if infer:
        out.notes.append("file tidak punya baris nama kolom - kolom tahun, bulan-tanggal, serial "
                         "(dan dc_code bila ada) dikenali dari pola isi baris")
    out.has_serial = c_serial is not None or infer
    get = lambda r, c: r[c] if c is not None and c < len(r) else ""  # noqa: E731

    for n, r in enumerate(table.rows, start=table.header_index + 2):
        out.rows_total += 1
        ts = _scan(get(r, c_date), get(r, c_time))
        if ts is None:
            out.skipped += 1
            continue
        clock_ok = ts.year >= 2015
        if not clock_ok:
            out.bad_clock += 1
        else:
            out.scan_from = ts if out.scan_from is None or ts < out.scan_from else out.scan_from
            out.scan_to = ts if out.scan_to is None or ts > out.scan_to else out.scan_to
        if not out.has_serial:
            continue
        cs, cy, cm, cd = c_serial, c_yyyy, c_mmdd, c_dc
        if infer:
            found = _find_cols(r)
            if found is None:
                out.skipped += 1
                continue
            cy, cm, cs = found
            cd = cy - 1 if cy > 4 else None
        raw_serial = get(r, cs).strip()
        if not re.fullmatch(r"\d{1,6}", raw_serial):
            out.skipped += 1
            continue
        serial = raw_serial.zfill(4)
        part_date, source = None, "qr"
        y, md = _int(get(r, cy)), _int(get(r, cm))
        if y and md is not None and 2015 <= y <= 2099:
            try:
                part_date = date(y, md // 100, md % 100)
            except ValueError:
                part_date = None
        if part_date is None:
            if cy is not None or cm is not None:
                # kolom tanggal QR ada tapi isinya rusak
                pass
            if clock_ok:
                part_date, source = ts.date(), "scan"
            else:
                out.skipped += 1
                continue
        elif out.first_valid_qr is None:
            out.first_valid_qr = part_date
        dc = _int(get(r, cd))
        prod_date, sh = (shiftmod.assign_one(ts) if clock_ok else (None, None))
        mval = _float(get(r, measure[0])) if measure else None
        extra = {h.strip(): get(r, i).strip() for h, i in extra_cols if get(r, i).strip()}
        out.events.append({
            "serial": serial, "part_date": part_date, "dc_code": dc if (dc is not None and 0 <= dc <= 65535) else None,
            "scanned_at": ts, "clock_ok": int(clock_ok), "date_source": source,
            "prod_date": prod_date, "shift": sh, "row_no": n,
            "measure_value": mval, "measure_label": measure[1] if measure else None,
            "extra": json.dumps(extra, ensure_ascii=False) if extra else None,
        })
    return out


def _num(v) -> float | None:
    v = str(v if v is not None else "").strip()
    try:
        return float(v) if v else None
    except ValueError:
        return None


def apply_screening(code: int, events: list[dict]) -> int:
    """Screening OK/NG (stations.json -> screening): nilai ukur dibanding UPPER/LOWER di baris yang sama.
    Mengisi measure_value/label, limit_upper/lower, judgement. Mengembalikan jumlah baris NG."""
    rule = (cfg().get("screening") or {}).get(str(code))
    ng = 0
    for e in events:
        e.setdefault("limit_upper", None)
        e.setdefault("limit_lower", None)
        e.setdefault("judgement", None)
        if not rule:
            continue
        x = json.loads(e["extra"]) if e.get("extra") else {}
        up, lo = _num(x.get(rule["upper"])), _num(x.get(rule["lower"]))
        val = _num(x.get(rule["value"]))
        if val is None:
            val = e.get("measure_value")
        if up is None or lo is None or val is None or up <= lo:
            continue
        e.update(measure_value=val, measure_label=rule["label"], limit_upper=up, limit_lower=lo,
                 judgement="NG" if (val > up or val < lo) else "OK")
        ng += e["judgement"] == "NG"
    return ng


# ----------------------------------------------------------------------------- cocok data (fingerprint)
def fingerprint(conn, log_no: int, events: list[dict], exclude_file: int | None = None) -> tuple[str | None, float, list]:
    sample = [e for e in events if e["clock_ok"]][:MAX_SAMPLE]
    if len(sample) < 5:
        return None, 0.0, []
    serials = sorted({e["serial"] for e in sample})
    dmin = min(e["part_date"] for e in sample) - timedelta(days=1)
    dmax = max(e["part_date"] for e in sample) + timedelta(days=1)
    rows = query_all(
        conn,
        f"SELECT e.serial, e.part_date, e.scanned_at, s.pos_key FROM trace_events e "
        f"JOIN trace_stations s ON s.code = e.station_code "
        f"WHERE e.part_date BETWEEN %s AND %s AND e.clock_ok = 1 AND e.serial IN ({','.join(['%s'] * len(serials))})"
        + (" AND e.file_id <> %s" if exclude_file else ""),
        (dmin, dmax, *serials) + ((exclude_file,) if exclude_file else ()))
    by = defaultdict(list)
    for r in rows:
        by[(r["serial"], r["part_date"])].append((r["scanned_at"], r["pos_key"]))
    hits = defaultdict(int)
    for e in sample:
        seen = set()
        for ts, pk in by.get((e["serial"], e["part_date"]), []):
            if pk not in seen and abs((ts - e["scanned_at"]).total_seconds()) <= FP_WINDOW_S:
                seen.add(pk)
        for pk in seen:
            hits[pk] += 1
    ranking = sorted(((pk, hits[pk] / len(sample)) for pk in hits), key=lambda x: -x[1])
    if not ranking:
        return None, 0.0, []
    best, score = ranking[0]
    second = ranking[1][1] if len(ranking) > 1 else 0.0
    if score >= 0.5 and (second == 0 or score >= 2 * second):
        return best, score, ranking
    return None, score, ranking


# ----------------------------------------------------------------------------- file standar
def standard_name(conn, det: Detection, parsed: Parsed, file_id: int, file_hash: str, ext: str) -> tuple[str, list]:
    notes = []
    d = det.date_token
    if not d or not re.fullmatch(r"\d{6}", d) or int(d[:2]) < 15:
        alt = parsed.first_valid_qr or (parsed.scan_from.date() if parsed.scan_from else None)
        if alt:
            notes.append(f"tanggal di nama file ({d or '-'}) tidak valid (jam mesin salah) — dipakai {alt:%y%m%d} dari data")
            d = alt.strftime("%y%m%d")
        else:
            d = d or "000000"
    base = f"{det.pos_key}_MC{det.log_no}_{log_info(det.log_no)['letter']}_{d}"
    if det.time_token and re.fullmatch(r"\d{6}", det.time_token):
        base += f"_{det.time_token}"
    taken = {r["standard_name"]: r["file_hash"] for r in query_all(
        conn, "SELECT standard_name, file_hash FROM trace_files WHERE standard_name LIKE %s AND id <> %s",
        (base.replace("_", r"\_") + "%", file_id))}
    name, n = base, 1
    while (name + ext) in taken and taken[name + ext] != file_hash:
        n += 1
        name = f"{base}-{n}"
    return name + ext, notes


def write_standard(src: Path, table: LogTable, code: int, out: Path) -> None:
    out.parent.mkdir(parents=True, exist_ok=True)
    if table.fmt == "xlsx":
        from openpyxl import load_workbook

        wb = load_workbook(src)
        ws = wb.worksheets[0]
        col = ws.max_column + 1
        hdr_row = None
        for r in range(1, min(ws.max_row, 20) + 1):
            if _is_header(["" if c.value is None else str(c.value) for c in ws[r]]):
                hdr_row = r
                break
        hdr_row = hdr_row or (table.header_index + 1)
        ws.cell(row=hdr_row, column=col, value="kode")
        for r in range(hdr_row + 1, ws.max_row + 1):
            if any(c.value not in (None, "") for c in ws[r]):
                ws.cell(row=r, column=col, value=code)
        wb.save(out)
        return
    d = table.delimiter
    lines = list(table.lines or [])
    hi = table.header_index
    res = []
    for i, ln in enumerate(lines):
        if i == hi:
            res.append(ln.rstrip() + f'{d}"kode"')
        elif i > hi and ln.strip():
            res.append(ln.rstrip() + f"{d}{code}")
        else:
            res.append(ln)
    out.write_text("\r\n".join(res) + "\r\n", encoding="utf-8", newline="")  # newline="": cegah \r\r\n di Windows


# ----------------------------------------------------------------------------- simpan
def insert_events(conn, file_id: int, code: int, events: list[dict]) -> int:
    if not events:
        return 0
    # Catatan: VALUES harus berisi %s saja agar PyMySQL mengirim 1 INSERT multi-baris per chunk
    # (created_at memakai DEFAULT CURRENT_TIMESTAMP dari tabel).
    sql = ("INSERT IGNORE INTO trace_events (file_id, station_code, part_date, serial, dc_code, scanned_at, clock_ok, "
           "date_source, prod_date, shift, row_no, measure_value, measure_label, limit_upper, limit_lower, judgement, extra) "
           "VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s)")
    inserted = 0
    with conn.cursor() as cur:
        for i in range(0, len(events), 2000):
            chunk = events[i:i + 2000]
            inserted += cur.executemany(sql, [
                (file_id, code, e["part_date"], e["serial"], e["dc_code"], e["scanned_at"], e["clock_ok"],
                 e["date_source"], e["prod_date"], e["shift"], e["row_no"], e["measure_value"], e["measure_label"],
                 e.get("limit_upper"), e.get("limit_lower"), e.get("judgement"), e["extra"]) for e in chunk]) or 0
    return inserted


def relink_dates(conn, pos_keys: set[str]) -> int:
    """Log tanpa kolom mmdd (mis. WEIGHT1): tanggal QR diambil dari log lain di pos yang sama
    (serial sama, selisih waktu <= 15 menit). Penting untuk part shift 2 yang lewat tengah malam."""
    fixed = 0
    for pk in pos_keys:
        base = pos(pk)["base"]
        loose = query_all(conn, "SELECT id, serial, part_date, scanned_at, station_code FROM trace_events "
                                "WHERE station_code BETWEEN %s AND %s AND date_source = 'scan' AND clock_ok = 1",
                          (base, base + 3))
        if not loose:
            continue
        dmin = min(r["scanned_at"] for r in loose) - timedelta(days=1)
        dmax = max(r["scanned_at"] for r in loose) + timedelta(days=1)
        anchors = query_all(conn, "SELECT serial, part_date, scanned_at FROM trace_events WHERE station_code BETWEEN %s AND %s "
                                  "AND date_source = 'qr' AND clock_ok = 1 AND scanned_at BETWEEN %s AND %s",
                            (base, base + 3, dmin, dmax))
        by = defaultdict(list)
        for a in anchors:
            by[a["serial"]].append(a)
        updates = []
        for r in loose:
            best = None
            for a in by.get(r["serial"], []):
                dt = abs((a["scanned_at"] - r["scanned_at"]).total_seconds())
                if dt <= RELINK_WINDOW_S and (best is None or dt < best[0]):
                    best = (dt, a["part_date"])
            if best:
                updates.append((best[1], r["id"]))
        if not updates:
            continue
        with conn.cursor() as cur:
            cur.execute("CREATE TEMPORARY TABLE IF NOT EXISTS tmp_relink (id BIGINT UNSIGNED PRIMARY KEY, pdate DATE)")
            cur.execute("DELETE FROM tmp_relink")
            for i in range(0, len(updates), 5000):
                cur.executemany("INSERT INTO tmp_relink (pdate, id) VALUES (%s, %s)", updates[i:i + 5000])
            fixed += cur.execute("UPDATE IGNORE trace_events e JOIN tmp_relink t ON t.id = e.id "
                                 "SET e.part_date = t.pdate, e.date_source = 'linked'") or 0
            cur.execute("DROP TEMPORARY TABLE IF EXISTS tmp_relink")
    conn.commit()
    return fixed


# ----------------------------------------------------------------------------- proses 1 file
def _abs(stored: str) -> Path:
    return STORAGE / stored


def _set_file(conn, fid: int, **vals) -> None:
    if "issues" in vals and not isinstance(vals["issues"], (str, type(None))):
        vals["issues"] = json.dumps(vals["issues"], ensure_ascii=False)
    cols = ", ".join(f"{k} = %s" for k in vals)
    execute(conn, f"UPDATE trace_files SET {cols}, updated_at = NOW() WHERE id = %s", (*vals.values(), fid))


def _is_camera_ai(path: Path) -> bool:
    try:
        from .parser import parse_file

        res = parse_file(path, path.name)
        return res.fmt.startswith(("Lengkap", "Parsial")) and len(res.df) > 0
    except Exception:  # noqa: BLE001
        return False


def process_file(conn, f: dict, log, forced_pos: str | None = None, allow_fingerprint: bool = True) -> dict:
    """Proses 1 baris trace_files. Mengembalikan ringkasan untuk log & summary batch."""
    fid, name, rel = f["id"], f["original_name"], f["relative_path"] or f["original_name"]
    src = _abs(f["stored_path"])
    issues: list[dict] = []
    res = {"id": fid, "name": name, "status": "gagal", "code": None, "inserted": 0, "duplicate": 0}

    why = ignored_reason(rel, name)
    if why and not forced_pos:
        _set_file(conn, fid, kind="diabaikan", status="diabaikan", detect_note=why)
        res["status"] = "diabaikan"
        return res
    try:
        table = read_table(src)
    except NotMachineLog as exc:
        if _is_camera_ai(src):
            return _process_camera_ai(conn, f, log)
        _set_file(conn, fid, kind="tidak_dikenal", status="gagal",
                  detect_note=f"Bukan log mesin yang dikenali: {exc}.")
        res["status"] = "gagal"
        res["note"] = str(exc)
        return res
    except Exception as exc:  # noqa: BLE001
        _set_file(conn, fid, kind="tidak_dikenal", status="gagal", detect_note=f"File tidak bisa dibaca: {exc}")
        res["note"] = str(exc)
        return res

    det = detect(table, name, rel)
    parsed = parse_rows(table)
    for w in det.warnings:
        issues.append({"level": "warn", "msg": w})
    for nt in parsed.notes:
        issues.append({"level": "info", "msg": nt})

    if det.kind == "tidak_dikenal":
        _set_file(conn, fid, kind="tidak_dikenal", status="gagal", detect_note=det.note, machine_title=table.title[:60],
                  rows_total=parsed.rows_total, issues=issues)
        res["note"] = det.note
        return res

    if forced_pos:
        det.pos_key, det.method, det.note = forced_pos, "pilihan user", f"pos dipilih user: {pos(forced_pos)['name']}"

    if det.pos_key is None and allow_fingerprint:
        # sama persis dengan file yang sudah pernah diproses?
        prev = query_one(conn, "SELECT pos_key FROM trace_files WHERE file_hash = %s AND id <> %s AND pos_key IS NOT NULL "
                               "AND status IN ('ok','tanpa_serial') ORDER BY id DESC LIMIT 1", (f["file_hash"], fid))
        if prev:
            det.pos_key, det.method = prev["pos_key"], "file sama"
            det.note = f"file identik pernah diupload sebagai {pos(prev['pos_key'])['name']}"
        elif parsed.has_serial and parsed.events:
            best, score, ranking = fingerprint(conn, det.log_no, parsed.events, exclude_file=fid)
            det.candidates = [{"pos": pk, "name": pos(pk)["name"], "pct": round(sc * 100)} for pk, sc in ranking]
            if best:
                det.pos_key, det.method = best, "cocok data"
                det.note = (f"{round(score * 100)}% serial di file ini cocok (selisih <= {FP_WINDOW_S} dtk) dengan data "
                            f"{pos(best)['name']} yang sudah ada")

    if det.pos_key is None:
        cand = ", ".join(f"{c['name']} {c['pct']}%" for c in det.candidates) or "belum ada data pembanding"
        note = (f"Jenis log terbaca ({log_info(det.log_no)['label']}), tetapi pos tidak bisa dipastikan dari nama file, "
                f"folder, maupun isi file (cocok data: {cand}). Pilih pos untuk file ini.")
        _set_file(conn, fid, kind="log_mesin", status="butuh_pos", log_no=det.log_no, detect_note=note[:500],
                  machine_title=table.title[:60], rows_total=parsed.rows_total, issues=issues + [{"level": "warn", "msg": note}])
        res.update(status="butuh_pos", note=note, log_no=det.log_no, candidates=det.candidates)
        return res

    code = code_of(det.pos_key, det.log_no)
    ext = src.suffix.lower() if src.suffix.lower() in (".csv", ".txt", ".xlsx", ".xlsm") else ".csv"
    std_name, name_notes = standard_name(conn, det, parsed, fid, f["file_hash"], ext)
    for nt in name_notes:
        issues.append({"level": "warn", "msg": nt})
    std_rel = f"{STD_DIR}/{det.pos_key}/{std_name}"
    try:
        write_standard(src, table, code, _abs(std_rel))
    except Exception as exc:  # noqa: BLE001
        issues.append({"level": "warn", "msg": f"salinan file standar gagal ditulis: {exc}"})
        std_rel = None

    if parsed.bad_clock:
        issues.append({"level": "warn", "msg": f"{parsed.bad_clock} baris jam mesin salah (tahun < 2015) — "
                                               "tanggal barang tetap dari QR, tetapi jam tidak dipakai untuk urutan waktu"})
    if parsed.skipped:
        issues.append({"level": "info", "msg": f"{parsed.skipped} baris dilewati (serial / tanggal kosong atau rusak)"})

    status = "ok"
    inserted = 0
    if not parsed.has_serial:
        status = "tanpa_serial"
        desc = pos(det.pos_key).get("log3_desc") if det.log_no == 3 else None
        cols = ", ".join(h for h in table.header if norm(h) not in {"DATANO", "DATE", "TIME", "INTERVAL"})
        issues.append({"level": "warn", "msg": f"File tidak punya kolom serial (isi: {cols or '-'}) — tidak bisa dicocokkan per "
                                               f"serial{(' — ' + desc) if desc else ''}."})
    else:
        ng = apply_screening(code, parsed.events)
        if ng:
            rule = cfg()["screening"][str(code)]
            issues.append({"level": "warn", "msg": f"{ng} baris {rule['label']} di luar batas UPPER/LOWER (NG) — "
                                                   "dicek di tracing: diulang sampai OK (kuning) atau lolos tanpa ulang (merah)"})
        inserted = insert_events(conn, fid, code, parsed.events)
    dup = len(parsed.events) - inserted
    pdates = [e["part_date"] for e in parsed.events]
    _set_file(conn, fid, kind="log_mesin", status=status, station_code=code, pos_key=det.pos_key, log_no=det.log_no,
              standard_name=std_name, standard_path=std_rel, detect_method=det.method, detect_note=det.note[:500],
              machine_title=table.title[:60], rows_total=parsed.rows_total, rows_valid=len(parsed.events),
              rows_inserted=inserted, rows_duplicate=dup, rows_skipped=parsed.skipped, rows_bad_clock=parsed.bad_clock,
              part_date_from=min(pdates) if pdates else None, part_date_to=max(pdates) if pdates else None,
              scan_from=parsed.scan_from, scan_to=parsed.scan_to, issues=issues)
    conn.commit()
    res.update(status=status, code=code, pos=det.pos_key, log_no=det.log_no, standard_name=std_name, method=det.method,
               note=det.note, inserted=inserted, duplicate=dup, rows=parsed.rows_total, bad_clock=parsed.bad_clock,
               title=table.title, has_serial=parsed.has_serial, issues=issues)
    return res


def _process_camera_ai(conn, f: dict, log) -> dict:
    """File ternyata data kamera Vision AI (format L4_SA_Rev02) -> pakai ingest lama (masuk ke Monitoring)."""
    from . import ingest

    saved = (emit.progress, emit.result)
    emit.progress = lambda *a, **k: None
    emit.result = lambda *a, **k: None
    try:
        code = ingest.run_ingest(str(_abs(f["stored_path"])), None, f["original_name"], analyze=True)
    finally:
        emit.progress, emit.result = saved
    up = query_one(conn, "SELECT id, rows_inserted, status FROM uploads WHERE original_name = %s ORDER BY id DESC LIMIT 1",
                   (f["original_name"],))
    ok = code == 0 and up and up["status"] == "done"
    _set_file(conn, f["id"], kind="kamera_ai", status="ok" if ok else "gagal",
              detect_method="isi file", detect_note="data kamera Vision AI (L4) — masuk ke Monitoring & Analisa",
              camera_upload_id=up["id"] if up else None, rows_inserted=up["rows_inserted"] if up else 0)
    conn.commit()
    return {"id": f["id"], "name": f["original_name"], "status": "kamera_ai" if ok else "gagal",
            "inserted": up["rows_inserted"] if up else 0, "duplicate": 0}


# ----------------------------------------------------------------------------- ringkasan batch
def batch_summary(conn, batch_id: int) -> dict:
    b = query_one(conn, "SELECT * FROM trace_batches WHERE id = %s", (batch_id,))
    files = query_all(conn, "SELECT * FROM trace_files WHERE batch_id = %s ORDER BY id", (batch_id,))
    empty_dirs = json.loads(b["empty_dirs"] or "[]")
    matrix = {}
    for p in positions():
        for no in range(4):
            matrix[code_of(p["key"], no)] = {"code": code_of(p["key"], no), "pos": p["key"], "log_no": no,
                                             "files": 0, "events": 0, "rows": 0, "no_serial": 0, "empty_dir": False,
                                             "scan_from": None, "scan_to": None, "names": []}
    in_scope = set()
    for f in files:
        if f["station_code"] and f["status"] in ("ok", "tanpa_serial"):
            m = matrix[f["station_code"]]
            m["files"] += 1
            m["events"] += f["rows_inserted"]
            m["rows"] += f["rows_valid"]
            if f["status"] == "tanpa_serial":
                m["no_serial"] += 1
            for k in ("scan_from", "scan_to"):
                v = f[k]
                if v:
                    cur = m[k]
                    m[k] = v if cur is None or (v < cur if k == "scan_from" else v > cur) else cur
            if len(m["names"]) < 3:
                m["names"].append(f["standard_name"])
            in_scope.add(f["pos_key"])
        elif f["pos_key"]:
            in_scope.add(f["pos_key"])
        p_pos, _, _ = path_hint(f["relative_path"] or "")
        if p_pos:
            in_scope.add(p_pos)
    empty_pos_dirs = set()
    for d in empty_dirs:
        p_pos, p_log, _ = path_hint(d + "/x")
        if p_pos:
            in_scope.add(p_pos)
            if p_log is not None:
                matrix[code_of(p_pos, p_log)]["empty_dir"] = True
            else:
                empty_pos_dirs.add(p_pos)

    # kode yang sudah punya file di upload lain: kalau upload ini cuma sebagian (mis. 1 file), log lain pos itu
    # tidak dianggap "hilang" karena datanya sudah ada di database.
    in_db = {int(r["station_code"]) for r in query_all(conn, """
        SELECT DISTINCT station_code FROM trace_files
        WHERE batch_id <> %s AND station_code IS NOT NULL AND status IN ('ok', 'tanpa_serial')""", (batch_id,))}
    alerts = []
    for p in positions():
        if p["key"] not in in_scope:
            continue
        cells = [matrix[code_of(p["key"], n)] for n in range(4)]
        if all(c["files"] == 0 for c in cells) and any(c["code"] in in_db for c in cells):
            alerts.append({"level": "info", "pos": p["key"], "title": f"{p['name']}: tidak ada file di upload ini",
                           "msg": f"Folder {p['name']} di upload ini kosong, tetapi database sudah punya data {p['name']} "
                                  "dari upload sebelumnya — data lama tetap dipakai untuk tracing."})
            continue
        if all(c["files"] == 0 for c in cells):
            alerts.append({"level": "warn", "pos": p["key"], "title": f"{p['name']}: tidak ada file log sama sekali",
                           "msg": f"Folder {p['name']} kosong total — tidak ada file log0–log3, sehingga kolom {p['name']} "
                                  "di tracing akan kosong untuk semua serial."})
            continue
        for c in cells:
            label = f"{p['name']} → log{c['log_no']} ({log_info(c['log_no'])['short']}, kode {c['code']})"
            if c["files"] == 0 and c["code"] in in_db:
                if c["empty_dir"]:
                    alerts.append({"level": "info", "pos": p["key"], "code": c["code"], "title": f"{label}: folder kosong",
                                   "msg": "Folder log ini di upload ini berisi 0 file, tetapi database sudah punya data kode "
                                          f"{c['code']} dari upload sebelumnya — data lama tetap dipakai."})
                continue
            if c["files"] == 0:
                av = (cfg().get("availability") or {}).get(str(c["code"]))
                if av:  # status mesin sudah diketahui (stations.json) -> bukan peringatan, cukup keterangan
                    alerts.append({"level": "info", "pos": p["key"], "code": c["code"],
                                   "title": f"{label}: memang belum ada di mesin", "msg": av["note"]})
                    continue
                why = "folder ada tetapi berisi 0 file" if c["empty_dir"] else "tidak ada file untuk log ini (di upload ini maupun di database)"
                alerts.append({"level": "warn", "pos": p["key"], "code": c["code"], "title": f"{label}: tidak ada data",
                               "msg": f"{why}. Baris {log_info(c['log_no'])['label']} pada {p['name']} akan kosong."})
            elif c["no_serial"] and c["no_serial"] == c["files"]:
                desc = p.get("log3_desc") if c["log_no"] == 3 else ""
                span = ""
                if c["scan_from"]:
                    span = f" Isi file: {c['scan_from']:%d-%m-%Y} s.d. {c['scan_to']:%d-%m-%Y}."
                alerts.append({"level": "warn", "pos": p["key"], "code": c["code"], "title": f"{label}: tidak punya kolom serial",
                               "msg": f"{c['files']} file, {desc or 'tidak ada kolom serial'} — tidak bisa dicocokkan per serial.{span}"})
    bad_clock = [f for f in files if f["rows_bad_clock"]]
    if bad_clock:
        alerts.append({"level": "info", "title": f"{len(bad_clock)} file dengan jam mesin salah",
                       "msg": "Baris bertanggal tahun 2000 (jam mesin reset). Tanggal barang tetap diambil dari QR (yyyy/mmdd), "
                              "jamnya ditandai tidak valid. File: " + ", ".join((f["standard_name"] or f["original_name"]) for f in bad_clock[:6])})
    need = [f for f in files if f["status"] == "butuh_pos"]
    if need:
        alerts.append({"level": "error", "title": f"{len(need)} file perlu dipilih posnya",
                       "msg": "Pos tidak bisa dipastikan (file diupload tanpa folder dan belum ada data pembanding). "
                              "Pilih pos di daftar file di bawah agar datanya masuk."})
    failed = [f for f in files if f["status"] == "gagal"]
    if failed:
        alerts.append({"level": "error", "title": f"{len(failed)} file gagal dibaca",
                       "msg": "; ".join(f"{f['original_name']}: {f['detect_note']}" for f in failed[:5])})
    ignored = [f for f in files if f["status"] == "diabaikan"]
    dup = sum(f["rows_duplicate"] for f in files)

    per_date = query_all(conn, """
        SELECT x.part_date, COUNT(*) AS serials,
               SUM(x.shift = 1) AS shift1, SUM(x.shift = 2) AS shift2
        FROM (SELECT e.part_date, e.serial,
                     SUBSTRING_INDEX(GROUP_CONCAT(e.shift ORDER BY e.clock_ok DESC, e.scanned_at), ',', 1) + 0 AS shift
              FROM trace_events e JOIN trace_files f ON f.id = e.file_id
              WHERE f.batch_id = %s GROUP BY e.part_date, e.serial) x
        GROUP BY x.part_date ORDER BY x.part_date DESC LIMIT 60""", (batch_id,))

    return {
        "matrix": [dict(v, scan_from=v["scan_from"].strftime("%Y-%m-%d %H:%M:%S") if v["scan_from"] else None,
                        scan_to=v["scan_to"].strftime("%Y-%m-%d %H:%M:%S") if v["scan_to"] else None)
                   for v in matrix.values()],
        "in_scope": sorted(in_scope, key=lambda k: pos(k)["order"]),
        "alerts": alerts,
        "per_date": [{"date": r["part_date"].isoformat(), "serials": int(r["serials"]), "shift1": int(r["shift1"] or 0),
                      "shift2": int(r["shift2"] or 0)} for r in per_date],
        "counts": {
            "files": len(files),
            "ok": sum(f["status"] == "ok" for f in files),
            "no_serial": sum(f["status"] == "tanpa_serial" for f in files),
            "need_pos": len(need), "failed": len(failed), "ignored": len(ignored),
            "camera_ai": sum(f["kind"] == "kamera_ai" for f in files),
            "events": sum(f["rows_inserted"] for f in files), "duplicate": dup,
        },
    }


def finalize_batch(conn, batch_id: int, t0: float | None = None, log_lines: list | None = None) -> dict:
    s = batch_summary(conn, batch_id)
    c = s["counts"]
    dates = [d["date"] for d in s["per_date"]]
    status = "needs_input" if c["need_pos"] else ("failed" if c["files"] and c["failed"] == c["files"] else "done")
    vals = [status, c["files"], c["ok"], c["no_serial"], c["need_pos"], c["ignored"], c["failed"], c["events"], c["duplicate"],
            min(dates) if dates else None, max(dates) if dates else None, emit.dumps(s)]
    sql = ("UPDATE trace_batches SET status=%s, files_total=%s, files_ok=%s, files_no_serial=%s, files_need_pos=%s, "
           "files_ignored=%s, files_failed=%s, events_inserted=%s, events_duplicate=%s, part_date_from=%s, part_date_to=%s, "
           "summary=%s, updated_at=NOW()")
    if t0 is not None:
        sql += ", duration_ms=%s"
        vals.append(int((time.perf_counter() - t0) * 1000))
    if log_lines is not None:
        sql += ", log=%s"
        vals.append(emit.dumps(log_lines))
    execute(conn, sql + " WHERE id=%s", (*vals, batch_id))
    conn.commit()
    return s


# ----------------------------------------------------------------------------- orkestrasi
class Logger:
    def __init__(self):
        self.lines = []

    def log(self, msg, level="info"):
        emit.log(msg, level)
        self.lines.append({"ts": time.strftime("%H:%M:%S"), "level": level, "msg": msg})

    def info(self, m): self.log(m, "info")
    def ok(self, m): self.log(m, "ok")
    def warn(self, m): self.log(m, "warn")
    def error(self, m): self.log(m, "error")


def _fmt(n) -> str:
    return f"{int(n):,}".replace(",", ".")


def _describe(r: dict) -> tuple[str, str]:
    st = r["status"]
    if st == "ok":
        return "ok", (f"{r['name']} → {r['standard_name']} · kode {r['code']} ({pos(r['pos'])['name']} {log_info(r['log_no'])['label']}) · "
                      f"{_fmt(r['inserted'])} baris baru" + (f", {_fmt(r['duplicate'])} duplikat" if r["duplicate"] else "")
                      + f" · dikenali dari {r['method']}")
    if st == "tanpa_serial":
        return "warn", (f"{r['name']} → {r['standard_name']} · kode {r['code']} · TIDAK ADA KOLOM SERIAL — disimpan sebagai file, "
                        "tidak bisa ditrace per serial")
    if st == "butuh_pos":
        return "warn", f"{r['name']} · {r.get('note', '')}"
    if st == "diabaikan":
        return "info", f"{r['name']} · dilewati"
    if st == "kamera_ai":
        return "ok", f"{r['name']} · data kamera Vision AI → {_fmt(r['inserted'])} baris ke Monitoring"
    return "error", f"{r['name']} · gagal: {r.get('note', '')}"


def run_batch(conn, batch_id: int) -> dict:
    t0 = time.perf_counter()
    log = Logger()
    b = query_one(conn, "SELECT * FROM trace_batches WHERE id = %s", (batch_id,))
    if not b:
        raise SystemExit(f"batch {batch_id} tidak ditemukan")
    execute(conn, "UPDATE trace_batches SET status='processing', updated_at=NOW() WHERE id=%s", (batch_id,))
    conn.commit()
    files = query_all(conn, "SELECT * FROM trace_files WHERE batch_id = %s AND status IN ('uploaded','butuh_pos','gagal') "
                            "ORDER BY relative_path, original_name", (batch_id,))
    log.info(f"Memproses {_fmt(len(files))} file dari upload #{batch_id} ({b['label']}) ...")
    results, pending, touched = [], [], set()
    total = max(1, len(files))
    ignored = 0
    # tahap 1: file yang pos-nya jelas (nama standar / folder / isi file)
    for i, f in enumerate(files, start=1):
        r = process_file(conn, f, log, allow_fingerprint=False)
        if r["status"] == "butuh_pos":
            pending.append(f)
        else:
            results.append(r)
            if r["status"] == "diabaikan":
                ignored += 1
            else:
                lvl, msg = _describe(r)
                log.log(msg, lvl)
                for it in r.get("issues", []) or []:
                    if it["level"] == "warn":
                        log.warn(f"   ↳ {it['msg']}")
            if r.get("pos"):
                touched.add(r["pos"])
        emit.progress(5 + 75 * i / total, f"{i}/{len(files)} file")
    if ignored:
        log.info(f"{ignored} file dilewati (folder CSVL1 / bukan bagian 5 pos).")
    # tahap 2: file generik tanpa petunjuk folder -> cocokkan dengan data yang sudah ada
    if pending:
        log.info(f"{len(pending)} file tanpa petunjuk pos (diupload tanpa folder) — mencocokkan dengan data yang sudah ada ...")
    for f in pending:
        f = query_one(conn, "SELECT * FROM trace_files WHERE id = %s", (f["id"],))
        r = process_file(conn, f, log, allow_fingerprint=True)
        results.append(r)
        lvl, msg = _describe(r)
        log.log(msg, lvl)
        if r.get("pos"):
            touched.add(r["pos"])
    emit.progress(85, "Melengkapi tanggal QR")
    fixed = relink_dates(conn, touched)
    if fixed:
        log.info(f"{_fmt(fixed)} event tanpa kolom tanggal QR dilengkapi dari log lain di pos yang sama.")
    emit.progress(92, "Menyusun ringkasan")
    s = finalize_batch(conn, batch_id, t0, None)
    c = s["counts"]
    log.ok(f"Selesai: {_fmt(c['ok'])} file masuk, {_fmt(c['events'])} event serial baru, {_fmt(c['duplicate'])} duplikat dilewati, "
           f"{c['no_serial']} file tanpa serial, {c['need_pos']} file perlu pilih pos, {c['failed']} gagal.")
    for a in s["alerts"]:
        log.log(f"⚠ {a['title']} — {a['msg']}", "warn" if a["level"] != "error" else "error")
    s = finalize_batch(conn, batch_id, t0, log.lines)
    emit.progress(100, "Selesai")
    return s


def _drop_old_standard(conn, f: dict) -> None:
    """Buang file standar lama saat file dipetakan ulang ke pos lain (supaya tidak jadi file yatim)."""
    old = f.get("standard_path")
    if not old:
        return
    now = query_one(conn, "SELECT standard_path FROM trace_files WHERE id = %s", (f["id"],))
    if now and now.get("standard_path") == old:
        return
    try:
        _abs(old).unlink(missing_ok=True)
    except OSError:
        pass


def assign_pos(conn, file_id: int, pos_key: str) -> dict:
    f = query_one(conn, "SELECT * FROM trace_files WHERE id = %s", (file_id,))
    if not f:
        raise SystemExit("file tidak ditemukan")
    pos(pos_key)  # validasi
    log = Logger()
    execute(conn, "DELETE FROM trace_events WHERE file_id = %s", (file_id,))
    r = process_file(conn, f, log, forced_pos=pos_key)
    _drop_old_standard(conn, f)
    relink_dates(conn, {pos_key})
    lvl, msg = _describe(r)
    log.log(msg, lvl)
    s = finalize_batch(conn, f["batch_id"])
    return {"file": r, "summary": s}


def assign_pos_many(conn, file_ids: list, pos_key: str) -> dict:
    """Tetapkan pos untuk banyak file sekaligus (satu proses, satu kali relink)."""
    pos(pos_key)  # validasi
    ids = []
    for i in file_ids:
        try:
            n = int(i)
        except (TypeError, ValueError):
            continue
        if n > 0 and n not in ids:
            ids.append(n)
    if not ids:
        raise SystemExit("tidak ada file yang dipilih")
    log = Logger()
    files, batches, done, failed = [], [], [], []
    for n, fid in enumerate(ids, 1):
        f = query_one(conn, "SELECT * FROM trace_files WHERE id = %s", (fid,))
        if not f:
            failed.append({"file_id": fid, "error": "file tidak ditemukan"})
            continue
        emit.progress(5 + 80 * (n - 1) / len(ids), f"{n}/{len(ids)} file · {f['original_name']}")
        execute(conn, "DELETE FROM trace_events WHERE file_id = %s", (fid,))
        try:
            r = process_file(conn, f, log, forced_pos=pos_key)
        except Exception as e:                                        # noqa: BLE001
            failed.append({"file_id": fid, "error": str(e)[:200]})
            log.log(f"{f['original_name']}: gagal diproses — {e}", "error")
            continue
        _drop_old_standard(conn, f)
        files.append(r)
        done.append(fid)
        if f["batch_id"] not in batches:
            batches.append(f["batch_id"])
    emit.progress(88, "Melengkapi tanggal QR")
    relink_dates(conn, {pos_key})
    emit.progress(94, "Menyusun ringkasan")
    summaries = {b: finalize_batch(conn, b) for b in batches}
    events = sum(int(r.get("inserted") or 0) for r in files)
    log.log(f"{len(done)} file ditetapkan ke {pos(pos_key)['name']} ({events} catatan serial baru)"
            + (f", {len(failed)} gagal" if failed else ""), "warn" if failed else "ok")
    emit.progress(100, "Selesai")
    return {"pos": pos_key, "assigned": len(done), "events_inserted": events,
            "failed": failed, "files": files, "summaries": summaries,
            "summary": summaries.get(batches[0]) if batches else None}


# ----------------------------------------------------------------------------- export Excel (format Log Tracking)
def export_tracking(conn, part_date: date, shift: int | None, out: Path) -> dict:
    from openpyxl import Workbook
    from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
    from openpyxl.utils import get_column_letter
    from openpyxl.worksheet.cell_range import CellRange

    rows = query_all(conn, "SELECT e.serial, e.dc_code, e.station_code, e.scanned_at, e.clock_ok, e.shift "
                           "FROM trace_events e WHERE e.part_date = %s ORDER BY e.scanned_at", (part_date,))
    by = defaultdict(list)
    for r in rows:
        by[r["serial"]].append(r)
    items = []
    for serial, evs in by.items():
        ok = [e for e in evs if e["clock_ok"]]
        first = min(ok, key=lambda e: e["scanned_at"]) if ok else evs[0]
        sh = first["shift"]
        if shift and sh != shift:
            continue
        dc = next((e["dc_code"] for e in evs if e["dc_code"] is not None), None)
        items.append((first["scanned_at"], serial, dc, sh, evs))
    items.sort(key=lambda x: (x[0], x[1]))

    wb = Workbook()
    ws = wb.active
    ws.title = "Tracking"
    thin = Side(style="thin", color="9CA3AF")
    border = Border(left=thin, right=thin, top=thin, bottom=thin)
    head_fill = PatternFill("solid", fgColor="1F2937")
    pos_list = positions()
    heads = ["No", "dc code", "Serial Number", "Tanggal QR", "Shift", "Log Mesin"] + [p["name"] for p in pos_list]
    ws.append([f"Log Tracking Line 1 — tanggal QR {part_date:%d-%m-%Y}" + (f" · Shift {shift}" if shift else "")])
    ws["A1"].font = Font(bold=True, size=13)
    ws.append(heads)
    for j in range(1, len(heads) + 1):
        c = ws.cell(row=2, column=j)
        c.font = Font(bold=True, color="FFFFFF")
        c.fill = head_fill
        c.alignment = Alignment(horizontal="center", vertical="center", wrap_text=True)
        c.border = border
    r = 3
    for no, (_, serial, dc, sh, evs) in enumerate(items, start=1):
        cell_times = defaultdict(list)
        for e in evs:
            cell_times[e["station_code"]].append(e["scanned_at"].strftime("%H:%M:%S") if e["clock_ok"]
                                                 else e["scanned_at"].strftime("%Y-%m-%d %H:%M:%S") + " (jam mesin salah)")
        for ln in range(4):
            vals = [no if ln == 0 else None, dc if ln == 0 else None, serial if ln == 0 else None,
                    part_date.strftime("%d-%m-%Y") if ln == 0 else None, (f"Shift {sh}" if sh else "-") if ln == 0 else None,
                    log_info(ln)["label"]]
            for p in pos_list:
                ts = cell_times.get(code_of(p["key"], ln), [])
                vals.append("\n".join(ts) if ts else None)
            for j, v in enumerate(vals, start=1):
                c = ws.cell(row=r + ln, column=j, value=v)
                c.border = border
                c.alignment = Alignment(vertical="center", wrap_text=True,
                                        horizontal="center" if j != 6 else "left")
        for j in range(1, 6):
            # tambah langsung: ws.merge_cells memeriksa semua merge lain (O(n^2)) -> sangat lambat untuk ribuan serial
            ws.merged_cells.ranges.add(CellRange(min_row=r, min_col=j, max_row=r + 3, max_col=j))
        r += 4
    widths = [6, 9, 14, 12, 9, 20] + [16] * len(pos_list)
    for j, w in enumerate(widths, start=1):
        ws.column_dimensions[get_column_letter(j)].width = w
    ws.freeze_panes = "G3"

    leg = wb.create_sheet("Kode")
    leg.append(["Kode", "Pos", "Log mesin", "Keterangan"])
    for p in pos_list:
        for ln in range(4):
            leg.append([code_of(p["key"], ln), p["name"], log_info(ln)["label"], p.get("log3_desc") if ln == 3 else ""])
    for j, w in enumerate([8, 16, 20, 70], start=1):
        leg.column_dimensions[get_column_letter(j)].width = w
    out.parent.mkdir(parents=True, exist_ok=True)
    wb.save(out)
    return {"path": str(out), "serials": len(items), "size": out.stat().st_size}
