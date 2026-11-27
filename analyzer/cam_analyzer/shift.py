"""Tanggal produksi & shift.

1 hari produksi = 2 shift:
- Shift 1 : 07.30 - 20.00 (tanggal D)
- Shift 2 : 20.00 - 07.30 (tanggal D sampai D+1 pagi)
Part jam 00.00-07.29 masuk Shift 2 tanggal produksi hari sebelumnya.
"""
from __future__ import annotations

from datetime import date, datetime, time, timedelta

import pandas as pd

from .config import settings

SCOPES = ("shift1", "shift2", "day")


def _seconds(hhmm: str) -> int:
    h, m = hhmm.strip().split(":")
    return int(h) * 3600 + int(m) * 60


def bounds() -> tuple[int, int]:
    st = settings()["shifts"]
    return _seconds(st["shift1_start"]), _seconds(st["shift2_start"])


def scope_label(scope: str) -> str:
    return settings()["shifts"]["labels"].get(scope, scope)


def scope_shift(scope: str) -> int | None:
    return {"shift1": 1, "shift2": 2}.get(scope)


def assign(ts: pd.Series) -> tuple[pd.Series, pd.Series]:
    """Vektor: (prod_date [datetime.date], shift [1|2]) untuk tiap timestamp."""
    s1, s2 = bounds()
    tod = ts.dt.hour * 3600 + ts.dt.minute * 60 + ts.dt.second
    shift = pd.Series(2, index=ts.index, dtype="int64")
    shift[(tod >= s1) & (tod < s2)] = 1
    day = ts.dt.normalize()
    prod = day.where(tod >= s1, day - pd.Timedelta(days=1))
    return prod.dt.date, shift


def assign_one(dt: datetime) -> tuple[date, int]:
    s1, s2 = bounds()
    tod = dt.hour * 3600 + dt.minute * 60 + dt.second
    shift = 1 if s1 <= tod < s2 else 2
    prod = dt.date() if tod >= s1 else dt.date() - timedelta(days=1)
    return prod, shift


def window(prod_date: date, scope: str) -> tuple[datetime, datetime]:
    """Rentang waktu [mulai, selesai) untuk scope pada tanggal produksi."""
    s1, s2 = bounds()
    base = datetime.combine(prod_date, time(0, 0))
    t1 = base + timedelta(seconds=s1)
    t2 = base + timedelta(seconds=s2)
    t3 = base + timedelta(days=1, seconds=s1)
    if scope == "shift1":
        return t1, t2
    if scope == "shift2":
        return t2, t3
    return t1, t3


def hour_buckets(prod_date: date, scope: str) -> list[datetime]:
    """Awal tiap bucket jam dalam scope. Bucket pertama mulai tepat di awal shift
    (mis. 07:30), sisanya mengikuti jam bulat (08:00, 09:00, ...)."""
    start, end = window(prod_date, scope)
    buckets = [start]
    t = start.replace(minute=0, second=0, microsecond=0) + timedelta(hours=1)
    while t < end:
        buckets.append(t)
        t += timedelta(hours=1)
    return buckets


def bucket_of(ts: pd.Series, prod_date: date, scope: str) -> pd.Series:
    """Bucket jam untuk tiap timestamp (selaras dengan hour_buckets)."""
    start, _ = window(prod_date, scope)
    floored = ts.dt.floor("h")
    start_ts = pd.Timestamp(start)
    return floored.where(floored >= start_ts, start_ts)
