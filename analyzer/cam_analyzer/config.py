"""Konfigurasi bersama: koneksi DB (dari env / .env Laravel), registry tool, settings."""
from __future__ import annotations

import json
import os
from functools import lru_cache
from pathlib import Path

ANALYZER_DIR = Path(__file__).resolve().parent.parent
PROJECT_DIR = ANALYZER_DIR.parent
CONFIG_DIR = ANALYZER_DIR / "config"

_QUOTES = ("'", '"')


def _parse_env_file(path: Path) -> dict:
    data: dict[str, str] = {}
    if not path.exists():
        return data
    for raw in path.read_text(encoding="utf-8", errors="replace").splitlines():
        line = raw.strip()
        if not line or line.startswith("#") or "=" not in line:
            continue
        key, _, val = line.partition("=")
        key = key.strip()
        if key.startswith("export "):
            key = key[7:].strip()
        val = val.strip()
        if len(val) >= 2 and val[0] == val[-1] and val[0] in _QUOTES:
            val = val[1:-1]
        elif " #" in val:
            val = val.split(" #", 1)[0].rstrip()
        data[key] = val
    return data


@lru_cache(maxsize=1)
def env() -> dict:
    """Nilai .env Laravel, ditimpa environment variable proses (yang dikirim Laravel)."""
    merged = _parse_env_file(PROJECT_DIR / ".env")
    for key, val in os.environ.items():
        if key.startswith(("DB_", "ANALYZER_", "APP_", "COLLECTOR_")):
            merged[key] = val
    return merged


def _env_float(e: dict, key: str, default: float) -> float:
    try:
        return float(str(e.get(key) or "").strip() or default)
    except ValueError:
        return float(default)


def _env_bool(e: dict, key: str, default: bool = False) -> bool:
    val = str(e.get(key) or "").strip().strip("()").lower()
    if not val:
        return default
    return val in ("1", "true", "yes", "on", "ya")


def collector_config() -> dict:
    """Pengaturan collector folder FTP kamera (COLLECTOR_* di .env).

    COLLECTOR_DIR relatif dihitung dari root project (bukan folder kerja proses), supaya sama saat
    dijalankan dari Laravel, terminal, maupun Windows Task Scheduler."""
    e = env()
    raw = (e.get("COLLECTOR_DIR") or "").strip()
    folder = None
    if raw:
        p = Path(raw).expanduser()
        folder = p if p.is_absolute() else PROJECT_DIR / p
    return {
        "dir": folder,
        "interval": max(1.0, _env_float(e, "COLLECTOR_INTERVAL", 30)),
        "stable_seconds": max(0.0, _env_float(e, "COLLECTOR_STABLE_SECONDS", 5)),
        "recursive": _env_bool(e, "COLLECTOR_RECURSIVE", False),
        "pattern": (e.get("COLLECTOR_PATTERN") or "*").strip() or "*",
    }


def db_config() -> dict:
    e = env()
    return {
        "host": e.get("DB_HOST") or "127.0.0.1",
        "port": int(e.get("DB_PORT") or 3306),
        "user": e.get("DB_USERNAME") or "root",
        "password": e.get("DB_PASSWORD") or "",
        "database": e.get("DB_DATABASE") or "cam_analyzer",
    }


@lru_cache(maxsize=1)
def tools_config() -> dict:
    return json.loads((CONFIG_DIR / "tools.json").read_text(encoding="utf-8"))


@lru_cache(maxsize=1)
def settings() -> dict:
    return json.loads((CONFIG_DIR / "settings.json").read_text(encoding="utf-8"))


def tools() -> list[dict]:
    return tools_config()["tools"]


def tool_by_code(code: str) -> dict | None:
    for t in tools():
        if t["code"] == code:
            return t
    return None


def metric_list() -> list[dict]:
    """Daftar datar semua metrik numerik (1 entri per kolom nilai)."""
    out = []
    for t in tools():
        for m in t["metrics"]:
            out.append({
                "tool": t["code"],
                "tool_label": t["label"],
                "metric": m["key"],
                "column": m["column"],
                "label": m["label"],
                "unit": m.get("unit", ""),
                "type": t["type"],
                "group": t["group"],
                "jdg": t.get("jdg"),
                "default": m.get("default") or {},
                "display": t["label"] if len(t["metrics"]) == 1 else f"{t['label']} {m['key'].upper()}",
            })
    return out


def value_columns() -> list[str]:
    return [m["column"] for m in metric_list()]


def jdg_columns() -> list[str]:
    return [t["jdg"] for t in tools() if t.get("jdg")]


def class_columns() -> list[str]:
    return [t["class"] for t in tools() if t.get("class")]


def rule(code: str) -> dict:
    return settings()["rules"][code]


@lru_cache(maxsize=1)
def custom_aliases() -> dict:
    """Override pemetaan kolom opsional: analyzer/config/column_map.json
    Format: {"aliases": {"edge_x": ["XEDGEMM", "POSISI X"]}}"""
    path = CONFIG_DIR / "column_map.json"
    if not path.exists():
        return {}
    try:
        data = json.loads(path.read_text(encoding="utf-8"))
        return data.get("aliases", {}) or {}
    except (OSError, ValueError):
        return {}
