#!/usr/bin/env python
"""CLI engine analisis parameter kamera (dipanggil oleh Laravel, bisa juga manual).

  python cli.py check
  python cli.py ingest  --file data.csv [--upload-id 12] [--original-name nama.csv] [--no-analyze]
  python cli.py analyze --date 2026-11-25 [--date ...]   |   python cli.py analyze --all
  python cli.py export  --date 2026-11-25 --scope shift1|shift2|day [--model "*"] [--format xlsx|csv] --out f.xlsx
  python cli.py watch   [--dir D:/FTP/Line4] [--interval 30] [--once] [--retry-failed] [--text]

Output: NDJSON per baris ({"type": "log"|"progress"|"result", ...}); `watch --text` mencetak log teks biasa.
"""
from __future__ import annotations

import argparse
import re
import sys
import time
from datetime import datetime
from pathlib import Path

HERE = Path(__file__).resolve().parent
if str(HERE) not in sys.path:
    sys.path.insert(0, str(HERE))


def _parse_date(s: str):
    return datetime.strptime(s, "%Y-%m-%d").date()


def cmd_check(_args) -> int:
    from cam_analyzer import __version__, emit
    from cam_analyzer.db import connect, query_one

    info = {"engine": __version__, "python": sys.version.split()[0]}
    try:
        import numpy
        import openpyxl
        import pandas

        info.update({"pandas": pandas.__version__, "numpy": numpy.__version__, "openpyxl": openpyxl.__version__})
    except ImportError as exc:
        emit.result({"ok": False, "error": f"Library belum terpasang: {exc}", **info})
        return 1
    try:
        conn = connect()
        row = query_one(conn, "SELECT VERSION() AS v, (SELECT COUNT(*) FROM parts) AS parts")
        conn.close()
        info.update({"mysql": row["v"], "parts": row["parts"]})
    except Exception as exc:  # noqa: BLE001
        emit.result({"ok": False, "error": f"MySQL: {exc}", **info})
        return 3
    emit.result({"ok": True, **info})
    return 0


def cmd_ingest(args) -> int:
    from cam_analyzer.ingest import run_ingest

    return run_ingest(args.file, args.upload_id, args.original_name, analyze=not args.no_analyze)


def cmd_analyze(args) -> int:
    from cam_analyzer import analysis, emit
    from cam_analyzer.db import connect, query_all
    from cam_analyzer.ingest import Collector

    log = Collector()
    t0 = time.perf_counter()
    conn = connect()
    try:
        if args.all:
            dates = [r["prod_date"] for r in query_all(conn, "SELECT DISTINCT prod_date FROM parts ORDER BY prod_date")]
        else:
            dates = [_parse_date(d) for d in (args.date or [])]
        if not dates:
            emit.result({"ok": False, "error": "Tidak ada tanggal untuk dianalisis."})
            return 2
        log.info("Auto analysis untuk " + ", ".join(f"{d:%d-%m-%Y}" for d in dates))
        runs = analysis.analyze_dates(conn, dates, logger=log)
        out = [{k: r[k] for k in ("prod_date", "scope", "model", "status", "parts_count", "anomaly_count")}
               for r in runs]
        emit.result({"ok": True, "runs": out, "duration_ms": int((time.perf_counter() - t0) * 1000)})
        return 0
    finally:
        conn.close()


def cmd_export(args) -> int:
    from cam_analyzer import emit
    from cam_analyzer.db import connect
    from cam_analyzer.export import export_report

    t0 = time.perf_counter()
    conn = connect()
    try:
        emit.info(f"Membuat laporan {args.format.upper()} {args.scope} {args.date} ...")
        info = export_report(conn, _parse_date(args.date), args.scope, args.model, args.format, Path(args.out))
        info["duration_ms"] = int((time.perf_counter() - t0) * 1000)
        emit.result({"ok": True, **info})
        return 0
    finally:
        conn.close()


def cmd_watch(args) -> int:
    from cam_analyzer import emit
    from cam_analyzer.collector import CollectorOptions, FolderCollector, split_patterns
    from cam_analyzer.config import collector_config

    if args.text:
        emit.set_text_mode(True)
    cfg = collector_config()
    folder = Path(args.dir).expanduser().absolute() if args.dir else cfg["dir"]
    if folder is None:
        msg = "Folder belum ditentukan: isi COLLECTOR_DIR di .env atau gunakan --dir."
        emit.error(msg)
        emit.result({"ok": False, "collector": True, "error": msg})
        return 2
    opts = CollectorOptions(
        folder=folder,
        interval=max(1.0, args.interval) if args.interval is not None else cfg["interval"],
        stable_seconds=max(0.0, args.stable_seconds) if args.stable_seconds is not None else cfg["stable_seconds"],
        recursive=cfg["recursive"] if args.recursive is None else args.recursive,
        patterns=split_patterns(args.pattern if args.pattern is not None else cfg["pattern"]),
        retry_failed=args.retry_failed,
        analyze=not args.no_analyze,
    )
    try:
        return FolderCollector(opts).run(once=args.once)
    except KeyboardInterrupt:
        emit.warn("Collector dihentikan.")
        return 0


def cmd_trace_batch(args) -> int:
    from cam_analyzer import emit, trace
    from cam_analyzer.db import connect

    conn = connect()
    try:
        s = trace.run_batch(conn, args.batch_id)
        emit.result({"ok": True, "batch_id": args.batch_id, "summary": s})
        return 0
    finally:
        conn.close()


def cmd_trace_assign(args) -> int:
    from cam_analyzer import emit, trace
    from cam_analyzer.db import connect

    ids = [int(x) for x in re.split(r"[^0-9]+", args.file_ids or "") if x] if args.file_ids else []
    if args.file_id:
        ids.insert(0, args.file_id)
    if not ids:
        emit.error("butuh --file-id atau --file-ids")
        return 2
    conn = connect()
    try:
        # --file-ids selalu lewat jalur massal supaya hitungan (assigned/events) seragam
        if args.file_ids:
            r = trace.assign_pos_many(conn, ids, args.pos.upper())
        else:
            r = trace.assign_pos(conn, ids[0], args.pos.upper())
        emit.result({"ok": True, **r})
        return 0
    finally:
        conn.close()


def cmd_xlsx_render(args) -> int:
    from cam_analyzer import emit, xlsx_spec

    info = xlsx_spec.render_file(Path(args.spec), Path(args.out))
    emit.result({"ok": True, **info})
    return 0


def cmd_trace_export(args) -> int:
    from cam_analyzer import emit, trace
    from cam_analyzer.db import connect

    conn = connect()
    try:
        info = trace.export_tracking(conn, _parse_date(args.date), args.shift, Path(args.out))
        emit.result({"ok": True, **info})
        return 0
    finally:
        conn.close()


def main(argv=None) -> int:
    try:
        sys.stdout.reconfigure(encoding="utf-8")
    except (AttributeError, ValueError):
        pass
    p = argparse.ArgumentParser(prog="cam-analyzer", description="Engine auto analysis parameter kamera")
    sub = p.add_subparsers(dest="cmd", required=True)

    sub.add_parser("check", help="cek koneksi MySQL & library")

    pi = sub.add_parser("ingest", help="baca file kamera -> MySQL -> auto analysis")
    pi.add_argument("--file", required=True)
    pi.add_argument("--upload-id", type=int)
    pi.add_argument("--original-name")
    pi.add_argument("--no-analyze", action="store_true")

    pa = sub.add_parser("analyze", help="jalankan aturan R1-R9 per shift & harian")
    pa.add_argument("--date", action="append", help="tanggal produksi YYYY-MM-DD (boleh berulang)")
    pa.add_argument("--all", action="store_true", help="semua tanggal produksi di database")

    pe = sub.add_parser("export", help="export laporan per shift / harian")
    pe.add_argument("--date", required=True)
    pe.add_argument("--scope", required=True, choices=["shift1", "shift2", "day"])
    pe.add_argument("--model", default="*")
    pe.add_argument("--format", default="xlsx", choices=["xlsx", "csv"])
    pe.add_argument("--out", required=True)

    pw = sub.add_parser("watch", help="collector: pantau folder output FTP kamera, ingest file baru otomatis")
    pw.add_argument("--dir", help="folder yang dipantau (default COLLECTOR_DIR di .env)")
    pw.add_argument("--interval", type=float, help="jeda antar scan dalam detik (default COLLECTOR_INTERVAL = 30)")
    pw.add_argument("--once", action="store_true", help="scan sekali lalu keluar (untuk Task Scheduler / schedule:run)")
    pw.add_argument("--stable-seconds", type=float,
                    help="ukuran file harus tetap selama N detik sebelum diproses (default COLLECTOR_STABLE_SECONDS = 5)")
    pw.add_argument("--pattern", help="pola nama file, pisahkan dengan ; mis. 'L4_*.csv;L4_*.txt' (default *)")
    pw.add_argument("--recursive", action=argparse.BooleanOptionalAction, default=None,
                    help="ikut memindai subfolder (default COLLECTOR_RECURSIVE)")
    pw.add_argument("--retry-failed", action="store_true", help="proses ulang file yang sebelumnya gagal")
    pw.add_argument("--no-analyze", action="store_true", help="simpan data saja, tanpa auto analysis")
    pw.add_argument("--text", action="store_true", help="log teks biasa (terminal / file log), bukan NDJSON")

    tb = sub.add_parser("trace-batch", help="tracing log mesin: proses semua file dari 1 upload (trace_batches)")
    tb.add_argument("--batch-id", type=int, required=True)

    ta = sub.add_parser("trace-assign", help="tracing: tetapkan pos file yang belum bisa dikenali lalu proses ulang")
    ta.add_argument("--file-id", type=int)
    ta.add_argument("--file-ids", help="beberapa id sekaligus, dipisah koma")
    ta.add_argument("--pos", required=True, choices=["W1", "W2", "CBT", "PRV", "EW", "w1", "w2", "cbt", "prv", "ew"])

    tx = sub.add_parser("trace-export", help="tracing: export tabel tracking (format Log Tracking) ke Excel")
    tx.add_argument("--date", required=True, help="tanggal QR YYYY-MM-DD")
    tx.add_argument("--shift", type=int, choices=[1, 2])
    tx.add_argument("--out", required=True)

    xr = sub.add_parser("xlsx-render", help="render Excel dari spec JSON (dipakai Laravel untuk export tracking/checksheet)")
    xr.add_argument("--spec", required=True)
    xr.add_argument("--out", required=True)

    args = p.parse_args(argv)
    handlers = {"check": cmd_check, "ingest": cmd_ingest, "analyze": cmd_analyze, "export": cmd_export,
                "watch": cmd_watch, "trace-batch": cmd_trace_batch, "trace-assign": cmd_trace_assign,
                "trace-export": cmd_trace_export, "xlsx-render": cmd_xlsx_render}
    try:
        return handlers[args.cmd](args)
    except Exception as exc:  # noqa: BLE001
        from cam_analyzer import emit

        emit.error(f"{type(exc).__name__}: {exc}")
        emit.result({"ok": False, "error": str(exc)})
        return 1


if __name__ == "__main__":
    sys.exit(main())
