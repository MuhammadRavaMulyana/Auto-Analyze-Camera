"""Collector: baca file hasil kamera (CSV / TXT / XLSX), cek format, petakan kolom.

- Delimiter (, ; TAB |) dan encoding dideteksi otomatis.
- Baris header dicari di 40 baris pertama (file Keyence kadang punya baris info di atas header).
- Nama kolom dinormalisasi (huruf besar, tanpa spasi/simbol) lalu dicocokkan ke field kanonik
  lewat alias di tools.json + alias konteks di bawah + override analyzer/config/column_map.json.
- Tool yang tidak jalan dicatat kosong (NULL), bukan nol.
"""
from __future__ import annotations

import csv
import io
import re
from collections import Counter
from dataclasses import dataclass, field
from datetime import date, datetime, time as dtime
from pathlib import Path

import numpy as np
import pandas as pd

from .config import custom_aliases, settings, tools

# --------------------------------------------------------------------------------------
# Alias kolom
# --------------------------------------------------------------------------------------
CONTEXT_ALIASES: dict[str, list[str]] = {
    "datetime": ["DATETIME", "TIMESTAMP", "MEASUREDAT", "WAKTUPENGUKURAN", "TANGGALJAM", "TANGGALWAKTU",
                 "DATEANDTIME", "DATETIMESTAMP", "TGLJAM"],
    "date": ["DATE", "TANGGAL", "TGL", "DAYDATE", "PRODDATE"],
    "time": ["TIME", "WAKTU", "PUKUL", "TIMEOFDAY", "JAMMENIT", "JAMMENITDETIK"],
    "hour": ["HOUR", "JAM", "HH"],
    "minute": ["MINUTE", "MENIT", "MIN", "MINUTES"],
    "second": ["SECOND", "DETIK", "SEC", "SS", "SECONDS"],
    "model": ["MODEL", "TYPE", "TIPE", "MODELNAME", "PRODUCT", "PRODUK", "PARTTYPE", "NAMAMODEL"],
    "program_rev": ["PROGRAM", "PROGRAMREV", "PROGRAMREVISION", "REV", "REVISION", "REVISI", "PROGRAMNAME", "PRGREV",
                    "PROGRAMREVISI"],
    "counter": ["COUNTER", "PARTCOUNTER", "PARTNO", "NOPART", "SERIAL", "SERIALNO", "SEQ", "SEQUENCE", "NO", "COUNT",
                "TRIGGERCOUNT", "TRIGGERCOUNTER"],
    "jig_no": ["JIG", "JIGNO", "NOJIG", "JIGNUMBER", "JIGID", "PALLET", "PALLETNO", "NOMORJIG"],
    "image_file": ["IMAGE", "IMAGEFILE", "IMAGENAME", "IMAGEPATH", "FILENAME", "FILE", "GAMBAR", "NAMAGAMBAR", "IMG",
                   "IMGFILE", "PICTURE", "FOTO", "NAMAFILE", "IMAGEFILENAME"],
    "total_status_cam": ["TOTALSTATUS", "TOTALSTATUSCAM", "TOTAL", "TOTALJUDGE", "TOTALJUDGEMENT", "TOTALJUDGMENT",
                         "TOTALRESULT", "OVERALL", "OVERALLJUDGE", "OVERALLRESULT", "STATUS", "JUDGE", "RESULT", "HASIL",
                         "TOTALSTATUSKAMERA"],
    # Kolom format lama (resume) - dikenali tapi tidak disimpan
    "legacy_detected": ["PARTDETECTED", "DETECTED", "JUMLAHPART", "DETECTEDCOUNT", "PARTCOUNT", "JUMLAHPARTTERDETEKSI"],
    "legacy_good": ["GOODCOUNT", "GOOD", "OKCOUNT", "JUMLAHOK"],
    "legacy_fail": ["FAILCOUNT", "FAIL", "NGCOUNT", "JUMLAHNG"],
}

SUFFIX: dict[str, list[str]] = {
    "x": ["X", "POSX", "POSITIONX", "XPOS", "XPOSITION", "KOORDINATX", "POSISIX"],
    "y": ["Y", "POSY", "POSITIONY", "YPOS", "YPOSITION", "KOORDINATY", "POSISIY"],
    "value": ["", "W", "WIDTH", "LEBAR", "VALUE", "VAL", "NILAI", "MEAS", "MEASURE", "MEASURED", "MEASUREDVALUE",
              "DATA", "MM", "PX"],
    "score": ["SCORE", "SKOR", "CONF", "CONFIDENCE", "PROB", "PROBABILITY", "SIMILARITY", "KEMIRIPAN", "SCOREOK",
              "OKSCORE"],
    "class": ["CLASS", "KELAS", "CLS", "LABEL", "CLASSNAME", "KATEGORI", "CLASSIFICATION", "KLASIFIKASI"],
    "jdg": ["JDG", "JUDGE", "JUDGEMENT", "JUDGMENT", "RESULT", "RES", "HASIL", "STATUS", "OKNG", "PASSFAIL",
            "JUDGERESULT", "JUDGMENTRESULT"],
}

LEGACY_KEYS = {"legacy_detected", "legacy_good", "legacy_fail"}
TIME_KEYS = {"datetime", "date", "time", "hour", "minute", "second"}

DATE_FORMATS = ["%Y/%m/%d", "%Y-%m-%d", "%d/%m/%Y", "%d-%m-%Y", "%Y%m%d", "%d.%m.%Y", "%m/%d/%Y", "%Y.%m.%d",
                "%y/%m/%d", "%d/%m/%y"]
TIME_FORMATS = ["%H:%M:%S", "%H:%M:%S.%f", "%H:%M", "%H%M%S"]


def norm(h) -> str:
    if h is None:
        return ""
    if isinstance(h, float) and np.isnan(h):
        return ""
    return re.sub(r"[^A-Z0-9]", "", str(h).upper())


def _tool_kinds(tool: dict) -> list[tuple[str, str, bool]]:
    """(kind, kolom kanonik, berlaku-untuk-nama-dasar-saja)."""
    out: list[tuple[str, str, bool]] = []
    t = tool["type"]
    metrics = {m["key"]: m["column"] for m in tool["metrics"]}
    if t == "edge_position":
        out += [("x", metrics["x"], False), ("y", metrics["y"], False)]
        if tool.get("jdg"):
            out.append(("jdg", tool["jdg"], True))
    elif t == "ai":
        out += [("score", metrics["score"], False), ("class", tool["class"], False)]
        out.append(("jdg", tool["jdg"], True))
    else:  # edge_width / intensity
        out.append(("value", metrics["value"], True))
        if tool.get("jdg"):
            out.append(("jdg", tool["jdg"], False))
    return out


def build_alias_index() -> dict[str, str]:
    index: dict[str, str] = {}

    def put(key: str, column: str) -> None:
        if key and key not in index:
            index[key] = column

    # 1) override user (prioritas tertinggi)
    for column, names in custom_aliases().items():
        for name in names or []:
            put(norm(name), column)

    # 2) konteks
    for column, names in CONTEXT_ALIASES.items():
        for name in names:
            put(name, column)

    # 3) tool: kombinasi nama dasar + sufiks (dan sufiks + nama dasar)
    for tool in sorted(tools(), key=lambda t: -max(len(a) for a in t["aliases"])):
        bases = sorted({norm(a) for a in tool["aliases"]}, key=len, reverse=True)
        for kind, column, base_alone in _tool_kinds(tool):
            suffixes = [s for s in SUFFIX[kind] if s] + ([""] if base_alone else [])
            if kind == "jdg" and not base_alone:
                suffixes = [s for s in SUFFIX["jdg"] if s]
            for b in bases:
                for s in suffixes:
                    put(b + s, column)
                    if s:
                        put(s + b, column)
    # 4) nama kolom kanonik sendiri (supaya file hasil export bisa diupload ulang)
    for tool in tools():
        for _, column, _ in _tool_kinds(tool):
            put(norm(column), column)
    return index


# --------------------------------------------------------------------------------------
# Hasil parsing
# --------------------------------------------------------------------------------------
@dataclass
class ParseResult:
    df: pd.DataFrame
    fmt: str = ""
    file_type: str = ""
    delimiter: str | None = None
    encoding: str | None = None
    header_line: int = 0
    timestamp_mode: str = ""
    mapped: dict = field(default_factory=dict)       # kolom kanonik -> header asli
    ignored: list = field(default_factory=list)      # header asli yang tidak dipakai
    legacy: list = field(default_factory=list)
    missing_tools: list = field(default_factory=list)
    reinterpreted: list = field(default_factory=list)
    warnings: list = field(default_factory=list)
    rows_total: int = 0
    rows_skipped: int = 0
    skipped_examples: list = field(default_factory=list)
    decimal_comma: bool = False


class ParseError(Exception):
    pass


# --------------------------------------------------------------------------------------
# Baca file mentah -> list baris (list of str)
# --------------------------------------------------------------------------------------
def _decode(raw: bytes) -> tuple[str, str]:
    if raw.startswith(b"\xff\xfe") or raw.startswith(b"\xfe\xff"):
        return raw.decode("utf-16"), "utf-16"
    for enc in ("utf-8-sig", "cp1252"):
        try:
            return raw.decode(enc), enc
        except UnicodeDecodeError:
            continue
    return raw.decode("latin-1", errors="replace"), "latin-1"


def _sniff_delimiter(lines: list[str]) -> str:
    sample = [ln for ln in lines[:60] if ln.strip()]
    best, best_score = ",", -1
    for d in (",", ";", "\t", "|"):
        counts = []
        for ln in sample:
            try:
                counts.append(len(next(csv.reader([ln], delimiter=d))))
            except (csv.Error, StopIteration):
                counts.append(1)
        if not counts:
            continue
        width, freq = Counter(counts).most_common(1)[0]
        score = (width if width > 1 else 0) * freq
        if score > best_score:
            best, best_score = d, score
    return best


def _cell_to_str(v) -> str:
    if v is None:
        return ""
    if isinstance(v, float):
        if np.isnan(v):
            return ""
        return str(int(v)) if v.is_integer() and abs(v) < 1e15 else repr(v)
    if isinstance(v, pd.Timestamp):
        v = v.to_pydatetime()
    if isinstance(v, datetime):
        return v.strftime("%Y-%m-%d %H:%M:%S")
    if isinstance(v, date):
        return v.strftime("%Y-%m-%d")
    if isinstance(v, dtime):
        return v.strftime("%H:%M:%S")
    return str(v).strip()


def read_rows(path: Path) -> tuple[list[list[str]], dict]:
    ext = path.suffix.lower()
    meta: dict = {"file_type": ext.lstrip(".") or "csv", "delimiter": None, "encoding": None}
    if ext in (".xlsx", ".xlsm"):
        try:
            frame = pd.read_excel(path, sheet_name=0, header=None, dtype=object, engine="openpyxl")
        except Exception as exc:  # noqa: BLE001
            raise ParseError(f"File Excel tidak bisa dibaca: {exc}") from exc
        rows = [[_cell_to_str(v) for v in r] for r in frame.itertuples(index=False, name=None)]
        return rows, meta
    if ext == ".xls":
        raise ParseError("Format .xls (Excel 97-2003) belum didukung. Simpan ulang sebagai .xlsx atau .csv.")
    raw = path.read_bytes()
    if b"\x00" in raw[:2000] and not (raw.startswith(b"\xff\xfe") or raw.startswith(b"\xfe\xff")):
        raise ParseError("File terlihat biner, bukan CSV/teks.")
    text, enc = _decode(raw)
    lines = text.splitlines()
    delim = _sniff_delimiter(lines)
    meta["delimiter"] = delim
    meta["encoding"] = enc
    rows = [[c.strip() for c in r] for r in csv.reader(io.StringIO(text), delimiter=delim)]
    return rows, meta


# --------------------------------------------------------------------------------------
# Header & mapping
# --------------------------------------------------------------------------------------
def detect_header(rows: list[list[str]], index: dict[str, str], scan: int) -> tuple[int, dict[int, str]]:
    best_i, best_map, best_score = -1, {}, 0
    for i, row in enumerate(rows[:scan]):
        mapping: dict[int, str] = {}
        used: set[str] = set()
        for j, cell in enumerate(row):
            key = index.get(norm(cell))
            if key and key not in used:
                mapping[j] = key
                used.add(key)
        score = len(used)
        if score > best_score:
            best_i, best_map, best_score = i, mapping, score
    if best_score < 3:
        raise ParseError(
            "Baris header tidak dikenali. Pastikan file punya header kolom (mis. Date, Time, Model, EDGE X, PART, "
            "FRONT 1 Score, ...). Tambahkan alias di analyzer/config/column_map.json bila nama kolom berbeda."
        )
    return best_i, best_map


# --------------------------------------------------------------------------------------
# Konversi tipe
# --------------------------------------------------------------------------------------
def _tokens(name: str) -> set[str]:
    return {re.sub(r"\s+", "", str(t).upper()) for t in settings()["parser"][name]}


def _as_string(s: pd.Series) -> pd.Series:
    st = s.astype("string").str.strip()
    nulls = _tokens("null_tokens")
    upper = st.str.upper().str.replace(r"\s+", "", regex=True)
    return st.mask(upper.isin(nulls).fillna(False) | (st == ""))


def to_num(s: pd.Series, decimal_comma: bool) -> pd.Series:
    st = _as_string(s)
    if decimal_comma:
        st = st.str.replace(",", ".", regex=False)
    st = st.str.replace(r"^\+", "", regex=True)
    return pd.to_numeric(st, errors="coerce").astype("float64")


def to_jdg(s: pd.Series) -> pd.Series:
    st = _as_string(s).str.upper().str.replace(r"\s+", "", regex=True)
    st = st.str.replace(r"^(-?\d+)\.0+$", r"\1", regex=True)
    out = pd.Series(np.nan, index=s.index, dtype="float64")
    out[st.isin(_tokens("pass_tokens")).fillna(False)] = 1.0
    out[st.isin(_tokens("fail_tokens")).fillna(False)] = 0.0
    for raw, meaning in settings()["parser"]["numeric_judgement"].items():
        out[(st == str(raw)).fillna(False)] = 1.0 if meaning == "pass" else 0.0
    return out


def _judgement_share(s: pd.Series) -> tuple[float, float]:
    st = _as_string(s).dropna()
    if st.empty:
        return 0.0, 0.0
    up = st.str.upper().str.replace(r"\s+", "", regex=True)
    tokens = _tokens("pass_tokens") | _tokens("fail_tokens")
    jshare = float(up.isin(tokens).mean())
    nshare = float(pd.to_numeric(st.str.replace(",", ".", regex=False), errors="coerce").notna().mean())
    return jshare, nshare


def _detect_decimal_comma(frame: pd.DataFrame, cols: list[str], delimiter: str | None) -> bool:
    if delimiter == ",":
        return False
    comma = dot = 0
    for c in cols:
        st = _as_string(frame[c]).dropna().head(200)
        comma += int(st.str.fullmatch(r"-?\d+,\d+").sum())
        dot += int(st.str.fullmatch(r"-?\d+\.\d+").sum())
    return comma > dot


def _normalize_time_strings(s: pd.Series) -> pd.Series:
    st = _as_string(s)
    # 10:43:21:123 -> 10:43:21.123
    st = st.str.replace(r"^(\d{1,2}:\d{2}:\d{2}):(\d{1,6})$", r"\1.\2", regex=True)
    # 10.43.21 -> 10:43:21
    st = st.str.replace(r"^(\d{1,2})\.(\d{2})\.(\d{2})$", r"\1:\2:\3", regex=True)
    st = st.str.replace(r"^(\d{1,2})\.(\d{2})$", r"\1:\2", regex=True)
    return st


def _best_format(s: pd.Series, formats: list[str]) -> tuple[pd.Series, str | None]:
    valid = s.dropna()
    if valid.empty:
        return pd.Series(pd.NaT, index=s.index), None
    sample = valid.head(300)
    best_fmt, best_ok = None, -1
    for fmt in formats:
        ok = int(pd.to_datetime(sample, format=fmt, errors="coerce").notna().sum())
        if ok > best_ok:
            best_fmt, best_ok = fmt, ok
        if ok == len(sample):
            break
    if best_ok <= 0:
        return pd.Series(pd.NaT, index=s.index), None
    return pd.to_datetime(s, format=best_fmt, errors="coerce"), best_fmt


def _date_from_filename(name: str) -> date | None:
    m = re.search(r"(20\d{2})[-_.]?(0[1-9]|1[0-2])[-_.]?(0[1-9]|[12]\d|3[01])", name or "")
    if not m:
        return None
    try:
        return date(int(m.group(1)), int(m.group(2)), int(m.group(3)))
    except ValueError:
        return None


def build_timestamp(frame: pd.DataFrame, has: set[str], original_name: str) -> tuple[pd.Series, str]:
    if "datetime" in has:
        st = _as_string(frame["datetime"]).str.replace("T", " ", regex=False)
        fmts = [f"{d} {t}" for d in DATE_FORMATS for t in TIME_FORMATS]
        ts, fmt = _best_format(st, fmts)
        if fmt:
            return ts, f"kolom datetime ({fmt})"

    hour_mode = "hour" in has and "minute" in has
    time_str = None
    if "time" in has:
        time_str = _normalize_time_strings(frame["time"])
    elif hour_mode:
        h = to_num(frame["hour"], False)
        # Kolom JAM bisa juga berisi "10:43:21"
        if h.isna().all() and _as_string(frame["hour"]).str.contains(":", regex=False).any():
            time_str = _normalize_time_strings(frame["hour"])
            hour_mode = False
        else:
            mi = to_num(frame["minute"], False)
            se = to_num(frame["second"], False) if "second" in has else pd.Series(0.0, index=frame.index)
            se = se.fillna(0.0)
            secs = h * 3600 + mi * 60 + se
            time_str = None
    elif "hour" in has:
        time_str = _normalize_time_strings(frame["hour"])

    # Tanggal
    date_part = None
    date_note = ""
    if "date" in has:
        date_part, dfmt = _best_format(_as_string(frame["date"]).str.split(" ").str[0], DATE_FORMATS)
        date_note = f"kolom tanggal ({dfmt})" if dfmt else ""
        if not dfmt:
            date_part = None
    fname_date = None
    if date_part is None:
        fname_date = _date_from_filename(original_name)
        if fname_date is None:
            raise ParseError("Kolom tanggal tidak ditemukan dan nama file tidak memuat tanggal (YYYYMMDD).")
        date_note = f"tanggal dari nama file ({fname_date.isoformat()})"

    # Detik dalam hari
    if time_str is not None:
        tparsed, tfmt = _best_format(time_str, TIME_FORMATS)
        if not tfmt:
            raise ParseError("Format kolom waktu tidak dikenali (contoh yang didukung: 10:43:21).")
        secs = (tparsed.dt.hour * 3600 + tparsed.dt.minute * 60 + tparsed.dt.second
                + tparsed.dt.microsecond / 1e6).astype("float64")
        time_note = f"kolom waktu ({tfmt})"
    elif hour_mode:
        time_note = "kolom jam + menit" + (" + detik" if "second" in has else "")
    else:
        raise ParseError("Kolom waktu/jam tidak ditemukan.")

    if date_part is not None:
        base = date_part.dt.normalize()
    else:
        base = pd.Series(pd.Timestamp(fname_date), index=frame.index)
        # Rollover tengah malam bila file berisi jam saja (23:59 -> 00:00)
        drops = (secs.diff() < -12 * 3600).fillna(False)
        offset = drops.astype("int64").cumsum()
        base = base + pd.to_timedelta(offset, unit="D")
    ts = base + pd.to_timedelta(secs.round(3), unit="s")
    return ts, f"{date_note} + {time_note}"


# --------------------------------------------------------------------------------------
# Parse utama
# --------------------------------------------------------------------------------------
def parse_file(path: str | Path, original_name: str | None = None) -> ParseResult:
    path = Path(path)
    original_name = original_name or path.name
    rows, meta = read_rows(path)
    if not rows:
        raise ParseError("File kosong.")

    st = settings()
    index = build_alias_index()
    hdr_i, mapping = detect_header(rows, index, int(st["parser"]["header_scan_rows"]))
    header = rows[hdr_i]
    width = len(header)
    header_norm = [norm(c) for c in header]

    data_rows: list[list[str]] = []
    line_nos: list[int] = []
    for k, row in enumerate(rows[hdr_i + 1:], start=hdr_i + 2):
        if not any((c or "").strip() for c in row):
            continue
        cells = (list(row) + [""] * width)[:width]
        # header berulang di tengah file
        same = sum(1 for a, b in zip(cells, header_norm) if norm(a) == b and b)
        if same >= max(3, int(0.8 * len([h for h in header_norm if h]))):
            continue
        data_rows.append(cells)
        line_nos.append(k)

    res = ParseResult(df=pd.DataFrame())
    res.file_type = meta["file_type"]
    res.delimiter = meta["delimiter"]
    res.encoding = meta["encoding"]
    res.header_line = hdr_i + 1
    res.rows_total = len(data_rows)
    if not data_rows:
        raise ParseError("Header ditemukan, tetapi tidak ada baris data di bawahnya.")

    raw = pd.DataFrame(data_rows, columns=[f"c{j}" for j in range(width)], dtype="string")
    frame = pd.DataFrame(index=raw.index)
    for j, key in mapping.items():
        frame[key] = raw[f"c{j}"]
        res.mapped[key] = header[j]
    res.ignored = [header[j] for j in range(width) if j not in mapping and (header[j] or "").strip()]
    res.legacy = [res.mapped[k] for k in LEGACY_KEYS if k in res.mapped]
    has = set(frame.columns)

    # ---- tool lookup
    col_tool: dict[str, dict] = {}
    for t in tools():
        for m in t["metrics"]:
            col_tool[m["column"]] = t
        if t.get("jdg"):
            col_tool[t["jdg"]] = t
        if t.get("class"):
            col_tool[t["class"]] = t

    # ---- Kolom nilai berisi OK/NG -> baca sebagai judgement
    value_cols = [m["column"] for t in tools() for m in t["metrics"]]
    for col in [c for c in value_cols if c in has]:
        jshare, nshare = _judgement_share(frame[col])
        tool = col_tool[col]
        jcol = tool.get("jdg")
        if jshare >= 0.8 and nshare < 0.2 and jcol:
            if jcol not in has:
                frame[jcol] = frame[col]
                res.mapped[jcol] = res.mapped[col]
                has.add(jcol)
            res.reinterpreted.append(f"{res.mapped[col]} → judgement {tool['label']}")
            frame = frame.drop(columns=[col])
            res.mapped.pop(col, None)
            has.discard(col)

    res.decimal_comma = _detect_decimal_comma(frame, [c for c in value_cols if c in has], res.delimiter)

    # ---- Timestamp
    ts, res.timestamp_mode = build_timestamp(frame, has, original_name)

    out = pd.DataFrame(index=frame.index)
    out["line_no"] = line_nos
    out["measured_at"] = ts

    defaults = st["defaults"]
    out["model"] = _as_string(frame["model"]) if "model" in has else pd.NA
    out["model"] = out["model"].fillna(defaults["model"]).astype("string").str.slice(0, 40)
    out["program_rev"] = _as_string(frame["program_rev"]) if "program_rev" in has else pd.NA
    out["program_rev"] = out["program_rev"].fillna(defaults["program_rev"]).astype("string").str.slice(0, 40)
    out["counter"] = to_num(frame["counter"], False) if "counter" in has else np.nan
    out["jig_no"] = to_num(frame["jig_no"], False) if "jig_no" in has else np.nan
    if "jig_no" not in has and defaults.get("derive_jig_from_counter") and "counter" in has:
        n = int(defaults.get("jig_count", 11))
        out["jig_no"] = ((out["counter"] - 1) % n + 1).where(out["counter"].notna())
        res.warnings.append(f"Nomor jig diturunkan dari counter (mod {n}).")
    out["image_file"] = (_as_string(frame["image_file"]).str.slice(0, 255)
                         if "image_file" in has else pd.Series(pd.NA, index=frame.index, dtype="string"))
    if "total_status_cam" in has:
        j = to_jdg(frame["total_status_cam"])
        out["total_status_cam"] = j.map({1.0: "OK", 0.0: "NG"}).astype("object")
    else:
        out["total_status_cam"] = None

    for t in tools():
        for m in t["metrics"]:
            c = m["column"]
            out[c] = to_num(frame[c], res.decimal_comma) if c in has else np.nan
        if t.get("jdg"):
            c = t["jdg"]
            out[c] = to_jdg(frame[c]) if c in has else np.nan
        if t.get("class"):
            c = t["class"]
            out[c] = (_as_string(frame[c]).str.slice(0, 40)
                      if c in has else pd.Series(pd.NA, index=frame.index, dtype="string"))
            # AI: judgement diturunkan dari kelas bila kolom judgement tidak ada
            jc = t["jdg"]
            if jc not in has and c in has:
                out[jc] = to_jdg(frame[c])

    # ---- Validasi baris
    bad_ts = out["measured_at"].isna()
    tool_cols = ([m["column"] for t in tools() for m in t["metrics"]]
                 + [t["jdg"] for t in tools() if t.get("jdg")]
                 + [t["class"] for t in tools() if t.get("class")])
    empty = out[tool_cols].isna().all(axis=1) & out["total_status_cam"].isna()
    skip = bad_ts | empty
    for idx in out.index[skip][:5]:
        reason = "tanggal/waktu tidak valid" if bad_ts[idx] else "tidak ada nilai tool"
        res.skipped_examples.append(f"baris {int(out.at[idx, 'line_no'])}: {reason}")
    res.rows_skipped = int(skip.sum())
    out = out[~skip].copy()

    # ---- Klasifikasi format
    core_tools = [t for t in tools() if not t.get("optional")]
    core_values = [m["column"] for t in core_tools for m in t["metrics"]]
    value_mapped = [c for c in core_values if c in res.mapped]
    jdg_mapped = [t["jdg"] for t in core_tools if t.get("jdg") and t["jdg"] in res.mapped]
    if not value_mapped and jdg_mapped:
        res.fmt = "Hasil saja (format CSV lama)"
    elif len(value_mapped) >= 0.8 * len(core_values):
        res.fmt = "Lengkap (nilai + judgement 20 tool)"
    else:
        res.fmt = f"Parsial ({len(value_mapped)}/{len(core_values)} kolom nilai)"

    for t in tools():
        cols = [m["column"] for m in t["metrics"]] + [c for c in (t.get("jdg"), t.get("class")) if c]
        if not any(c in res.mapped for c in cols):
            res.missing_tools.append(t["label"] + (" (opsional)" if t.get("optional") else ""))

    res.df = out.reset_index(drop=True)
    return res
