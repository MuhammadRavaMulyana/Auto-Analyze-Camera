"""Unit test collector folder FTP (tanpa database: tabel uploads dipalsukan di memori)."""
from __future__ import annotations

import hashlib
import sys
import tempfile
import unittest
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from cam_analyzer.collector import (  # noqa: E402
    RETRYABLE_PREFIX, CollectorOptions, FolderCollector, StabilityTracker, classify_hash, hash_file,
    list_candidates, reusable_upload, stored_path_of,
)


class FakeClock:
    def __init__(self):
        self.t = 0.0
        self.on_sleep = []

    def now(self):
        return self.t

    def sleep(self, dt):
        self.t += dt
        for fn in self.on_sleep:
            fn()


class FakeLog:
    def __init__(self):
        self.lines = []

    def __getattr__(self, level):
        return lambda msg: self.lines.append((level, msg))


class FakeStore:
    def __init__(self):
        self.rows = {}
        self.next_id = 1

    def add(self, **row):
        row.setdefault("id", self.next_id)
        self.next_id = max(self.next_id, row["id"]) + 1
        row.setdefault("age", 0)
        self.rows[row["id"]] = row
        return row["id"]

    def acquire_lock(self):
        return True

    def close(self):
        pass

    def rows_for_hash(self, digest):
        return [r for r in sorted(self.rows.values(), key=lambda r: -r["id"]) if r.get("file_hash") == digest]

    def last_for_path(self, path):
        rows = [r for r in self.rows.values() if r.get("stored_path") == path and r.get("source") == "collector"]
        return max(rows, key=lambda r: r["id"]) if rows else None

    def create(self, name, path, size, digest):
        return self.add(original_name=name, stored_path=path, file_size=size, file_hash=digest,
                        status="processing", source="collector")

    def reopen(self, upload_id, size, digest):
        self.rows[upload_id].update(status="processing", file_size=size, file_hash=digest, error_message=None)

    def get(self, upload_id):
        return dict(self.rows[upload_id])

    def finish_reuse(self, upload_id, note):
        return self.rows[upload_id].get("rows_inserted", 0), 0

    def mark_failed(self, upload_id, message):
        if self.rows[upload_id]["status"] == "processing":
            self.rows[upload_id].update(status="failed", error_message=message)


def sha(data: bytes) -> str:
    return hashlib.sha256(data).hexdigest()


def append(path: Path, data: bytes) -> None:
    with path.open("ab") as f:
        f.write(data)


class CollectorTest(unittest.TestCase):
    def setUp(self):
        self.dir = Path(tempfile.mkdtemp())
        self.clock = FakeClock()
        self.store = FakeStore()
        self.calls = []

    def ingest(self, path, upload_id, name, analyze):
        self.calls.append((name, upload_id, Path(path).read_bytes()))
        self.store.rows[upload_id].update(status="done", rows_valid=1, rows_inserted=1)
        return 0

    def collector(self, **kw):
        opts = CollectorOptions(folder=self.dir, stable_seconds=5, **kw)
        return FolderCollector(opts, store_factory=lambda: self.store, ingest=self.ingest,
                               sleep=self.clock.sleep, clock=self.clock.now, log=FakeLog())

    def write(self, name, data: bytes) -> Path:
        p = self.dir / name
        p.write_bytes(data)
        return p

    # ---- file stabil
    def test_tracker_requires_unchanged_signature(self):
        tr = StabilityTracker(5, clock=self.clock.now)
        self.assertFalse(tr.observe("a", (10, 1)))
        self.clock.t = 4
        self.assertFalse(tr.observe("a", (10, 1)))
        self.clock.t = 6
        self.assertTrue(tr.observe("a", (10, 1)))
        self.assertFalse(tr.observe("a", (20, 2)))  # berubah -> hitung ulang

    def test_file_still_being_written_is_skipped_until_stable(self):
        p = self.write("L4_20261125.csv", b"Date,Time\n")
        self.clock.on_sleep.append(lambda: append(p, b"2026-11-25,08:00:00\n"))
        c = self.collector()
        rep = c.scan_once()
        self.assertEqual(rep["writing"], 1)
        self.assertEqual(self.calls, [])
        self.clock.on_sleep.clear()
        rep = c.scan_once()  # ukuran tidak berubah lagi -> diproses
        self.assertEqual(len(rep["ingested"]), 1)
        self.assertEqual(self.calls[0][2], p.read_bytes())

    def test_stable_file_ingested_once(self):
        self.write("a.csv", b"x\n1\n")
        c = self.collector()
        self.assertEqual(len(c.scan_once()["ingested"]), 1)
        rep = c.scan_once()
        self.assertEqual((rep["ingested"], rep["skipped_done"]), ([], 1))
        self.assertEqual(len(self.calls), 1)
        self.assertEqual(self.store.rows[1]["source"], "collector")

    # ---- hash duplikat
    def test_duplicate_hash_done_is_skipped(self):
        self.write("a.csv", b"same\n")
        self.store.add(file_hash=sha(b"same\n"), status="done", stored_path="uploads/x.csv")
        rep = self.collector().scan_once()
        self.assertEqual((rep["skipped_done"], rep["ingested"]), (1, []))
        self.assertEqual(self.calls, [])

    def test_failed_hash_skipped_unless_retry(self):
        self.write("bad.csv", b"foo,bar\n")
        self.store.add(file_hash=sha(b"foo,bar\n"), status="failed", error_message="Header tidak dikenali",
                       stored_path="uploads/bad.csv")
        self.assertEqual(self.collector().scan_once()["skipped_failed"], 1)
        self.assertEqual(self.calls, [])
        self.assertEqual(len(self.collector(retry_failed=True).scan_once()["ingested"]), 1)

    def test_classify_hash(self):
        own = "D:/ftp/a.csv"
        self.assertEqual(classify_hash([], own)[0], "new")
        self.assertEqual(classify_hash([{"status": "processing", "stored_path": "u/a.csv", "age": 10}], own)[0], "busy")
        self.assertEqual(classify_hash([{"status": "processing", "stored_path": "u/a.csv", "age": 99999}], own)[0], "new")
        self.assertEqual(classify_hash([{"status": "failed", "error_message": RETRYABLE_PREFIX + ": x"}], own)[0], "new")

    # ---- file harian yang bertambah
    def test_growing_file_reuses_same_upload(self):
        p = self.write("day.csv", b"h\n1\n")
        c = self.collector()
        c.scan_once()
        append(p, b"2\n")
        rep = c.scan_once()
        self.assertEqual(rep["ingested"][0]["mode"], "update")
        self.assertEqual([u for _, u, _ in self.calls], [1, 1])
        self.assertEqual(len(self.store.rows), 1)

    def test_prefix_hash_and_reuse_rule(self):
        p = self.write("f.csv", b"abcdef")
        full, pre = hash_file(p, 3)
        self.assertEqual((full, pre), (sha(b"abcdef"), sha(b"abc")))
        prev = {"status": "done", "file_size": 3, "file_hash": sha(b"abc")}
        self.assertTrue(reusable_upload(prev, 6, full, pre))
        self.assertFalse(reusable_upload({**prev, "file_hash": sha(b"xyz")}, 6, full, pre))

    def test_candidates_filter(self):
        for n in ("a.csv", "b.TXT", "c.xlsx", "~$c.xlsx", ".hidden.csv", "foto.png", "d.csv.part"):
            self.write(n, b"x")
        self.assertEqual(sorted(p.name for p in list_candidates(self.dir)), ["a.csv", "b.TXT", "c.xlsx"])
        self.assertEqual([p.name for p in list_candidates(self.dir, ("b*",))], ["b.TXT"])
        self.assertTrue(stored_path_of(self.dir / "a.csv").endswith("a.csv"))


if __name__ == "__main__":
    unittest.main()
