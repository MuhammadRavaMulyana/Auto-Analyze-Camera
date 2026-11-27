"""Hitung ulang sequence program FRONT/REAR SA (PRD: Sequence Program & Routing Matriks).

Routing (Edge Width):
  SWASH TO JIG Fail            -> SET 4
  SWASH TO JIG Pass, PART Pass -> SET 1
  PART Fail, PART 2 Pass       -> SET 2
  PART Fail, PART 2 Fail       -> SET 3

Hasil sisi (FRONT / REAR):
  SET 1 : AI Pass -> RACE IN + RACE OUT     : keduanya Pass -> OK , salah satu Fail -> NG
          AI Fail -> RACE IN NG + RACE OUT NG : keduanya Pass -> OK*, salah satu Fail -> NG
  SET 2-4 : hasil sisi = hasil AI (tanpa verifikasi race)

Total Status: OK jika FRONT dan REAR = OK/OK*; EDGE Fail selalu NG.
"""
from __future__ import annotations

import math

import pandas as pd

PASS, FAIL = 1, 0


def _j(v) -> int | None:
    if v is None:
        return None
    try:
        if pd.isna(v):
            return None
    except (TypeError, ValueError):
        pass
    try:
        f = float(v)
    except (TypeError, ValueError):
        return None
    if math.isnan(f):
        return None
    return PASS if f >= 0.5 else FAIL


def _present(*vals) -> bool:
    for v in vals:
        if v is None:
            continue
        try:
            if pd.isna(v):
                continue
        except (TypeError, ValueError):
            pass
        return True
    return False


def route(swash, part, part2) -> int | None:
    if swash is None:
        return None
    if swash == FAIL:
        return 4
    if part is None:
        return None
    if part == PASS:
        return 1
    if part2 is None:
        return None
    return 2 if part2 == PASS else 3


def side_result(set_no: int | None, ai: int | None, race_ok: list, race_ng: list) -> str | None:
    if ai is None:
        return None
    if set_no == 1:
        if ai == PASS:
            races = [r for r in race_ok if r is not None]
            if not races:
                return "OK"
            return "OK" if all(r == PASS for r in races) else "NG"
        races = [r for r in race_ng if r is not None]
        if not races:
            return "NG"
        return "OK*" if all(r == PASS for r in races) else "NG"
    return "OK" if ai == PASS else "NG"


def total_status(edge: int | None, front: str | None, rear: str | None) -> str | None:
    if edge == FAIL:
        return "NG"
    if front == "NG" or rear == "NG":
        return "NG"
    if front in ("OK", "OK*") and rear in ("OK", "OK*"):
        return "OK"
    return None


def compute(df: pd.DataFrame) -> pd.DataFrame:
    """Tambahkan kolom: set_no, set_inferred, front_result, rear_result, total_status,
    logic_mismatch, exec_violation."""
    set_no, inferred, front_res, rear_res, total, mismatch, violation = [], [], [], [], [], [], []

    cols = df.columns
    get = lambda r, c: getattr(r, c) if c in cols else None  # noqa: E731

    for r in df.itertuples(index=False):
        swash, part, part2 = _j(get(r, "swash_jdg")), _j(get(r, "part_jdg")), _j(get(r, "part2_jdg"))
        edge = _j(get(r, "edge_jdg"))
        s = route(swash, part, part2)
        inf = 0
        ran_sets = [n for n in range(1, 5)
                    if _present(get(r, f"f{n}_jdg"), get(r, f"f{n}_score"), get(r, f"f{n}_class"),
                                get(r, f"r{n}_jdg"), get(r, f"r{n}_score"), get(r, f"r{n}_class"))]
        if s is None and len(ran_sets) == 1:
            s, inf = ran_sets[0], 1

        notes: list[str] = []
        # Execute Condition: tool hanya boleh jalan sesuai hasil tool sebelumnya
        if swash == FAIL and _present(get(r, "part_w"), get(r, "part_jdg")):
            notes.append("PART jalan saat SWASH TO JIG Fail")
        if part == PASS and _present(get(r, "part2_w"), get(r, "part2_jdg")):
            notes.append("PART 2 jalan saat PART Pass")
        if s is not None:
            extra = [n for n in ran_sets if n != s]
            if extra:
                notes.append("AI SET " + ",".join(map(str, extra)) + f" jalan saat SET {s} aktif")

        res = {}
        for side, p in (("front", "f"), ("rear", "r")):
            if s is None:
                res[side] = None
                continue
            ai = _j(get(r, f"{p}{s}_jdg"))
            race_ok = [_j(get(r, f"{p}_race_in_jdg")), _j(get(r, f"{p}_race_out_jdg"))]
            race_ng = [_j(get(r, f"{p}_race_in_ng_jdg")), _j(get(r, f"{p}_race_out_ng_jdg"))]
            res[side] = side_result(s, ai, race_ok, race_ng)
            if s == 1 and ai is not None:
                if ai == PASS and _present(get(r, f"{p}_race_in_ng_w"), get(r, f"{p}_race_in_ng_jdg"),
                                           get(r, f"{p}_race_out_ng_w"), get(r, f"{p}_race_out_ng_jdg")):
                    notes.append(f"{p.upper()} RACE NG jalan saat AI {p.upper()}1 Pass")
                if ai == FAIL and _present(get(r, f"{p}_race_in_w"), get(r, f"{p}_race_in_jdg"),
                                           get(r, f"{p}_race_out_w"), get(r, f"{p}_race_out_jdg")):
                    notes.append(f"{p.upper()} RACE jalan saat AI {p.upper()}1 Fail")

        tot = total_status(edge, res["front"], res["rear"])
        cam = get(r, "total_status_cam")
        cam = cam if isinstance(cam, str) and cam in ("OK", "NG") else None
        mm = int(tot is not None and cam is not None and tot != cam)
        if tot is None and cam is not None:
            tot = cam  # tidak bisa dihitung ulang -> pakai status kamera

        set_no.append(s)
        inferred.append(inf)
        front_res.append(res["front"])
        rear_res.append(res["rear"])
        total.append(tot)
        mismatch.append(mm)
        violation.append("; ".join(notes)[:255] if notes else None)

    out = df.copy()
    out["set_no"] = pd.array(set_no, dtype="Int64")
    out["set_inferred"] = inferred
    out["front_result"] = front_res
    out["rear_result"] = rear_res
    out["total_status"] = total
    out["logic_mismatch"] = mismatch
    out["exec_violation"] = violation
    return out
