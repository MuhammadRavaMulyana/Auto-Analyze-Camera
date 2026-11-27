"""Engine auto analysis: statistik per tool + aturan R1-R9 untuk Shift 1, Shift 2, dan Harian.

Hasil disimpan ke tabel analysis_runs / analysis_stats / anomalies dan dibaca dashboard.
Baseline = data N hari sebelumnya (default 14 hari, minimal 200 part). Bila belum cukup,
aturan berbasis baseline memakai data periode itu sendiri ("internal") atau dilewati.
"""
from __future__ import annotations

import math
import time
from datetime import date, datetime, timedelta

import numpy as np
import pandas as pd

from . import emit
from . import shift as shiftmod
from .config import metric_list, rule, settings, tools
from .db import execute, query_all, query_df

SEV_RANK = {"info": 0, "warning": 1, "critical": 2}


# --------------------------------------------------------------------------------------
# Util
# --------------------------------------------------------------------------------------
def _f(v) -> float | None:
    if v is None:
        return None
    try:
        fv = float(v)
    except (TypeError, ValueError):
        return None
    return None if (math.isnan(fv) or math.isinf(fv)) else fv


def _fmt(v, digits: int = 3) -> str:
    v = _f(v)
    if v is None:
        return "-"
    return f"{v:.{digits}f}".rstrip("0").rstrip(".") if digits else f"{v:.0f}"


def _int(n) -> str:
    return f"{int(n):,}".replace(",", ".")


def _part_columns() -> list[str]:
    cols = ["id", "measured_at", "prod_date", "shift", "model", "program_rev", "counter", "jig_no", "image_file"]
    for t in tools():
        cols += [m["column"] for m in t["metrics"]]
        if t.get("class"):
            cols.append(t["class"])
        if t.get("jdg"):
            cols.append(t["jdg"])
    return cols + ["set_no", "front_result", "rear_result", "total_status", "total_status_cam", "logic_mismatch",
                   "exec_violation"]


def _normalize(df: pd.DataFrame) -> pd.DataFrame:
    if df.empty:
        return df
    df = df.copy()
    if "measured_at" in df.columns:
        df["measured_at"] = pd.to_datetime(df["measured_at"])
    num = [m["column"] for m in metric_list()] + [t["jdg"] for t in tools() if t.get("jdg")]
    num += ["shift", "set_no", "jig_no", "counter", "logic_mismatch"]
    for c in num:
        if c in df.columns:
            df[c] = pd.to_numeric(df[c], errors="coerce").astype("float64")
    return df


def load_parts(conn, prod_date: date) -> pd.DataFrame:
    sql = f"SELECT {', '.join(_part_columns())} FROM parts WHERE prod_date=%s ORDER BY measured_at, id"
    return _normalize(query_df(conn, sql, (prod_date,)))


def load_baseline(conn, prod_date: date, days: int) -> pd.DataFrame:
    cols = ["id", "prod_date", "shift", "model", "set_no", "front_result", "rear_result", "total_status"]
    cols += [m["column"] for m in metric_list()]
    cols += [t["jdg"] for t in tools() if t.get("jdg")]
    sql = f"SELECT {', '.join(cols)} FROM parts WHERE prod_date >= %s AND prod_date < %s"
    return _normalize(query_df(conn, sql, (prod_date - timedelta(days=days), prod_date)))


def load_thresholds(conn, rev: str | None) -> dict:
    default_rev = settings()["defaults"]["program_rev"]
    rows = query_all(conn, "SELECT tool_code, metric, lower_limit, upper_limit FROM thresholds WHERE program_rev=%s",
                     (rev or default_rev,))
    if not rows and rev != default_rev:
        rows = query_all(conn,
                         "SELECT tool_code, metric, lower_limit, upper_limit FROM thresholds WHERE program_rev=%s",
                         (default_rev,))
    th = {(r["tool_code"], r["metric"]): (_f(r["lower_limit"]), _f(r["upper_limit"])) for r in rows}
    for m in metric_list():
        d = m["default"] or {}
        th.setdefault((m["tool"], m["metric"]), (_f(d.get("lower")), _f(d.get("upper"))))
    return th


def near_band(lo: float | None, hi: float | None, pct: float) -> float | None:
    """Lebar pita 'mepet threshold'. Bila batas bawah & atas ada: pct% x rentang toleransi;
    bila hanya satu batas: pct% x |nilai threshold|."""
    if lo is not None and hi is not None and hi > lo:
        return pct / 100.0 * (hi - lo)
    lim = lo if lo is not None else hi
    if lim is None:
        return None
    return pct / 100.0 * abs(lim) if lim != 0 else None


def basic_stats(v: np.ndarray, lo: float | None, hi: float | None) -> dict:
    n = int(v.size)
    out = {"n": n, "mean": None, "std": None, "min": None, "max": None, "ucl": None, "lcl": None, "cpk": None,
           "near_pct": None, "out_of_limit": None}
    if n == 0:
        return out
    mean = float(np.mean(v))
    std = float(np.std(v, ddof=1)) if n > 1 else None
    out.update({"mean": mean, "std": std, "min": float(np.min(v)), "max": float(np.max(v))})
    if std is not None:
        out["ucl"] = mean + 3 * std
        out["lcl"] = mean - 3 * std
        cands = []
        if std > 0:
            if hi is not None:
                cands.append((hi - mean) / (3 * std))
            if lo is not None:
                cands.append((mean - lo) / (3 * std))
        out["cpk"] = min(cands) if cands else None
    band = near_band(lo, hi, float(rule("R3")["band_pct"]))
    if band is not None:
        near = np.zeros(n, dtype=bool)
        if lo is not None:
            near |= np.abs(v - lo) <= band
        if hi is not None:
            near |= np.abs(v - hi) <= band
        out["near_pct"] = float(near.mean() * 100.0)
    if lo is not None or hi is not None:
        oob = np.zeros(n, dtype=bool)
        if lo is not None:
            oob |= v < lo
        if hi is not None:
            oob |= v > hi
        out["out_of_limit"] = int(oob.sum())
    return out


def _finding(code: str, severity: str, title: str, message: str, *, tool: str | None = None,
             metric: str | None = None, cause: str | None = None, occurred_at=None, count: int | None = None,
             details: dict | None = None) -> dict:
    r = rule(code)
    return {
        "rule_code": code,
        "rule_name": r["name"],
        "severity": severity,
        "tool_code": tool,
        "metric": metric,
        "title": title[:255],
        "message": message,
        "suspected_cause": (cause or r["cause"])[:255],
        "occurred_at": occurred_at,
        "value_count": count,
        "details": details or {},
    }


def _ts(v) -> str | None:
    if v is None or (isinstance(v, float) and math.isnan(v)):
        return None
    try:
        return pd.Timestamp(v).strftime("%Y-%m-%d %H:%M:%S")
    except (ValueError, TypeError):
        return None


def _hm(v) -> str:
    try:
        return pd.Timestamp(v).strftime("%H:%M")
    except (ValueError, TypeError):
        return "-"


# --------------------------------------------------------------------------------------
# Aturan per metrik
# --------------------------------------------------------------------------------------
def _poisson_sf(k: int, lam: float) -> float:
    """P(X >= k) untuk X ~ Poisson(lam)."""
    if k <= 0:
        return 1.0
    if lam <= 0:
        return 0.0
    term = math.exp(-lam)
    cdf = term
    for i in range(1, k):
        term *= lam / i
        cdf += term
    return max(0.0, 1.0 - cdf)


def _spikes(vals: np.ndarray, window: int, min_window: int) -> np.ndarray:
    """z tiap nilai terhadap rata-rata & σ dari `window` nilai sebelumnya."""
    s = pd.Series(vals)
    prev = s.shift(1)
    mu = prev.rolling(window, min_periods=min_window).mean()
    sd = prev.rolling(window, min_periods=min_window).std()
    z = ((s - mu) / sd.where(sd > 0)).to_numpy()
    return z


def rule_r1(sub: pd.DataFrame, m: dict, ai_low: pd.Series | None) -> tuple[dict | None, list[int]]:
    """Lonjakan: nilai di luar rata-rata ± 3σ dari 100 part terakhir.

    Dihitung terpisah per kelompok judgement tool itu sendiri (Pass / Fail), karena nilai Fail pada tool
    routing berarti pindah SET (populasi berbeda), bukan lonjakan. Temuan muncul bila jumlah lonjakan
    melebihi tingkat normal 3σ secara signifikan (uji Poisson, alpha) atau ada lonjakan ekstrem."""
    p = rule("R1")
    window, min_window, k = int(p["window"]), int(p["min_window"]), float(p["sigma"])
    z_all = np.full(len(sub), np.nan)
    groups = [np.ones(len(sub), dtype=bool)] if "j" not in sub.columns else [
        (sub["j"] == 1).to_numpy(), (sub["j"] == 0).to_numpy(), sub["j"].isna().to_numpy()]
    evaluated = 0
    for g in groups:
        if g.sum() <= min_window:
            continue
        idx = np.flatnonzero(g)
        z_all[idx] = _spikes(sub["v"].to_numpy(dtype="float64")[idx], window, min_window)
        evaluated += int(g.sum()) - min_window
    mask = np.nan_to_num(np.abs(z_all), nan=0.0) > k
    hit = np.flatnonzero(mask)
    ids = [int(sub["id"].iloc[i]) for i in hit]
    if evaluated <= 0 or hit.size == 0:
        return None, ids
    p0 = 2.0 * (1.0 - 0.5 * (1.0 + math.erf(k / math.sqrt(2.0)))) * 1.35  # 3σ ≈ 0,36% (σ dari 100 data)
    lam = evaluated * p0
    pval = _poisson_sf(int(hit.size), lam)
    extreme = np.flatnonzero(np.nan_to_num(np.abs(z_all), nan=0.0) >= float(p["extreme_sigma"]))
    excess = hit.size >= int(p["min_points"]) and pval < float(p["alpha"])
    if not excess and extreme.size == 0:
        return None, ids
    if excess:
        sev = "critical" if (extreme.size >= 3 or hit.size >= 3 * max(lam, 1.0) + 5) else "warning"
    else:  # hanya lonjakan ekstrem tunggal -> catatan untuk dicek fotonya
        sev = "warning" if extreme.size >= 3 else "info"
    first = sub["measured_at"].iloc[int(hit[0])]
    zmax = float(np.nanmax(np.abs(z_all[hit])))
    cause = None
    oil_frac = None
    if ai_low is not None and m["type"] in ("edge_width", "edge_position"):
        flags = ai_low[ai_low.index.isin(set(ids))]
        if len(flags):
            oil_frac = float(flags.mean())
            if oil_frac >= 0.5:
                cause = "Tetesan oli — skor AI part yang sama ikut turun"
    msg = (f"{m['display']}: {_int(hit.size)} nilai di luar rata-rata ± {_fmt(k, 1)}σ dari {window} part "
           f"terakhir ({hit.size / len(sub) * 100:.1f}% dari {_int(len(sub))} part; normal ≈ {lam:.1f}), "
           f"{_int(extreme.size)} ekstrem ≥ {_fmt(p['extreme_sigma'], 1)}σ, |z| maks {zmax:.1f}. "
           f"Pertama pukul {_hm(first)}.")
    if oil_frac is not None and oil_frac > 0:
        msg += f" {oil_frac * 100:.0f}% part yang melonjak juga punya skor AI rendah."
    det = {"part_ids": ids[:300], "zmax": zmax, "expected": lam, "p_value": pval, "extreme": int(extreme.size)}
    return _finding("R1", sev, f"Lonjakan {m['display']}", msg, tool=m["tool"], metric=m["metric"], cause=cause,
                    occurred_at=_ts(first), count=int(hit.size), details=det), ids


def _runs(sign: np.ndarray) -> list[tuple[int, int]]:
    runs, start = [], 0
    for i in range(1, len(sign) + 1):
        if i == len(sign) or sign[i] != sign[start] or sign[start] == 0:
            if sign[start] != 0:
                runs.append((start, i - start))
            start = i
    return runs


def rule_r2(sub: pd.DataFrame, m: dict, center: float, sigma: float, base_mode: str,
            base_mean: float | None, base_std: float | None) -> dict | None:
    p = rule("R2")
    vals = sub["v"].to_numpy(dtype="float64")
    if vals.size < int(p.get("min_parts", 30)):
        return None
    g = int(p["subgroup_size"])
    ng = vals.size // g
    msgs, sev, occurred, det = [], "warning", None, {}
    if sigma and sigma > 0 and ng >= int(p["run_length"]):
        means = vals[: ng * g].reshape(ng, g).mean(axis=1)
        dev = means - center
        sign = np.sign(dev)
        best = None
        for start, length in _runs(sign):
            if length < int(p["run_length"]):
                continue
            effect = float(np.abs(dev[start:start + length]).mean() / sigma)
            if effect >= float(p["min_effect_sigma"]) and (best is None or effect * length > best[2] * best[1]):
                best = (start, length, effect)
        if best:
            start, length, effect = best
            t0 = sub["measured_at"].iloc[start * g]
            t1 = sub["measured_at"].iloc[min((start + length) * g, vals.size) - 1]
            arah = "di atas" if sign[start] > 0 else "di bawah"
            msgs.append(f"{length} rata-rata subgrup ({g} part) berturut-turut {arah} garis tengah "
                        f"{_fmt(center)} pukul {_hm(t0)}–{_hm(t1)} (rata-rata geser {effect:.1f}σ).")
            occurred = _ts(t0)
            det.update({"run_start": _ts(t0), "run_end": _ts(t1), "run_length": length, "effect_sigma": effect,
                        "direction": int(sign[start])})
    if base_mode == "historis" and base_mean is not None and base_std and base_std > 0 and vals.size:
        shift_sigma = (float(vals.mean()) - base_mean) / base_std
        if abs(shift_sigma) > float(p["mean_shift_sigma"]):
            msgs.append(f"Rata-rata {_fmt(vals.mean())} bergeser {shift_sigma:+.1f}σ dari baseline "
                        f"{_fmt(base_mean)}.")
            det["mean_shift_sigma"] = shift_sigma
            det.setdefault("direction", 1 if shift_sigma > 0 else -1)
            if abs(shift_sigma) > 2 * float(p["mean_shift_sigma"]):
                sev = "critical"
    if not msgs:
        return None
    det["sigma_shift"] = det.get("mean_shift_sigma", det.get("effect_sigma", 0.0) * det.get("direction", 1))
    det["group"] = m["group"]
    det["display"] = m["display"]
    return _finding("R2", sev, f"Drift {m['display']}", f"{m['display']}: " + " ".join(msgs), tool=m["tool"],
                    metric=m["metric"], occurred_at=occurred, count=int(vals.size), details=det)


def rule_r3(st: dict, m: dict, lo, hi) -> dict | None:
    p = rule("R3")
    if st["near_pct"] is None or st["n"] < int(p["min_parts"]):
        return None
    if st["near_pct"] <= float(p["max_pct_parts"]):
        return None
    band = near_band(lo, hi, float(p["band_pct"]))
    lims = " / ".join(x for x in (f"bawah {_fmt(lo)}" if lo is not None else "",
                                  f"atas {_fmt(hi)}" if hi is not None else "") if x)
    sev = "critical" if st["near_pct"] > 4 * float(p["max_pct_parts"]) else "warning"
    msg = (f"{m['display']}: {st['near_pct']:.1f}% part ({_int(round(st['near_pct'] * st['n'] / 100))} dari "
           f"{_int(st['n'])}) berada dalam ±{_fmt(band)} dari threshold ({lims}). Batas aturan "
           f"{_fmt(p['max_pct_parts'], 1)}%.")
    return _finding("R3", sev, f"Mepet threshold {m['display']}", msg, tool=m["tool"], metric=m["metric"],
                    count=st["n"], details={"near_pct": st["near_pct"], "band": band})


# --------------------------------------------------------------------------------------
# Aturan lintas tool
# --------------------------------------------------------------------------------------
def _main_values(frame: pd.DataFrame, col: str, jcol: str | None) -> pd.Series:
    """Nilai populasi utama (judgement Pass) sebuah kolom; semua nilai bila tidak ada judgement."""
    if col not in frame.columns:
        return pd.Series(dtype="float64")
    s = frame[col]
    if jcol and jcol in frame.columns:
        main = s.where(frame[jcol] == 1)
        if main.notna().sum() >= 2:
            return main.dropna()
    return s.dropna()


def _main_series(frame: pd.DataFrame, col: str, jcol: str | None) -> pd.Series:
    """Seperti _main_values tapi index tetap utuh (nilai non-Pass jadi NaN)."""
    s = frame[col]
    if jcol and jcol in frame.columns and (frame[jcol] == 1).sum() >= 2:
        return s.where(frame[jcol] == 1)
    return s


def rule_r4(df: pd.DataFrame, bucket: pd.Series, refs: dict) -> list[dict]:
    p = rule("R4")
    by_hour: dict[pd.Timestamp, list[tuple[str, str, float]]] = {}
    for m in metric_list():
        ref = refs.get(m["column"])
        if not ref or not ref[1] or ref[1] <= 0:
            continue
        mu, sd = ref
        s = _main_series(df, m["column"], m["jdg"])
        g = s.groupby(bucket).agg(["mean", "count"])
        total = bucket.groupby(bucket).size().reindex(g.index).fillna(0)
        # hanya tool yang jalan di sebagian besar part jam itu (bukan jalur NG yang jarang jalan)
        g = g[(g["count"] >= int(p["min_parts_per_hour"]))
              & (g["count"] >= float(p.get("min_share_per_hour", 0.2)) * total)]
        z = (g["mean"] - mu) / sd
        for h, zv in z.items():
            if abs(zv) > float(p["z"]):
                by_hour.setdefault(h, []).append((m["tool"], m["display"], float(zv)))
    flagged = sorted(h for h, items in by_hour.items() if len({t for t, _, _ in items}) >= int(p["min_tools"]))
    if not flagged:
        return []
    blocks, cur = [], [flagged[0]]
    for h in flagged[1:]:
        if h - cur[-1] <= pd.Timedelta(hours=1):
            cur.append(h)
        else:
            blocks.append(cur)
            cur = [h]
    blocks.append(cur)
    out = []
    for blk in blocks[:6]:
        agg: dict[str, list[float]] = {}
        tools_set = set()
        for h in blk:
            for tcode, disp, zv in by_hour[h]:
                agg.setdefault(disp, []).append(zv)
                tools_set.add(tcode)
        ranked = sorted(agg.items(), key=lambda kv: -abs(np.mean(kv[1])))
        parts = ", ".join(f"{k} ({np.mean(v):+.1f}σ)" for k, v in ranked[:6])
        more = f" +{len(ranked) - 6} lainnya" if len(ranked) > 6 else ""
        end = blk[-1] + pd.Timedelta(hours=1)
        sev = "critical" if len(tools_set) >= 2 * int(p["min_tools"]) else "warning"
        msg = (f"Pukul {_hm(blk[0])}–{_hm(end)}: {len(tools_set)} tool bergeser bersamaan "
               f"(rata-rata per jam > {_fmt(p['z'], 1)}σ dari acuan): {parts}{more}.")
        out.append(_finding("R4", sev, f"{len(tools_set)} tool bergeser bersamaan {_hm(blk[0])}–{_hm(end)}", msg,
                            occurred_at=_ts(blk[0]), count=len(tools_set),
                            details={"hours": [_ts(h) for h in blk], "tools": sorted(tools_set),
                                     "metrics": {k: float(np.mean(v)) for k, v in ranked}}))
    return out


def rule_r5(df: pd.DataFrame) -> tuple[list[dict], str | None]:
    p = rule("R5")
    if "jig_no" not in df.columns or df["jig_no"].notna().sum() == 0:
        return [], "R5 dilewati: nomor jig tidak tersedia di data."
    out = []
    for m in [m for m in metric_list() if m["group"] == "posisi"]:
        sub = df[["jig_no", m["column"]]].dropna()
        if sub.empty:
            continue
        g = sub.groupby("jig_no")[m["column"]].agg(["mean", "std", "count"])
        g = g[g["count"] >= int(p["min_parts_per_jig"])]
        if len(g) < 3:
            continue
        dof = (g["count"] - 1).sum()
        pooled = math.sqrt(float(((g["count"] - 1) * g["std"].fillna(0) ** 2).sum()) / dof) if dof > 0 else 0.0
        if pooled <= 0:
            continue
        hits = []
        for jig, row in g.iterrows():
            others = g.drop(index=jig)
            mo = float((others["mean"] * others["count"]).sum() / others["count"].sum())
            diff = float(row["mean"]) - mo
            if abs(diff) > float(p["sigma"]) * pooled:
                hits.append((int(jig), diff, diff / pooled))
        if hits:
            hits.sort(key=lambda h: -abs(h[2]))
            txt = ", ".join(f"Jig {j} {d:+.2f} {m['unit']} ({zz:+.1f}σ)" for j, d, zz in hits)
            out.append(_finding(
                "R5", "warning", f"Pola per jig {m['display']}",
                f"{m['display']}: rata-rata {txt} berbeda dari jig lain (batas {_fmt(p['sigma'], 1)}σ, "
                f"σ dalam-jig {_fmt(pooled)} {m['unit']}).",
                tool=m["tool"], metric=m["metric"], count=len(hits),
                details={"jigs": [{"jig": j, "diff": d, "z": zz} for j, d, zz in hits],
                         "jig_means": {str(int(k)): float(v) for k, v in g["mean"].items()}}))
    return out, None


def rule_r6(df: pd.DataFrame) -> list[dict]:
    p = rule("R6")
    items = []
    for m in metric_list():
        main = _main_series(df, m["column"], m["jdg"])
        a = main[df["shift"] == 1].dropna()
        b = main[df["shift"] == 2].dropna()
        if len(a) < int(p["min_parts"]) or len(b) < int(p["min_parts"]):
            continue
        pooled = math.sqrt(((len(a) - 1) * a.var() + (len(b) - 1) * b.var()) / (len(a) + len(b) - 2))
        if not pooled or pooled <= 0 or math.isnan(pooled):
            continue
        d = (b.mean() - a.mean()) / pooled
        if abs(d) > float(p["sigma"]):
            items.append((m, float(a.mean()), float(b.mean()), float(d)))
    if not items:
        return []
    items.sort(key=lambda x: -abs(x[3]))
    txt = ", ".join(f"{m['display']} {_fmt(a)} → {_fmt(b)} ({d:+.1f}σ)" for m, a, b, d in items[:6])
    more = f" +{len(items) - 6} lainnya" if len(items) > 6 else ""
    sev = "critical" if len(items) >= 5 else "warning"
    return [_finding("R6", sev, f"Siang vs malam berbeda pada {len(items)} parameter",
                     f"Rata-rata Shift 1 (siang) → Shift 2 (malam) berbeda > {_fmt(p['sigma'], 1)}σ: {txt}{more}.",
                     count=len(items),
                     details={"metrics": [{"tool": m["tool"], "metric": m["metric"], "display": m["display"],
                                           "shift1": a, "shift2": b, "d_sigma": d} for m, a, b, d in items]})]


def consolidate_r2(findings: list[dict]) -> list[dict]:
    """Gabungkan temuan drift (R2) bila >= 3 tool dalam satu kelompok bergeser searah."""
    from .config import tools_config

    labels = tools_config().get("groups", {})
    r2 = [f for f in findings if f["rule_code"] == "R2"]
    rest = [f for f in findings if f["rule_code"] != "R2"]
    buckets: dict[tuple, list[dict]] = {}
    for f in r2:
        d = f["details"]
        key = (d.get("group"), 1 if d.get("sigma_shift", 0.0) >= 0 else -1)
        buckets.setdefault(key, []).append(f)
    out = list(rest)
    for (grp, direction), items in buckets.items():
        if len(items) < 3:
            out += items
            continue
        items.sort(key=lambda f: -abs(f["details"].get("sigma_shift", 0.0)))
        sev = max((f["severity"] for f in items), key=lambda s: SEV_RANK[s])
        arah = "naik" if direction > 0 else "turun"
        label = labels.get(grp, grp or "-")
        listing = ", ".join(f"{f['details']['display']} ({f['details'].get('sigma_shift', 0.0):+.1f}σ)"
                            for f in items)
        times = [f["occurred_at"] for f in items if f.get("occurred_at")]
        out.append(_finding(
            "R2", sev, f"Drift {label} — {len(items)} tool {arah}",
            f"{len(items)} tool kelompok {label} bergeser {arah} bersamaan: {listing}. "
            f"Contoh: {items[0]['message']}",
            occurred_at=min(times) if times else None, count=len(items),
            details={"group": grp, "tools": [{"tool": f["tool_code"], "metric": f["metric"],
                                              "display": f["details"].get("display"),
                                              "sigma_shift": f["details"].get("sigma_shift"),
                                              "message": f["message"]} for f in items]}))
    return out


def _okstar(df: pd.DataFrame) -> pd.Series:
    return (df["front_result"] == "OK*") | (df["rear_result"] == "OK*")


def rule_r7(df: pd.DataFrame, base: pd.DataFrame, base_ok: bool) -> tuple[list[dict], str | None]:
    p = rule("R7")
    n = len(df)
    k = int(_okstar(df).sum())
    if not base_ok:
        return [], "R7 butuh baseline historis (data hari sebelumnya belum cukup)."
    nb = len(base)
    kb = int(_okstar(base).sum()) if nb else 0
    rate_b = kb / nb if nb else 0.0
    rate = k / n if n else 0.0
    if k < int(p["min_count"]):
        return [], None
    if rate_b == 0 or rate > float(p["ratio"]) * rate_b:
        ratio = (rate / rate_b) if rate_b > 0 else float("inf")
        sev = "critical" if ratio >= 2 * float(p["ratio"]) else "warning"
        rtxt = f"{ratio:.1f}×" if math.isfinite(ratio) else "baseline 0"
        return [_finding("R7", sev, f"OK* naik {rtxt} baseline",
                         f"OK* = {_int(k)} part ({rate * 100:.2f}%) vs baseline {rate_b * 100:.2f}% "
                         f"({_int(kb)} dari {_int(nb)} part) → {rtxt}.",
                         count=k, details={"rate": rate, "base_rate": rate_b})], None
    return [], None


def rule_r8(df: pd.DataFrame, base: pd.DataFrame, base_ok: bool) -> tuple[list[dict], str | None]:
    p = rule("R8")
    n = int(df["set_no"].notna().sum())
    if n < int(p["min_parts"]):
        return [], None
    if not base_ok:
        return [], "R8 butuh baseline historis (data hari sebelumnya belum cukup)."
    k = int(df["set_no"].isin([2, 3, 4]).sum())
    nb = int(base["set_no"].notna().sum())
    kb = int(base["set_no"].isin([2, 3, 4]).sum())
    prop = k / n if n else 0.0
    prop_b = kb / nb if nb else 0.0
    if prop_b == 0 and k == 0:
        return [], None
    if prop_b == 0 or prop > float(p["ratio"]) * prop_b:
        ratio = (prop / prop_b) if prop_b > 0 else float("inf")
        rtxt = f"{ratio:.1f}×" if math.isfinite(ratio) else "baseline 0"
        comp = ", ".join(f"SET {s} {int((df['set_no'] == s).sum()) / n * 100:.1f}%" for s in (1, 2, 3, 4))
        return [_finding("R8", "critical", f"Proporsi SET 2–4 naik {rtxt} baseline",
                         f"SET 2–4 = {prop * 100:.1f}% ({_int(k)} part) vs baseline {prop_b * 100:.1f}% → {rtxt}. "
                         f"Komposisi: {comp}. Prioritas tinggi: SET 2–4 tanpa verifikasi race.",
                         count=k, details={"prop": prop, "base_prop": prop_b})], None
    return [], None


def rule_r9(df: pd.DataFrame) -> tuple[list[dict], str | None]:
    out, note = [], None
    if df["total_status_cam"].notna().sum() == 0:
        note = "R9: kolom Total Status kamera tidak ada di data — audit hanya Execute Condition."
    mm = df[df["logic_mismatch"] == 1]
    if len(mm):
        ex = mm.head(5)
        sample = "; ".join(f"{_hm(r.measured_at)} counter {int(r.counter) if r.counter == r.counter else '-'} "
                           f"(hitung {r.total_status} / kamera {r.total_status_cam})"
                           for r in ex.itertuples())
        out.append(_finding("R9", "critical", f"Total Status berbeda pada {len(mm)} part",
                            f"Total Status hasil hitung ulang ≠ Total Status kamera pada {_int(len(mm))} part. "
                            f"Contoh: {sample}.",
                            occurred_at=_ts(mm["measured_at"].iloc[0]), count=int(len(mm)),
                            details={"part_ids": [int(i) for i in mm["id"].head(300)]}))
    ev = df[df["exec_violation"].notna()]
    if len(ev):
        kinds = ev["exec_violation"].str.split("; ").explode().value_counts()
        txt = ", ".join(f"{k} ({_int(v)})" for k, v in kinds.head(4).items())
        out.append(_finding("R9", "warning", f"Execute Condition tidak sesuai pada {len(ev)} part",
                            f"Tool jalan di luar urutan sequence: {txt}.",
                            cause="Execute Condition / centang Total Status salah",
                            occurred_at=_ts(ev["measured_at"].iloc[0]), count=int(len(ev)),
                            details={"part_ids": [int(i) for i in ev["id"].head(300)]}))
    return out, note


# --------------------------------------------------------------------------------------
# Ringkasan
# --------------------------------------------------------------------------------------
def summarize(df: pd.DataFrame, prod_date: date, scope: str) -> dict:
    n = len(df)
    okstar = _okstar(df) if n else pd.Series(dtype=bool)
    ts = df["total_status"] if n else pd.Series(dtype=object)
    ok = int(((ts == "OK") & ~okstar).sum()) if n else 0
    oks = int(((ts == "OK") & okstar).sum()) if n else 0
    ng = int((ts == "NG").sum()) if n else 0
    unknown = n - ok - oks - ng
    sets = {str(s): int((df["set_no"] == s).sum()) for s in (1, 2, 3, 4)} if n else {str(s): 0 for s in range(1, 5)}
    sets["-"] = int(df["set_no"].isna().sum()) if n else 0

    def side_counts(col):
        return {k: int((df[col] == k).sum()) for k in ("OK", "OK*", "NG")} if n else {"OK": 0, "OK*": 0, "NG": 0}

    buckets = shiftmod.hour_buckets(prod_date, scope)
    hourly = []
    if n:
        b = shiftmod.bucket_of(df["measured_at"], prod_date, scope)
        grp = df.assign(_b=b, _okstar=okstar)
    for bt in buckets:
        _, sh = shiftmod.assign_one(bt)
        row = {"t": bt.strftime("%Y-%m-%d %H:%M:%S"), "label": bt.strftime("%H:%M"), "shift": sh, "n": 0, "ok": 0,
               "okstar": 0, "ng": 0, "set24": 0}
        if n:
            g = grp[grp["_b"] == pd.Timestamp(bt)]
            if len(g):
                row["n"] = int(len(g))
                row["okstar"] = int(((g["total_status"] == "OK") & g["_okstar"]).sum())
                row["ok"] = int(((g["total_status"] == "OK") & ~g["_okstar"]).sum())
                row["ng"] = int((g["total_status"] == "NG").sum())
                row["set24"] = int(g["set_no"].isin([2, 3, 4]).sum())
        hourly.append(row)

    ai_health = []
    for s in (1, 2, 3, 4):
        g = df[df["set_no"] == s] if n else df
        if not len(g):
            continue
        ai_health.append({
            "set": s,
            "parts": int(len(g)),
            "front": {k: int((g["front_result"] == k).sum()) for k in ("OK", "OK*", "NG")},
            "rear": {k: int((g["rear_result"] == k).sum()) for k in ("OK", "OK*", "NG")},
            "front_score": _f(g[f"f{s}_score"].mean()),
            "rear_score": _f(g[f"r{s}_score"].mean()),
        })

    return {
        "parts": n, "ok": ok, "okstar": oks, "ng": ng, "unknown": unknown,
        "yield_pct": ((ok + oks) / (ok + oks + ng) * 100.0) if (ok + oks + ng) else None,
        "sets": sets,
        "front": side_counts("front_result"),
        "rear": side_counts("rear_result"),
        "hourly": hourly,
        "ai_health": ai_health,
        "edge_fail": int((df["edge_jdg"] == 0).sum()) if n else 0,
        "logic_mismatch": int((df["logic_mismatch"] == 1).sum()) if n else 0,
        "exec_violation": int(df["exec_violation"].notna().sum()) if n else 0,
        "first_at": _ts(df["measured_at"].min()) if n else None,
        "last_at": _ts(df["measured_at"].max()) if n else None,
        "models": sorted({str(m) for m in df["model"].dropna().tolist()}) if n else [],
    }


# --------------------------------------------------------------------------------------
# Analisis satu scope
# --------------------------------------------------------------------------------------
def analyze_scope(df: pd.DataFrame, prod_date: date, scope: str, model: str, base: pd.DataFrame,
                  thresholds: dict, rev: str | None) -> dict:
    t0 = time.perf_counter()
    start, end = shiftmod.window(prod_date, scope)
    st = settings()["analysis"]
    summary = summarize(df, prod_date, scope)
    run = {"prod_date": prod_date, "scope": scope, "model": model, "window_start": start, "window_end": end,
           "program_rev": rev, "parts_count": len(df), "ok_count": summary["ok"], "ng_count": summary["ng"],
           "okstar_count": summary["okstar"], "unknown_count": summary["unknown"],
           "yield_pct": summary["yield_pct"], "summary": summary, "stats": [], "findings": [], "notes": []}
    if df.empty:
        run.update({"status": "kosong", "anomaly_count": 0, "baseline_mode": None, "baseline_info": {},
                    "duration_ms": int((time.perf_counter() - t0) * 1000)})
        return run

    # Baseline: shift yang sama bila cukup, else semua shift
    sh = shiftmod.scope_shift(scope)
    b = base
    if sh is not None and len(base):
        same = base[base["shift"] == sh]
        if len(same) >= int(st["baseline_min_parts"]):
            b = same
    base_ok = len(b) >= int(st["baseline_min_parts"])
    base_mode = "historis" if base_ok else "internal"
    if base_ok:
        days = sorted({str(d) for d in b["prod_date"].tolist()})
        binfo = {"mode": "historis", "parts": int(len(b)), "days": len(days), "from": days[0], "to": days[-1],
                 "same_shift": bool(sh is not None and (b["shift"] == sh).all())}
        run["notes"].append(f"Baseline historis: {len(days)} hari ({days[0]} s.d. {days[-1]}), {_int(len(b))} part.")
    else:
        binfo = {"mode": "internal", "parts": int(len(b))}
        run["notes"].append(f"Baseline internal: data historis baru {_int(len(b))} part "
                            f"(minimal {_int(st['baseline_min_parts'])}) — acuan memakai periode ini sendiri.")
    ref_df = b if base_ok else df

    # Skor AI rendah per part (untuk dugaan oli di R1)
    ai_cols = [m["column"] for m in metric_list() if m["type"] == "ai"]
    ai_min = df[ai_cols].min(axis=1, skipna=True)
    ai_low = None
    if ai_min.notna().sum() > 30:
        thr = ai_min.mean() - 2 * ai_min.std()
        ai_low = pd.Series((ai_min < thr).to_numpy(), index=df["id"].astype("int64").to_numpy())

    refs = {}
    for m in metric_list():
        col = m["column"]
        jcol = m["jdg"]
        lo, hi = thresholds.get((m["tool"], m["metric"]), (None, None))
        sel = ["id", "measured_at", col] + ([jcol] if jcol else [])
        ren = {col: "v", **({jcol: "j"} if jcol else {})}
        sub = df.loc[df[col].notna(), sel].rename(columns=ren)
        v_all = sub["v"].to_numpy(dtype="float64")
        # Populasi utama = nilai dengan judgement Pass (nilai Fail di tool routing = pindah SET)
        main = (sub["j"] == 1).to_numpy() if jcol else np.ones(len(sub), dtype=bool)
        if main.sum() < 2:
            main = np.ones(len(sub), dtype=bool)
        sub_main = sub[main]
        stt = basic_stats(v_all[main], lo, hi)
        st_all = basic_stats(v_all, lo, hi)
        for key in ("n", "min", "max", "near_pct", "out_of_limit"):
            stt[key] = st_all[key]
        fail = int((sub["j"] == 0).sum()) if jcol else None
        rv = _main_values(ref_df, col, jcol)
        ref_mean = float(rv.mean()) if len(rv) else None
        ref_std = float(rv.std()) if len(rv) > 1 else None
        if ref_mean is not None and ref_std:
            refs[col] = (ref_mean, ref_std)
        extra = {"n_main": int(main.sum())}
        if m["type"] == "ai":
            tool = next(t for t in tools() if t["code"] == m["tool"])
            classes = df.loc[df[tool["class"]].notna(), tool["class"]].astype(str).value_counts()
            extra["classes"] = {str(k): int(c) for k, c in classes.items()}
        spikes = 0
        if v_all.size:
            f1, ids = rule_r1(sub, m, ai_low)
            spikes = len(ids)
            extra["spike_ids"] = ids[:500]
            if f1:
                run["findings"].append(f1)
            if ref_mean is not None and ref_std:
                f2 = rule_r2(sub_main, m, ref_mean, ref_std, base_mode, ref_mean if base_ok else None,
                             ref_std if base_ok else None)
                if f2:
                    run["findings"].append(f2)
            f3 = rule_r3(stt, m, lo, hi)
            if f3:
                run["findings"].append(f3)
        run["stats"].append({"tool_code": m["tool"], "metric": m["metric"], "column_name": col, "n": stt["n"],
                             "n_parts": len(df), "mean": stt["mean"], "std": stt["std"], "min": stt["min"],
                             "max": stt["max"], "ucl": stt["ucl"], "lcl": stt["lcl"], "lower_limit": lo,
                             "upper_limit": hi, "cpk": stt["cpk"], "near_pct": stt["near_pct"], "fail_count": fail,
                             "out_of_limit": stt["out_of_limit"], "spike_count": spikes, "extra": extra})

    bucket = shiftmod.bucket_of(df["measured_at"], prod_date, scope)
    run["findings"] += rule_r4(df, bucket, refs)
    f5, note5 = rule_r5(df)
    run["findings"] += f5
    if note5:
        run["notes"].append(note5)
    if scope == "day":
        run["findings"] += rule_r6(df)
    for fn in (rule_r7, rule_r8):
        f, note = fn(df, b, base_ok)
        run["findings"] += f
        if note:
            run["notes"].append(note)
    f9, note9 = rule_r9(df)
    run["findings"] += f9
    if note9:
        run["notes"].append(note9)

    run["findings"] = consolidate_r2(run["findings"])
    run["findings"].sort(key=lambda f: (-SEV_RANK[f["severity"]], f["rule_code"]))
    worst = max((SEV_RANK[f["severity"]] for f in run["findings"]), default=-1)
    run["status"] = "kritis" if worst == 2 else ("perhatian" if worst == 1 else "normal")
    run["anomaly_count"] = len(run["findings"])
    run["baseline_mode"] = base_mode
    run["baseline_info"] = binfo
    run["summary"]["notes"] = run["notes"]
    run["duration_ms"] = int((time.perf_counter() - t0) * 1000)
    return run


# --------------------------------------------------------------------------------------
# Simpan & orkestrasi
# --------------------------------------------------------------------------------------
def save_run(conn, run: dict) -> int:
    dumps = emit.dumps
    with conn.cursor() as cur:
        cur.execute("DELETE FROM analysis_runs WHERE prod_date=%s AND scope=%s AND model=%s",
                    (run["prod_date"], run["scope"], run["model"]))
        cur.execute(
            "INSERT INTO analysis_runs (prod_date, scope, model, window_start, window_end, program_rev, parts_count, "
            "ok_count, ng_count, okstar_count, unknown_count, yield_pct, status, anomaly_count, baseline_mode, "
            "baseline_info, summary, duration_ms, created_at, updated_at) "
            "VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,NOW(),NOW())",
            (run["prod_date"], run["scope"], run["model"], run["window_start"], run["window_end"],
             run["program_rev"], run["parts_count"], run["ok_count"], run["ng_count"], run["okstar_count"],
             run["unknown_count"], _f(run["yield_pct"]), run["status"], run["anomaly_count"], run["baseline_mode"],
             dumps(run["baseline_info"]), dumps(run["summary"]), run["duration_ms"]))
        run_id = cur.lastrowid
        if run["stats"]:
            cur.executemany(
                "INSERT INTO analysis_stats (run_id, tool_code, metric, column_name, n, n_parts, mean, std, min, max, "
                "ucl, lcl, lower_limit, upper_limit, cpk, near_pct, fail_count, out_of_limit, spike_count, extra) "
                "VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s)",
                [(run_id, s["tool_code"], s["metric"], s["column_name"], s["n"], s["n_parts"], _f(s["mean"]),
                  _f(s["std"]), _f(s["min"]), _f(s["max"]), _f(s["ucl"]), _f(s["lcl"]), _f(s["lower_limit"]),
                  _f(s["upper_limit"]), _f(s["cpk"]), _f(s["near_pct"]), s["fail_count"], s["out_of_limit"],
                  s["spike_count"], dumps(s["extra"])) for s in run["stats"]])
        if run["findings"]:
            cur.executemany(
                "INSERT INTO anomalies (run_id, prod_date, scope, model, rule_code, rule_name, severity, tool_code, "
                "metric, title, message, suspected_cause, occurred_at, value_count, details, created_at, updated_at) "
                "VALUES (%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,%s,NOW(),NOW())",
                [(run_id, run["prod_date"], run["scope"], run["model"], f["rule_code"], f["rule_name"],
                  f["severity"], f["tool_code"], f["metric"], f["title"], f["message"], f["suspected_cause"],
                  f["occurred_at"], f["value_count"], dumps(f["details"])) for f in run["findings"]])
    return run_id


def analyze_date(conn, prod_date: date, logger=None) -> list[dict]:
    st = settings()["analysis"]
    day_df = load_parts(conn, prod_date)
    if day_df.empty:
        execute(conn, "DELETE FROM analysis_runs WHERE prod_date=%s", (prod_date,))
        conn.commit()
        return []
    base_all = load_baseline(conn, prod_date, int(st["baseline_days"]))
    models = sorted({str(m) for m in day_df["model"].dropna().tolist()})
    model_keys = ["*"] + (models if len(models) > 1 else [])
    execute(conn, "DELETE FROM analysis_runs WHERE prod_date=%s AND model NOT IN ({})".format(
        ",".join(["%s"] * len(model_keys))), (prod_date, *model_keys))
    out = []
    for mk in model_keys:
        dfm = day_df if mk == "*" else day_df[day_df["model"] == mk]
        basem = base_all if mk == "*" or base_all.empty else base_all[base_all["model"] == mk]
        revs = dfm["program_rev"].dropna()
        rev = str(revs.mode().iloc[0]) if len(revs) else None
        th = load_thresholds(conn, rev)
        for scope in shiftmod.SCOPES:
            sh = shiftmod.scope_shift(scope)
            dfs = dfm if sh is None else dfm[dfm["shift"] == sh]
            run = analyze_scope(dfs.reset_index(drop=True), prod_date, scope, mk, basem, th, rev)
            save_run(conn, run)
            out.append(run)
            if logger is not None and mk == "*":
                crit = sum(1 for f in run["findings"] if f["severity"] == "critical")
                warn = sum(1 for f in run["findings"] if f["severity"] == "warning")
                label = shiftmod.scope_label(scope)
                if run["status"] == "kosong":
                    logger.info(f"  {prod_date:%d-%m-%Y} {label}: belum ada data.")
                else:
                    codes = sorted({f["rule_code"] for f in run["findings"]})
                    msg = (f"  {prod_date:%d-%m-%Y} {label}: {_int(run['parts_count'])} part, "
                           f"yield {_fmt(run['yield_pct'], 2)}%, temuan {len(run['findings'])}"
                           + (f" ({', '.join(codes)})" if codes else "") + f" → status {run['status'].upper()}")
                    (logger.warn if crit or warn else logger.ok)(msg)
    conn.commit()
    return out


def analyze_dates(conn, dates, logger=None) -> list[dict]:
    out = []
    for d in sorted(set(dates)):
        if isinstance(d, str):
            d = datetime.strptime(d, "%Y-%m-%d").date()
        out += analyze_date(conn, d, logger)
    return out
