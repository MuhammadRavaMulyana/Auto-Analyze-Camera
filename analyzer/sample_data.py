#!/usr/bin/env python
"""Generator data contoh hasil kamera (format Data Output usulan PRD: nilai + judgement 20 tool).

Dipakai untuk uji coba selama file asli VS Creator belum tersedia (Fase 0).
Menghasilkan 1 file CSV per tanggal kalender di folder samples/ :
    L4_SA_Rev02_20261121.csv ... L4_SA_Rev02_20261126.csv

Skenario yang disisipkan (untuk menguji aturan R1-R9):
  * 25-11 Shift 1 09:00-11:30 : tetesan oli -> lonjakan PART & race + skor AI turun (R1)
  * mulai 25-11 07:30         : jig 7 bergeser +3 px di EDGE X (R5)
  * 25-11 Shift 2 (malam)     : lighting turun -> intensitas & skor AI turun, lebar tepi naik,
                                OK* naik, SET 2-4 naik, Total Status SET 2-4 terlewat (R3,R4,R6,R7,R8,R9)
  * 26-11 Shift 1             : kerak -> F RACE IN drift naik perlahan (R2)

Pemakaian:  python sample_data.py [--out ../samples] [--start 2026-11-21] [--end "2026-11-26 10:40"]
"""
from __future__ import annotations

import argparse
import csv
from datetime import date, datetime, time, timedelta
from pathlib import Path

import numpy as np

HERE = Path(__file__).resolve().parent

LIM = {
    "edge_x": (500.0, 524.0), "edge_y": (372.0, 396.0),
    "swash": (78.0, 92.0), "part": (135.0, 150.0), "part2": (110.0, 126.0),
    "race_in": (23.5, 25.5), "race_out": (31.0, 33.0), "ai": 70.0,
}
BREAKS = [((7, 20), (7, 40)), ((9, 30), (9, 40)), ((12, 0), (12, 40)), ((15, 0), (15, 10)), ((18, 0), (18, 30)),
          ((19, 55), (20, 10)), ((22, 0), (22, 10)), ((0, 0), (0, 40)), ((3, 0), (3, 10)), ((5, 30), (5, 45))]

HEADER = (["Date", "Time", "Model", "Program", "Counter", "Jig", "Image File",
           "EDGE X", "EDGE Y", "EDGE Judge",
           "SWASH TO JIG", "SWASH TO JIG Judge", "PART", "PART Judge", "PART 2", "PART 2 Judge"]
          + [f"{side} {n} {k}" for side in ("FRONT", "REAR") for n in range(1, 5) for k in ("Class", "Score", "Judge")]
          + [f"{s} RACE {io}{ng}{k}" for ng in ("", " NG") for s in ("F", "R") for io in ("IN", "OUT")
             for k in ("", " Judge")]
          + ["Intensity", "Total Status"])


def prod_shift(t: datetime) -> tuple[date, int]:
    tod = t.hour * 60 + t.minute
    shift = 1 if 450 <= tod < 1200 else 2
    pd_ = t.date() if tod >= 450 else t.date() - timedelta(days=1)
    return pd_, shift


def in_break(t: datetime) -> datetime | None:
    for (h0, m0), (h1, m1) in BREAKS:
        a = datetime.combine(t.date(), time(h0, m0))
        b = datetime.combine(t.date(), time(h1, m1))
        if a <= t < b:
            return b
    return None


def jdg(v: float | None, lo: float | None, hi: float | None) -> str:
    if v is None:
        return ""
    if lo is not None and v < lo:
        return "NG"
    if hi is not None and v > hi:
        return "NG"
    return "OK"


def fmt(v, d=3) -> str:
    return "" if v is None else f"{v:.{d}f}"


def generate(start: datetime, end: datetime, seed: int = 20261126) -> list[list[str]]:
    rng = np.random.default_rng(seed)
    rows = []
    t = start
    counter = 120000
    d25 = date(2026, 11, 25)
    d26 = date(2026, 11, 26)
    while True:
        t += timedelta(seconds=float(rng.uniform(24, 34)))
        nb = in_break(t)
        if nb:
            t = nb
            continue
        if t >= end:
            break
        counter += 1
        pdate, shift = prod_shift(t)
        jig = (counter % 11) + 1
        night_light = pdate == d25 and shift == 2
        oil = (pdate == d25 and shift == 1 and time(9, 0) <= t.time() < time(11, 30) and rng.random() < 0.06)
        kerak = 0.0
        if pdate == d26:
            hrs = (t - datetime.combine(d26, time(7, 30))).total_seconds() / 3600
            kerak = 0.45 * max(0.0, min(1.0, hrs / 3.0))

        # ----- kondisi part & routing
        p_set = [0.80, 0.11, 0.05, 0.04] if night_light else [0.915, 0.04, 0.02, 0.025]
        cond = int(rng.choice([1, 2, 3, 4], p=p_set))
        width_shift = 1.2 if night_light else 0.0  # gambar lebih gelap -> tepi terbaca lebih lebar

        edge_x = rng.normal(512.0, 1.1) + (3.2 if (jig == 7 and pdate >= d25) else 0.0) + (0.4 if night_light else 0)
        edge_y = rng.normal(384.0, 0.9)
        if rng.random() < 0.0005:
            edge_x += rng.choice([-1, 1]) * 14.0

        swash = part = part2 = None
        if cond == 4:
            swash = rng.normal(95.5, 1.2)
        else:
            swash = rng.normal(85.0, 1.5) + width_shift * 1.5
            if cond == 1:
                part = rng.normal(142.0, 1.7) + width_shift * 1.7 + (5.5 if oil else 0.0)
            else:
                part = rng.normal(153.5 if cond == 2 else 154.5, 1.3)
                part2 = rng.normal(118.0, 2.0) if cond == 2 else rng.normal(129.5, 1.3)
        sw_j = jdg(swash, *LIM["swash"])
        pa_j = jdg(part, *LIM["part"]) if part is not None else ""
        p2_j = jdg(part2, *LIM["part2"]) if part2 is not None else ""
        # routing aktual mengikuti judgement (nilai mepet bisa pindah SET)
        if sw_j == "NG":
            active, part, pa_j, part2, p2_j = 4, None, "", None, ""
        elif pa_j == "OK":
            active, part2, p2_j = 1, None, ""
        else:
            if part2 is None:
                part2 = rng.normal(118.0, 2.0)
                p2_j = jdg(part2, *LIM["part2"])
            active = 2 if p2_j == "OK" else 3

        # ----- AI (FRONT n / REAR n untuk SET aktif)
        true_ng_side = None
        if rng.random() < 0.003:
            true_ng_side = rng.choice(["front", "rear"])
        p_mj = 0.028 if night_light else 0.0035
        ai = {}
        for side in ("front", "rear"):
            if true_ng_side == side:
                score = float(np.clip(rng.normal(18.0, 9.0), 0, 100))
            elif rng.random() < p_mj:
                score = float(np.clip(rng.normal(58.0, 8.0), 0, 100))
            else:
                score = float(np.clip(rng.normal(86.5, 4.5) if night_light else rng.normal(93.5, 2.2), 0, 99.9))
            if oil:
                score = float(np.clip(score - 25.0, 0, 100))
            cls = "OK" if score >= 50 else "NG"
            ai[side] = (cls, score, "OK" if (cls == "OK" and score >= LIM["ai"]) else "NG")

        # ----- race (SET 1 saja)
        race = {}
        if active == 1:
            for side, pfx in (("front", "F"), ("rear", "R")):
                ng_path = ai[side][2] == "NG"
                for io, nom, sd, lim in (("IN", 24.5, 0.12, LIM["race_in"]), ("OUT", 32.0, 0.15, LIM["race_out"])):
                    v = rng.normal(nom, sd) + width_shift * sd * 0.8
                    if true_ng_side == side:
                        v = rng.normal(lim[1] + 0.8, 0.2)
                    if oil:
                        v += 0.7
                    if pfx == "F" and io == "IN":
                        v += kerak
                    key = f"{pfx} RACE {io}{' NG' if ng_path else ''}"
                    race[key] = (v, jdg(v, *lim))

        intensity = rng.normal(158.0, 4.0) if night_light else rng.normal(186.0, 3.0)

        # ----- hasil & Total Status kamera
        def side_res(side):
            cls, score, j = ai[side]
            if active == 1:
                pfx = "F" if side == "front" else "R"
                keys = [k for k in race if k.startswith(pfx + " ")]
                races = [race[k][1] for k in keys]
                if j == "OK":
                    return "OK" if all(r == "OK" for r in races) else "NG"
                return "OK*" if races and all(r == "OK" for r in races) else "NG"
            return j

        fr, rr = side_res("front"), side_res("rear")
        edge_j = "OK" if (LIM["edge_x"][0] <= edge_x <= LIM["edge_x"][1]
                          and LIM["edge_y"][0] <= edge_y <= LIM["edge_y"][1]) else "NG"
        total = "OK" if (edge_j == "OK" and fr in ("OK", "OK*") and rr in ("OK", "OK*")) else "NG"
        cam_total = total
        # Malam 25-11: centang Total Status FRONT/REAR SET 2-4 terlewat -> kamera tetap OK
        if night_light and active in (2, 3, 4) and total == "NG" and edge_j == "OK" and rng.random() < 0.7:
            cam_total = "OK"

        row = [t.strftime("%Y/%m/%d"), t.strftime("%H:%M:%S"), "SA11/13", "SA Rev 02", str(counter), str(jig),
               f"{t:%Y%m%d_%H%M%S}_{counter:07d}.jpg",
               fmt(edge_x), fmt(edge_y), edge_j,
               fmt(swash), sw_j, fmt(part), pa_j, fmt(part2), p2_j]
        for side in ("front", "rear"):
            for n in range(1, 5):
                if n == active:
                    cls, score, j = ai[side]
                    row += [cls, fmt(score, 2), j]
                else:
                    row += ["", "", ""]
        for ng in ("", " NG"):
            for s in ("F", "R"):
                for io in ("IN", "OUT"):
                    key = f"{s} RACE {io}{ng}"
                    if key in race:
                        v, j = race[key]
                        row += [fmt(v), j]
                    else:
                        row += ["", ""]
        row += [fmt(intensity, 1), cam_total]
        rows.append((t, row))
    return rows


def main() -> None:
    ap = argparse.ArgumentParser()
    ap.add_argument("--out", default=str(HERE.parent / "samples"))
    ap.add_argument("--start", default="2026-11-21 07:30")
    ap.add_argument("--end", default="2026-11-26 10:40")
    ap.add_argument("--seed", type=int, default=20261126)
    a = ap.parse_args()
    start = datetime.strptime(a.start, "%Y-%m-%d %H:%M") if " " in a.start else datetime.strptime(a.start, "%Y-%m-%d")
    end = datetime.strptime(a.end, "%Y-%m-%d %H:%M")
    rows = generate(start, end, a.seed)
    out = Path(a.out)
    out.mkdir(parents=True, exist_ok=True)
    by_day: dict[date, list] = {}
    for t, row in rows:
        by_day.setdefault(t.date(), []).append(row)
    for d, items in sorted(by_day.items()):
        path = out / f"L4_SA_Rev02_{d:%Y%m%d}.csv"
        with open(path, "w", newline="", encoding="utf-8") as f:
            w = csv.writer(f)
            w.writerow(HEADER)
            w.writerows(items)
        print(f"{path.name}: {len(items)} baris")


if __name__ == "__main__":
    main()
