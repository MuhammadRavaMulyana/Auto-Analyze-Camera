"""Collector: file hasil kamera -> MySQL (tabel parts) + jalankan auto analysis.

Dipanggil Laravel:  python cli.py ingest --file <path> --upload-id <id> --original-name <nama>
Output stdout berupa NDJSON (log, progress, result) yang di-stream ke browser.
"""
from __future__ import annotations

import hashlib
import json
import time
import traceback
from pathlib import Path

import numpy as np
import pandas as pd

from . import emit, sequence
from . import shift as shiftmod
from .config import tools
from .db import connect, execute, query_one
from .parser import ParseError, parse_file

CONTEXT_COLS = ["line_no", "measured_at", "prod_date", "shift", "model", "program_rev", "counter", "jig_no",
                "image_file"]
RESULT_COLS = ["set_no", "set_inferred", "front_result", "rear_result", "total_status", "total_status_cam",
               "logic_mismatch", "exec_violation"]
INT_COLS = {"line_no", "shift", "counter", "jig_no", "set_no", "set_inferred", "logic_mismatch"}


def tool_cols() -> tuple[list[str], list[str], list[str]]:
    values, jdgs, classes = [], [], []
    for t in tools():
        values += [m["column"] for m in t["metrics"]]
        if t.get("class"):
            classes.append(t["class"])
        if t.get("jdg"):
            jdgs.append(t["jdg"])
    return values, jdgs, classes


def db_columns() -> list[str]:
    values, jdgs, classes = tool_cols()
    return ["upload_id"] + CONTEXT_COLS + values + classes + jdgs + RESULT_COLS + ["row_hash"]


class Collector:
    """Log ke stdout (NDJSON) sekaligus disimpan ke uploads.log."""

    def __init__(self) -> None:
        self.lines: list[dict] = []

    def log(self, msg: str, level: str = "info") -> None:
        emit.log(msg, level)
        self.lines.append({"ts": time.strftime("%H:%M:%S"), "level": level, "msg": msg})

    def info(self, msg: str) -> None:
        self.log(msg, "info")

    def ok(self, msg: str) -> None:
        self.log(msg, "ok")

    def warn(self, msg: str) -> None:
        self.log(msg, "warn")

    def error(self, msg: str) -> None:
        self.log(msg, "error")


def file_sha256(path: Path) -> str:
    h = hashlib.sha256()
    with open(path, "rb") as f:
        for chunk in iter(lambda: f.read(1 << 20), b""):
            h.update(chunk)
    return h.hexdigest()


def _fmt_int(n) -> str:
    return f"{int(n):,}".replace(",", ".")


def _row_hashes(df: pd.DataFrame) -> list[str]:
    values, jdgs, classes = tool_cols()
    cols = ["measured_at", "model", "counter", "jig_no", "image_file"] + values + jdgs + classes
    parts = []
    for c in cols:
        s = df[c]
        if c == "measured_at":
            parts.append(s.dt.strftime("%Y-%m-%d %H:%M:%S").fillna("").tolist())
        elif s.dtype.kind == "f":
            parts.append([("" if (v is None or v != v) else f"{v:.6g}") for v in s.tolist()])
        else:
            parts.append([("" if (v is None or v is pd.NA or (isinstance(v, float) and v != v)) else str(v))
                          for v in s.tolist()])
    out = []
    for row in zip(*parts):
        out.append(hashlib.sha1("|".join(row).encode("utf-8")).hexdigest())
    return out


def _column_values(s: pd.Series, col: str) -> list:
    if col == "measured_at":
        return [None if pd.isna(v) else v for v in s.dt.strftime("%Y-%m-%d %H:%M:%S").tolist()]
    if col == "prod_date":
        return [None if v is None or v is pd.NaT else v.isoformat() for v in s.tolist()]
    out = []
    is_int = col in INT_COLS or col.endswith("_jdg")
    for v in s.tolist():
        if v is None or v is pd.NA:
            out.append(None)
            continue
        if isinstance(v, float):
            if v != v:
                out.append(None)
                continue
            out.append(int(round(v)) if is_int else float(v))
            continue
        if isinstance(v, (np.integer,)):
            out.append(int(v))
            continue
        if isinstance(v, (np.floating,)):
            fv = float(v)
            out.append(None if fv != fv else (int(round(fv)) if is_int else fv))
            continue
        out.append(v)
    return out


def _result_class(df: pd.DataFrame) -> pd.Series:
    okstar = (df["front_result"] == "OK*") | (df["rear_result"] == "OK*")
    out = pd.Series("unknown", index=df.index, dtype="object")
    out[df["total_status"] == "NG"] = "NG"
    out[(df["total_status"] == "OK") & ~okstar] = "OK"
    out[(df["total_status"] == "OK") & okstar] = "OK*"
    return out


def run_ingest(file_path: str, upload_id: int | None = None, original_name: str | None = None,
               analyze: bool = True) -> int:
    t0 = time.perf_counter()
    log = Collector()
    path = Path(file_path)
    original_name = original_name or path.name
    conn = None
    try:
        conn = connect()
    except Exception as exc:  # noqa: BLE001
        log.error(f"Gagal koneksi ke MySQL: {exc}")
        emit.result({"ok": False, "error": f"Gagal koneksi ke MySQL: {exc}"})
        return 3

    try:
        if not path.exists():
            raise ParseError(f"File tidak ditemukan: {path}")
        size = path.stat().st_size
        digest = file_sha256(path)
        if upload_id is None:
            with conn.cursor() as cur:
                cur.execute(
                    "INSERT INTO uploads (original_name, stored_path, file_size, file_hash, status, created_at, "
                    "updated_at) VALUES (%s,%s,%s,%s,'processing',NOW(),NOW())",
                    (original_name, str(path), size, digest),
                )
                upload_id = cur.lastrowid
            conn.commit()

        log.info(f"Menerima file '{original_name}' ({size / 1024:.1f} KB) — upload #{upload_id}")
        emit.progress(5, "Membaca file")
        prev = query_one(conn, "SELECT id, created_at FROM uploads WHERE file_hash=%s AND id<>%s AND status='done' "
                               "ORDER BY id DESC LIMIT 1", (digest, upload_id))
        if prev:
            log.warn(f"File identik pernah diupload (upload #{prev['id']}, {prev['created_at']}). "
                     "Baris yang sama akan dilewati sebagai duplikat.")

        # ---------------- Parse
        res = parse_file(path, original_name)
        delim_name = {",": "koma", ";": "titik koma", "\t": "TAB", "|": "pipe"}.get(res.delimiter or "", "-")
        log.info(f"Tipe file {res.file_type.upper()}"
                 + (f", delimiter {delim_name}, encoding {res.encoding}" if res.delimiter else "")
                 + f", header di baris {res.header_line}.")
        log.info(f"Format terdeteksi: {res.fmt}.")
        log.info(f"Kolom terpetakan: {len(res.mapped)} kolom. Waktu dari {res.timestamp_mode}.")
        if res.decimal_comma:
            log.info("Desimal koma terdeteksi (mis. 12,345) — dikonversi ke titik.")
        for item in res.reinterpreted:
            log.warn(f"Kolom berisi OK/NG dibaca sebagai judgement: {item}")
        for w in res.warnings:
            log.warn(w)
        if res.legacy:
            log.info("Kolom format lama dikenali (tidak disimpan): " + ", ".join(res.legacy))
        core_missing = [m for m in res.missing_tools if "(opsional)" not in m]
        if core_missing:
            more = f" (+{len(core_missing) - 8} lainnya)" if len(core_missing) > 8 else ""
            log.warn(f"Tool tanpa kolom di file ({len(core_missing)}): " + ", ".join(core_missing[:8]) + more)
        if res.ignored:
            more = f" (+{len(res.ignored) - 6} lainnya)" if len(res.ignored) > 6 else ""
            log.info(f"Kolom diabaikan ({len(res.ignored)}): " + ", ".join(res.ignored[:6]) + more)
        if res.rows_skipped:
            log.warn(f"{_fmt_int(res.rows_skipped)} baris dilewati — " + "; ".join(res.skipped_examples[:3]))

        df = res.df
        if df.empty:
            raise ParseError("Tidak ada baris valid untuk disimpan.")
        log.ok(f"{_fmt_int(len(df))} baris valid dari {_fmt_int(res.rows_total)} baris data.")
        emit.progress(30, "Hitung shift & sequence")

        # ---------------- Shift & sequence
        prod, shift = shiftmod.assign(df["measured_at"])
        df["prod_date"] = prod
        df["shift"] = shift
        df = sequence.compute(df)
        df["upload_id"] = upload_id

        dmin, dmax = df["measured_at"].min(), df["measured_at"].max()
        log.info(f"Rentang data {dmin:%d-%m-%Y %H:%M:%S} s.d. {dmax:%d-%m-%Y %H:%M:%S}.")
        days = []
        for d, g in df.groupby("prod_date", sort=True):
            n1 = int((g["shift"] == 1).sum())
            n2 = int((g["shift"] == 2).sum())
            days.append({"date": d.isoformat(), "shift1": n1, "shift2": n2})
            log.info(f"Tanggal produksi {d:%d-%m-%Y}: Shift 1 = {_fmt_int(n1)} part, Shift 2 = {_fmt_int(n2)} part.")

        sets = df["set_no"].value_counts(dropna=False)
        set_counts = {str(k): int(sets.get(k, 0)) for k in (1, 2, 3, 4)}
        set_counts["-"] = int(df["set_no"].isna().sum())
        log.info("Routing SET: " + ", ".join(f"SET {k} = {_fmt_int(v)}" for k, v in set_counts.items() if k != "-")
                 + (f", tidak terbaca = {_fmt_int(set_counts['-'])}" if set_counts["-"] else ""))
        if int(df["set_inferred"].sum()):
            log.warn(f"SET {_fmt_int(df['set_inferred'].sum())} part disimpulkan dari tool AI yang jalan "
                     "(kolom routing tidak lengkap).")

        cls = _result_class(df)
        results = {k: int((cls == k).sum()) for k in ("OK", "OK*", "NG", "unknown")}
        log.info(f"Hasil hitung ulang: OK = {_fmt_int(results['OK'])}, OK* = {_fmt_int(results['OK*'])}, "
                 f"NG = {_fmt_int(results['NG'])}"
                 + (f", tidak dapat dihitung = {_fmt_int(results['unknown'])}" if results["unknown"] else ""))
        mism = int(df["logic_mismatch"].sum())
        viol = int(df["exec_violation"].notna().sum())
        if mism:
            log.warn(f"Audit logika (R9): {_fmt_int(mism)} part Total Status hitung ulang ≠ Total Status kamera.")
        if viol:
            log.warn(f"Execute Condition tidak sesuai urutan pada {_fmt_int(viol)} part.")

        # ---------------- Simpan ke MySQL
        emit.progress(45, "Menyimpan ke database")
        df["row_hash"] = _row_hashes(df)
        cols = db_columns()
        col_lists = [_column_values(df[c], c) for c in cols]
        rows = list(zip(*col_lists))
        sql = (f"INSERT IGNORE INTO parts ({', '.join(cols)}) "
               f"VALUES ({', '.join(['%s'] * len(cols))})")
        inserted = 0
        chunk = 1000
        with conn.cursor() as cur:
            for i in range(0, len(rows), chunk):
                inserted += cur.executemany(sql, rows[i:i + chunk]) or 0
                emit.progress(45 + 35 * min(1.0, (i + chunk) / max(1, len(rows))), "Menyimpan ke database")
        conn.commit()
        dup = len(rows) - inserted
        log.ok(f"Tersimpan ke MySQL: {_fmt_int(inserted)} baris baru"
               + (f", {_fmt_int(dup)} duplikat dilewati." if dup else "."))

        # ---------------- Auto analysis
        analysis_out = []
        if analyze:
            from . import analysis

            emit.progress(82, "Auto analysis")
            dates = sorted({d for d in df["prod_date"].tolist()})
            log.info("Menjalankan auto analysis (R1–R9) untuk " + ", ".join(f"{d:%d-%m-%Y}" for d in dates) + " ...")
            runs = analysis.analyze_dates(conn, dates, logger=log)
            # Tanggal sesudahnya memakai data ini sebagai baseline -> analisa ulang juga
            from datetime import timedelta

            from .config import settings as _settings
            from .db import query_all

            last = max(dates)
            horizon = last + timedelta(days=int(_settings()["analysis"]["baseline_days"]))
            later = [r["prod_date"] for r in query_all(
                conn, "SELECT DISTINCT prod_date FROM parts WHERE prod_date > %s AND prod_date <= %s ORDER BY prod_date",
                (last, horizon))]
            if later:
                log.info("Baseline berubah — analisa ulang tanggal sesudahnya: "
                         + ", ".join(f"{d:%d-%m-%Y}" for d in later))
                analysis.analyze_dates(conn, later)
            for r in runs:
                if r["model"] != "*":
                    continue
                analysis_out.append({k: r[k] for k in ("prod_date", "scope", "model", "status", "parts_count",
                                                       "anomaly_count")})

        mapping_doc = {
            "mapped": [{"key": k, "header": v} for k, v in res.mapped.items()],
            "ignored": res.ignored,
            "missing_tools": res.missing_tools,
            "legacy": res.legacy,
            "reinterpreted": res.reinterpreted,
        }
        summary = {
            "upload_id": upload_id,
            "file": original_name,
            "size": size,
            "format": res.fmt,
            "file_type": res.file_type,
            "delimiter": delim_name if res.delimiter else None,
            "encoding": res.encoding,
            "header_line": res.header_line,
            "timestamp_mode": res.timestamp_mode,
            "rows_total": res.rows_total,
            "rows_valid": int(len(df)),
            "rows_skipped": res.rows_skipped,
            "rows_duplicate": int(dup),
            "rows_inserted": int(inserted),
            "date_from": dmin.strftime("%Y-%m-%d %H:%M:%S"),
            "date_to": dmax.strftime("%Y-%m-%d %H:%M:%S"),
            "prod_days": days,
            "results": results,
            "sets": set_counts,
            "logic_mismatch": mism,
            "exec_violation": viol,
            "models": sorted({str(m) for m in df["model"].dropna().tolist()}),
            "program_revs": sorted({str(m) for m in df["program_rev"].dropna().tolist()}),
            "mapped_count": len(res.mapped),
            "missing_tools": res.missing_tools,
            "ignored": res.ignored,
            "analysis": analysis_out,
        }
        duration = int((time.perf_counter() - t0) * 1000)
        log.ok(f"Selesai dalam {duration / 1000:.1f} detik.")
        execute(conn,
                "UPDATE uploads SET status='done', detected_format=%s, rows_total=%s, rows_valid=%s, rows_skipped=%s, "
                "rows_duplicate=%s, rows_inserted=%s, date_from=%s, date_to=%s, prod_dates=%s, mapping=%s, "
                "summary=%s, log=%s, error_message=NULL, duration_ms=%s, updated_at=NOW() WHERE id=%s",
                (res.fmt[:80], res.rows_total, int(len(df)), res.rows_skipped, int(dup), int(inserted),
                 summary["date_from"], summary["date_to"], ",".join(d["date"] for d in days)[:255],
                 emit.dumps(mapping_doc), emit.dumps(summary), emit.dumps(log.lines), duration, upload_id))
        conn.commit()
        emit.progress(100, "Selesai")
        emit.result({"ok": True, "upload_id": upload_id, "summary": summary})
        return 0

    except ParseError as exc:
        log.error(str(exc))
        _fail(conn, upload_id, str(exc), log, t0)
        emit.result({"ok": False, "upload_id": upload_id, "error": str(exc)})
        return 2
    except Exception as exc:  # noqa: BLE001
        tb = traceback.format_exc(limit=3)
        log.error(f"Kesalahan tak terduga: {exc}")
        _fail(conn, upload_id, f"{exc}\n{tb}", log, t0)
        emit.result({"ok": False, "upload_id": upload_id, "error": str(exc)})
        return 1
    finally:
        if conn is not None:
            try:
                conn.close()
            except Exception:  # noqa: BLE001
                pass


def _fail(conn, upload_id, message: str, log: Collector, t0: float) -> None:
    if conn is None or upload_id is None:
        return
    try:
        conn.rollback()
        execute(conn, "UPDATE uploads SET status='failed', error_message=%s, log=%s, duration_ms=%s, "
                      "updated_at=NOW() WHERE id=%s",
                (message[:5000], json.dumps(log.lines, ensure_ascii=False),
                 int((time.perf_counter() - t0) * 1000), upload_id))
        conn.commit()
    except Exception:  # noqa: BLE001
        pass
