"""Output NDJSON ke stdout supaya Laravel bisa men-stream log ke browser baris per baris."""
from __future__ import annotations

import json
import math
import sys
from datetime import date, datetime


def _default(o):
    if isinstance(o, datetime):
        return o.strftime("%Y-%m-%d %H:%M:%S")
    if isinstance(o, date):
        return o.isoformat()
    try:
        import numpy as np

        if isinstance(o, np.integer):
            return int(o)
        if isinstance(o, np.floating):
            v = float(o)
            return None if math.isnan(v) else v
        if isinstance(o, np.bool_):
            return bool(o)
    except ImportError:  # pragma: no cover
        pass
    return str(o)


def _clean(obj):
    """Ganti NaN/inf jadi None supaya JSON valid."""
    if isinstance(obj, float):
        return None if (math.isnan(obj) or math.isinf(obj)) else obj
    if isinstance(obj, dict):
        return {k: _clean(v) for k, v in obj.items()}
    if isinstance(obj, (list, tuple)):
        return [_clean(v) for v in obj]
    return obj


def dumps(obj) -> str:
    return json.dumps(_clean(obj), ensure_ascii=False, default=_default)


_text_mode = False
_TAGS = {"info": "INFO ", "ok": "OK   ", "warn": "WARN ", "error": "ERROR"}


def set_text_mode(on: bool = True) -> None:
    """Output teks biasa untuk terminal / file log (dipakai `cli.py watch --text`): hanya baris log yang
    dicetak, lengkap dengan tanggal; baris progress & result tidak dicetak."""
    global _text_mode
    _text_mode = bool(on)


def _write(obj: dict) -> None:
    if _text_mode:
        if obj.get("type") != "log":
            return
        tag = _TAGS.get(obj.get("level"), "INFO ")
        sys.stdout.write(f"{datetime.now():%Y-%m-%d %H:%M:%S} [{tag}] {obj.get('msg', '')}\n")
        sys.stdout.flush()
        return
    sys.stdout.write(dumps(obj) + "\n")
    sys.stdout.flush()


def log(msg: str, level: str = "info") -> None:
    _write({"type": "log", "level": level, "ts": datetime.now().strftime("%H:%M:%S"), "msg": msg})


def info(msg: str) -> None:
    log(msg, "info")


def ok(msg: str) -> None:
    log(msg, "ok")


def warn(msg: str) -> None:
    log(msg, "warn")


def error(msg: str) -> None:
    log(msg, "error")


def progress(pct: float, stage: str = "") -> None:
    _write({"type": "progress", "pct": round(float(pct), 1), "stage": stage})


def result(payload: dict) -> None:
    _write({"type": "result", **payload})
