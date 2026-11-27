"""Collector otomatis: pantau folder output FTP kamera dan ingest file CSV/TXT/XLSX baru tanpa drag & drop.

    python cli.py watch [--dir D:/FTP/Line4] [--interval 30] [--once] [--text]

Folder kamera hanya DIBACA: tidak ada file yang dipindah, diubah, atau dihapus (website read-only).

Alur tiap scan:
1. Daftar file .csv/.txt/.xlsx/.xlsm yang cocok pola COLLECTOR_PATTERN (file tersembunyi/sementara dilewati),
   urut dari yang paling lama diubah supaya baseline analisa terbentuk berurutan.
2. Hash SHA-256 dicocokkan ke tabel `uploads`: status done -> dilewati; failed -> dilewati kecuali
   --retry-failed (atau kegagalan karena proses terputus); processing milik proses lain -> ditunda.
3. File harus stabil: ukuran & waktu ubah tidak berubah selama COLLECTOR_STABLE_SECONDS dan file bisa dibuka
   (tidak dikunci server FTP). File yang masih ditulis dicek lagi pada scan berikutnya.
4. File disalin ke folder sementara (snapshot) lalu `run_ingest()` dijalankan atas salinan itu: parse, simpan
   ke MySQL (duplikat per baris dilewati lewat row_hash), auto analysis R1-R9. Baris `uploads` dibuat collector
   (source='collector', stored_path = path asli) sehingga tampil di Riwayat Upload seperti upload manual.
5. File harian yang terus bertambah (isi lama = awalan isi baru) memperbarui baris upload yang sama, sehingga
   Riwayat Upload tidak dibanjiri satu baris baru tiap scan.
"""
from __future__ import annotations

import fnmatch
import hashlib
import json
import os
import shutil
import tempfile
import time
from dataclasses import dataclass, field
from pathlib import Path
from typing import Callable

from . import emit

EXTENSIONS = (".csv", ".txt", ".xlsx", ".xlsm")
SOURCE = "collector"
LOCK_NAME = "cam_analyzer.collector"
# Baris 'processing' milik proses lain yang tidak diperbarui selama ini dianggap proses yang sudah mati.
STALE_PROCESSING_SECONDS = 30 * 60
# Pesan error dengan awalan ini = proses terputus (bukan kesalahan isi file) -> otomatis dicoba lagi.
RETRYABLE_PREFIX = "Proses tidak selesai"
MAX_STORED_PATH = 500
_PER_FILE_NOTES = ("writing", "busy", "failed")
_CLOCK_SLACK = 0.05  # toleransi pembulatan timer saat membandingkan lama file stabil

Signature = tuple  # (ukuran byte, waktu ubah ns)


class FolderUnavailable(RuntimeError):
    pass


class DatabaseUnavailable(RuntimeError):
    pass


@dataclass
class CollectorOptions:
    folder: Path
    interval: float = 30.0
    stable_seconds: float = 5.0
    recursive: bool = False
    patterns: tuple = ("*",)
    retry_failed: bool = False
    analyze: bool = True


@dataclass
class Candidate:
    path: Path
    key: str
    sig: Signature
    digest: str


# --------------------------------------------------------------------------- helper murni (diuji tanpa DB)

def split_patterns(text: str | None) -> tuple:
    parts = [p.strip() for p in (text or "").replace(",", ";").split(";")]
    return tuple(p for p in parts if p) or ("*",)


def signature(path: Path) -> Signature | None:
    try:
        st = os.stat(path)
    except OSError:
        return None
    return (st.st_size, st.st_mtime_ns)


def list_candidates(folder: Path, patterns=("*",), recursive: bool = False) -> list[Path]:
    """File kamera di folder, urut waktu ubah (lama dulu) lalu nama."""
    pats = [p.lower() for p in patterns] or ["*"]
    found: list[tuple[int, str, Path]] = []

    def consider(dirpath: str, name: str) -> None:
        low = name.lower()
        if low.startswith((".", "~")) or not low.endswith(EXTENSIONS):
            return  # file tersembunyi, file kunci Excel (~$...), atau bukan format kamera
        if not any(fnmatch.fnmatchcase(low, p) for p in pats):
            return
        p = Path(dirpath) / name
        sig = signature(p)
        if sig is not None:
            found.append((sig[1], low, p))

    if recursive:
        for dirpath, dirnames, filenames in os.walk(folder):
            dirnames[:] = sorted(d for d in dirnames if not d.startswith("."))
            for name in filenames:
                consider(dirpath, name)
    else:
        with os.scandir(folder) as it:
            for entry in it:
                try:
                    is_file = entry.is_file()
                except OSError:
                    continue
                if is_file:
                    consider(str(folder), entry.name)
    found.sort(key=lambda t: (t[0], t[1]))
    return [p for _, _, p in found]


def hash_file(path: Path, prefix: int | None = None) -> tuple[str, str | None]:
    """SHA-256 seluruh file, plus SHA-256 dari `prefix` byte pertama (untuk mengenali file yang bertambah)."""
    h = hashlib.sha256()
    prefix_hex = None
    with open(path, "rb") as f:
        if prefix is not None and prefix > 0:
            left = prefix
            while left > 0:
                chunk = f.read(min(1 << 20, left))
                if not chunk:
                    break
                h.update(chunk)
                left -= len(chunk)
            if left == 0:
                prefix_hex = h.copy().hexdigest()
        for chunk in iter(lambda: f.read(1 << 20), b""):
            h.update(chunk)
    return h.hexdigest(), prefix_hex


def is_retryable_error(message: str | None) -> bool:
    return bool(message) and str(message).startswith(RETRYABLE_PREFIX)


def classify_hash(rows: list[dict], own_path: str, retry_failed: bool = False,
                  stale_after: float = STALE_PROCESSING_SECONDS) -> tuple[str, dict | None]:
    """Keputusan untuk file berdasar baris `uploads` yang hash-nya sama.

    'done'   -> sudah pernah diproses sampai selesai, lewati.
    'busy'   -> sedang diproses proses lain (mis. upload manual yang sedang berjalan), tunda.
    'failed' -> pernah gagal karena isi file; lewati kecuali retry_failed.
    'new'    -> proses."""
    for r in rows:
        if r.get("status") == "done":
            return "done", r
    for r in rows:
        if r.get("status") == "processing" and r.get("stored_path") != own_path:
            age = r.get("age")
            if age is not None and float(age) < stale_after:
                return "busy", r
    if not retry_failed:
        for r in rows:
            if r.get("status") == "failed" and not is_retryable_error(r.get("error_message")):
                return "failed", r
    return "new", None


def reusable_upload(prev: dict | None, size: int, digest: str, prefix_hex: str | None) -> bool:
    """Baris upload terakhir dari path yang sama dipakai lagi bila isinya lanjutan dari file itu:
    file bertambah (isi lama = awalan isi baru), atau proses sebelumnya untuk isi yang sama gagal/terputus."""
    if not prev:
        return False
    if prev.get("status") in ("failed", "processing") and prev.get("file_hash") == digest:
        return True
    prev_size = int(prev.get("file_size") or 0)
    return 0 < prev_size < size and prefix_hex is not None and prefix_hex == prev.get("file_hash")


def stored_path_of(path: Path) -> str:
    return os.path.abspath(str(path))[:MAX_STORED_PATH]


def _fmt_int(n) -> str:
    return f"{int(n or 0):,}".replace(",", ".")


def _fmt_size(n: int) -> str:
    return f"{n / 1024:.1f} KB" if n < 1024 * 1024 else f"{n / 1024 / 1024:.1f} MB"


def _first_line(text, limit: int = 300) -> str:
    lines = str(text or "").strip().splitlines()
    return lines[0][:limit] if lines else ""


class StabilityTracker:
    """Ingat (ukuran, waktu ubah) tiap file; stabil bila tidak berubah minimal `stable_seconds`.
    Pada mode watch pengamatan scan sebelumnya ikut dihitung, jadi file lama tidak perlu ditunggu lagi."""

    def __init__(self, stable_seconds: float, clock: Callable[[], float] = time.monotonic) -> None:
        self.stable_seconds = float(stable_seconds)
        self.clock = clock
        self._seen: dict[str, tuple[Signature, float]] = {}

    def observe(self, key: str, sig: Signature) -> bool:
        now = self.clock()
        prev = self._seen.get(key)
        if prev is None or prev[0] != sig:
            self._seen[key] = (sig, now)
            return self.stable_seconds <= 0
        return now - prev[1] >= self.stable_seconds - _CLOCK_SLACK

    def remaining(self, key: str) -> float:
        prev = self._seen.get(key)
        if prev is None:
            return self.stable_seconds
        return max(0.0, self.stable_seconds - (self.clock() - prev[1]))

    def forget(self, key: str) -> None:
        self._seen.pop(key, None)

    def prune(self, keep: set) -> None:
        for k in [k for k in self._seen if k not in keep]:
            del self._seen[k]


# --------------------------------------------------------------------------- akses tabel uploads (MySQL)

def _loads(text, default):
    if not text:
        return default
    try:
        val = json.loads(text)
    except (TypeError, ValueError):
        return default
    return val if isinstance(val, type(default)) else default


class UploadStore:
    """Query `uploads` yang dipakai collector. Koneksi autocommit supaya selalu melihat data terbaru
    (run_ingest menulis lewat koneksinya sendiri). GET_LOCK mencegah dua collector memproses bersamaan."""

    def __init__(self, conn) -> None:
        from .db import query_one

        self.conn = conn
        self.conn.autocommit(True)
        self._lock_held = False
        self.has_source = query_one(conn, "SHOW COLUMNS FROM uploads LIKE 'source'") is not None
        db = query_one(conn, "SELECT DATABASE() AS db") or {}
        self.lock_name = f"{LOCK_NAME}.{db.get('db') or ''}"[:64]

    @classmethod
    def open(cls) -> "UploadStore":
        from .db import connect

        try:
            conn = connect()
        except Exception as exc:  # noqa: BLE001
            raise DatabaseUnavailable(f"Gagal koneksi ke MySQL: {exc}") from exc
        try:
            return cls(conn)
        except Exception as exc:  # noqa: BLE001
            conn.close()
            raise DatabaseUnavailable(f"Tabel uploads tidak bisa dibaca (sudah php artisan migrate?): {exc}") from exc

    def close(self) -> None:
        try:
            self.release_lock()
        except Exception:  # noqa: BLE001
            pass
        try:
            self.conn.close()
        except Exception:  # noqa: BLE001
            pass

    def acquire_lock(self) -> bool:
        from .db import query_one

        row = query_one(self.conn, "SELECT GET_LOCK(%s, 0) AS ok", (self.lock_name,))
        self._lock_held = bool(row and row.get("ok") == 1)
        return self._lock_held

    def release_lock(self) -> None:
        from .db import query_one

        if self._lock_held:
            query_one(self.conn, "SELECT RELEASE_LOCK(%s) AS ok", (self.lock_name,))
            self._lock_held = False

    def rows_for_hash(self, digest: str) -> list[dict]:
        from .db import query_all

        return query_all(self.conn, "SELECT id, status, stored_path, error_message, "
                                    "TIMESTAMPDIFF(SECOND, updated_at, NOW()) AS age "
                                    "FROM uploads WHERE file_hash=%s ORDER BY id DESC", (digest,))

    def last_for_path(self, stored_path: str) -> dict | None:
        from .db import query_one

        cond = "source=%s AND " if self.has_source else ""
        params = ((SOURCE,) if self.has_source else ()) + (stored_path,)
        return query_one(self.conn, "SELECT id, status, file_size, file_hash FROM uploads "
                                    f"WHERE {cond}stored_path=%s ORDER BY id DESC LIMIT 1", params)

    def create(self, original_name: str, stored_path: str, size: int, digest: str) -> int:
        cols = ["original_name", "stored_path", "file_size", "file_hash", "status"]
        vals = [original_name[:250], stored_path, int(size), digest, "processing"]
        if self.has_source:
            cols.append("source")
            vals.append(SOURCE)
        with self.conn.cursor() as cur:
            cur.execute(f"INSERT INTO uploads ({', '.join(cols)}, created_at, updated_at) "
                        f"VALUES ({', '.join(['%s'] * len(cols))}, NOW(), NOW())", vals)
            return int(cur.lastrowid)

    def reopen(self, upload_id: int, size: int, digest: str) -> None:
        from .db import execute

        execute(self.conn, "UPDATE uploads SET status='processing', file_size=%s, file_hash=%s, error_message=NULL, "
                           "updated_at=NOW() WHERE id=%s", (int(size), digest, upload_id))

    def get(self, upload_id: int) -> dict | None:
        from .db import query_one

        return query_one(self.conn, "SELECT id, status, rows_valid, rows_inserted, rows_duplicate, prod_dates, "
                                    "error_message FROM uploads WHERE id=%s", (upload_id,))

    def finish_reuse(self, upload_id: int, note: str) -> tuple[int, int]:
        """Setelah baris upload dipakai ulang: hitung ulang jumlah baris milik upload ini (kumulatif) dan
        tambahkan catatan ke log tersimpan. Mengembalikan (rows_inserted, rows_duplicate)."""
        from .db import execute, query_one

        row = query_one(self.conn, "SELECT rows_valid, summary, log FROM uploads WHERE id=%s", (upload_id,)) or {}
        n = int((query_one(self.conn, "SELECT COUNT(*) AS n FROM parts WHERE upload_id=%s", (upload_id,))
                 or {}).get("n") or 0)
        dup = max(0, int(row.get("rows_valid") or 0) - n)
        summary = _loads(row.get("summary"), {})
        if summary:
            summary["rows_inserted"] = n
            summary["rows_duplicate"] = dup
        log = _loads(row.get("log"), [])
        log.append({"ts": time.strftime("%H:%M:%S"), "level": "info", "msg": note})
        execute(self.conn, "UPDATE uploads SET rows_inserted=%s, rows_duplicate=%s, summary=%s, log=%s WHERE id=%s",
                (n, dup, emit.dumps(summary) if summary else row.get("summary"), emit.dumps(log), upload_id))
        return n, dup

    def mark_failed(self, upload_id: int, message: str) -> None:
        from .db import execute

        execute(self.conn, "UPDATE uploads SET status='failed', error_message=%s, updated_at=NOW() "
                           "WHERE id=%s AND status='processing'", (message[:5000], upload_id))


def _default_ingest(path: str, upload_id: int, original_name: str, analyze: bool) -> int:
    from .ingest import run_ingest

    return run_ingest(path, upload_id, original_name, analyze=analyze)


# --------------------------------------------------------------------------- collector

@dataclass
class _Report:
    dir: str
    found: int = 0
    skipped_done: int = 0
    skipped_failed: int = 0
    busy: int = 0
    writing: int = 0
    ingested: list = field(default_factory=list)
    failed: list = field(default_factory=list)
    locked: bool = False

    def message(self) -> str:
        if self.locked:
            return "Scan dilewati: collector lain sedang memproses."
        if not self.found:
            return "Scan selesai: belum ada file kamera di folder."
        parts = [(len(self.ingested), "diproses"), (len(self.failed), "gagal"),
                 (self.skipped_done, "sudah pernah diproses"), (self.skipped_failed, "dilewati karena pernah gagal"),
                 (self.busy, "sedang diproses proses lain"), (self.writing, "masih ditulis")]
        detail = ", ".join(f"{n} {label}" for n, label in parts if n)
        return f"Scan selesai: {self.found} file" + (f" — {detail}." if detail else ".")

    def as_dict(self) -> dict:
        out = dict(self.__dict__)
        out["message"] = self.message()
        return out


class FolderCollector:
    def __init__(self, opts: CollectorOptions, *, store_factory: Callable[[], UploadStore] | None = None,
                 ingest: Callable[[str, int, str, bool], int] | None = None,
                 sleep: Callable[[float], None] = time.sleep, clock: Callable[[], float] = time.monotonic,
                 log=None) -> None:
        self.opts = opts
        self.store_factory = store_factory or UploadStore.open
        self.ingest = ingest or _default_ingest
        self.sleep = sleep
        self.log = log or emit
        self.tracker = StabilityTracker(opts.stable_seconds, clock)
        self.known: dict[str, tuple[Signature, str]] = {}  # path -> (signature, alasan final): tidak di-hash ulang
        self._said: set = set()
        self._reported = False
        self.scans = 0

    # ---- logging sekali per kejadian (mode watch tidak membanjiri log tiap scan)
    def _once(self, key, level: str, msg: str) -> None:
        if key in self._said:
            return
        self._said.add(key)
        getattr(self.log, level)(msg)

    # ---- satu kali scan
    def scan_once(self) -> dict:
        folder = Path(self.opts.folder)
        rep = _Report(dir=str(folder))
        self.scans += 1
        if not folder.is_dir():
            raise FolderUnavailable(f"Folder tidak ditemukan / tidak bisa diakses: {folder}")
        try:
            files = list_candidates(folder, self.opts.patterns, self.opts.recursive)
        except OSError as exc:
            raise FolderUnavailable(f"Folder tidak bisa dibaca: {folder} ({exc})") from exc
        rep.found = len(files)
        keys = {str(p) for p in files}
        self.tracker.prune(keys)
        self.known = {k: v for k, v in self.known.items() if k in keys}
        self._said = {k for k in self._said
                      if not (isinstance(k, tuple) and k[0] in _PER_FILE_NOTES and k[1] not in keys)}
        if not files:
            return rep.as_dict()

        store = self.store_factory()
        try:
            if not store.acquire_lock():
                rep.locked = True
                self._once("locked", "warn", "Collector lain sedang memproses folder — scan ini dilewati.")
                return rep.as_dict()
            self._said.discard("locked")
            pending = self._triage(store, files, rep)
            for cand in self._wait_stable(pending, rep):
                self._process(store, cand, rep)
        finally:
            store.close()
        return rep.as_dict()

    def _skip(self, state: str, row: dict | None, path: Path, sig: Signature, rep: _Report) -> bool:
        """Terapkan hasil classify_hash. True bila file dilewati."""
        key = str(path)
        if state == "done":
            self.known[key] = (sig, "skipped_done")
            rep.skipped_done += 1
        elif state == "busy":
            rep.busy += 1
            self._once(("busy", key, row["id"]), "info",
                       f"{path.name}: sedang diproses di upload #{row['id']}, dicek lagi nanti.")
        elif state == "failed":
            self.known[key] = (sig, "skipped_failed")
            rep.skipped_failed += 1
            err = _first_line(row.get("error_message"), 160) or "-"
            self._once(("failed", key, sig), "warn",
                       f"{path.name}: pernah gagal diproses (upload #{row['id']}: {err}). Dilewati — hapus baris "
                       "itu di Riwayat Upload atau jalankan dengan --retry-failed untuk mencoba lagi.")
        else:
            return False
        return True

    def _writing(self, key: str, name: str, why: str, rep: _Report) -> None:
        rep.writing += 1
        self._once(("writing", key), "info", f"{name}: {why}, dicek lagi pada scan berikutnya.")

    def _triage(self, store, files: list[Path], rep: _Report) -> list[Candidate]:
        pending: list[Candidate] = []
        for path in files:
            key = str(path)
            sig = signature(path)
            if sig is None:
                continue
            final = self.known.get(key)
            if final and final[0] == sig:
                setattr(rep, final[1], getattr(rep, final[1]) + 1)
                continue
            try:
                digest, _ = hash_file(path)
            except OSError:
                self.tracker.forget(key)
                self._writing(key, path.name, "belum bisa dibaca (masih dipakai proses lain)", rep)
                continue
            state, row = classify_hash(store.rows_for_hash(digest), stored_path_of(path), self.opts.retry_failed)
            if not self._skip(state, row, path, sig, rep):
                pending.append(Candidate(path, key, sig, digest))
        return pending

    def _wait_stable(self, pending: list[Candidate], rep: _Report) -> list[Candidate]:
        ready, waiting = [], []
        for c in pending:
            (ready if self.tracker.observe(c.key, c.sig) else waiting).append(c)
        if waiting:
            delay = max(self.tracker.remaining(c.key) for c in waiting)
            if delay > 0:
                self.sleep(delay)
            for c in waiting:
                sig = signature(c.path)
                if sig is not None and self.tracker.observe(c.key, sig) and sig == c.sig:
                    ready.append(c)
                else:
                    self._writing(c.key, c.path.name, "ukuran masih berubah (sedang ditulis)", rep)
        order = {c.key: i for i, c in enumerate(pending)}
        return sorted(ready, key=lambda c: order[c.key])

    def _process(self, store, cand: Candidate, rep: _Report) -> None:
        name = cand.path.name
        own = stored_path_of(cand.path)
        tmpdir = Path(tempfile.mkdtemp(prefix="cam_collector_"))
        snap = tmpdir / name
        try:
            try:
                shutil.copyfile(cand.path, snap)
            except OSError as exc:
                self._writing(cand.key, name, f"gagal disalin ({exc})", rep)
                return
            if signature(cand.path) != cand.sig:
                self.tracker.forget(cand.key)
                self._writing(cand.key, name, "berubah saat disalin", rep)
                return
            size = snap.stat().st_size
            prev = store.last_for_path(own)
            prev_size = int(prev.get("file_size") or 0) if prev else 0
            digest, prefix_hex = hash_file(snap, prev_size if 0 < prev_size < size else None)
            if digest != cand.digest:  # isi berubah tanpa mengubah ukuran/waktu (jarang) -> cek ulang
                state, row = classify_hash(store.rows_for_hash(digest), own, self.opts.retry_failed)
                if self._skip(state, row, cand.path, cand.sig, rep):
                    return

            reuse = reusable_upload(prev, size, digest, prefix_hex)
            if reuse:
                upload_id = int(prev["id"])
                store.reopen(upload_id, size, digest)
                what = "bertambah sejak diproses sebelumnya" if prev_size < size else "diproses ulang"
                self.log.info(f"Collector: {name} ({_fmt_size(size)}) {what} — memperbarui upload #{upload_id}.")
            else:
                if prev and prev.get("status") == "processing":  # sisa proses yang terputus, isinya sudah berganti
                    store.mark_failed(int(prev["id"]), f"{RETRYABLE_PREFIX}: proses terputus dan file sudah berganti "
                                                       "isi sebelum sempat diproses ulang.")
                upload_id = store.create(name, own, size, digest)
                self.log.info(f"Collector: file baru {name} ({_fmt_size(size)}) — upload #{upload_id}.")

            try:
                code = self.ingest(str(snap), upload_id, name, self.opts.analyze)
            except KeyboardInterrupt:
                store.mark_failed(upload_id, f"{RETRYABLE_PREFIX}: collector dihentikan saat memproses file. "
                                             "File diproses ulang otomatis pada scan berikutnya.")
                raise
            except Exception as exc:  # noqa: BLE001
                code = 1
                store.mark_failed(upload_id, f"Kesalahan collector: {type(exc).__name__}: {exc}")

            row = store.get(upload_id) or {}
            if code == 0 and row.get("status") == "done":
                new_rows = int(row.get("rows_inserted") or 0)
                total, dup = new_rows, int(row.get("rows_duplicate") or 0)
                if reuse:
                    total, dup = store.finish_reuse(upload_id, f"Collector: data lanjutan dari {name} disimpan ke "
                                                               f"upload ini ({_fmt_int(new_rows)} baris baru).")
                self.known[cand.key] = (cand.sig, "skipped_done")
                self._said.discard(("writing", cand.key))
                item = {"file": name, "upload_id": upload_id, "ok": True, "mode": "update" if reuse else "new",
                        "rows_valid": int(row.get("rows_valid") or 0), "rows_new": new_rows,
                        "rows_inserted": total, "rows_duplicate": dup, "prod_dates": row.get("prod_dates") or ""}
                rep.ingested.append(item)
                self.log.ok(f"Collector: {name} → upload #{upload_id} selesai: {_fmt_int(item['rows_valid'])} baris "
                            f"valid, {_fmt_int(new_rows)} baris baru"
                            + (f" (total {_fmt_int(total)} baris di upload ini)." if reuse else "."))
                return

            if row.get("status") == "processing":
                store.mark_failed(upload_id, f"{RETRYABLE_PREFIX}: engine berhenti tanpa hasil (exit {code}). "
                                             "Dicoba lagi pada scan berikutnya.")
                row = store.get(upload_id) or row
            err = _first_line(row.get("error_message")) or f"exit {code}"
            if not is_retryable_error(err):
                self.known[cand.key] = (cand.sig, "skipped_failed")
            rep.failed.append({"file": name, "upload_id": upload_id, "ok": False, "error": err})
            self.log.error(f"Collector: {name} gagal diproses (upload #{upload_id}): {err}")
        finally:
            shutil.rmtree(tmpdir, ignore_errors=True)

    # ---- loop
    def run(self, once: bool = False) -> int:
        o = self.opts
        self.log.info(f"Collector memantau {o.folder} — pola {'; '.join(o.patterns)}"
                      + (", termasuk subfolder" if o.recursive else "")
                      + f", file harus stabil {o.stable_seconds:g} detik"
                      + ("" if once else f", scan tiap {o.interval:g} detik") + ".")
        while True:
            try:
                rep = self.scan_once()
            except (FolderUnavailable, DatabaseUnavailable) as exc:
                if once:
                    self.log.error(str(exc))
                    emit.result({"ok": False, "collector": True, "error": str(exc)})
                    return 2 if isinstance(exc, FolderUnavailable) else 3
                self._once(("down", str(exc)), "error", f"{exc} — dicoba lagi tiap {o.interval:g} detik.")
            except Exception as exc:  # noqa: BLE001 - mode watch tidak boleh mati karena gangguan sesaat
                if once:
                    raise
                self._once(("down", str(exc)), "error", f"Scan gagal: {type(exc).__name__}: {exc} — dicoba lagi "
                                                         f"tiap {o.interval:g} detik.")
            else:
                self._said = {k for k in self._said if not (isinstance(k, tuple) and k[0] == "down")}
                if once or not self._reported or rep["ingested"] or rep["failed"]:
                    (self.log.warn if rep["failed"] else self.log.info)(rep["message"])
                    self._reported = True
                if once:
                    emit.result({"ok": not rep["failed"], "collector": True, **rep})
                    return 1 if rep["failed"] else 0
            self.sleep(o.interval)
