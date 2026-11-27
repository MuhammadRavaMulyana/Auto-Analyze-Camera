"""Engine auto analysis parameter kamera Vision AI (program SA Rev 02, Line 4).

Modul:
- parser    : baca CSV/XLSX hasil kamera, deteksi header & petakan kolom per revisi
- sequence  : hitung ulang SET aktif, hasil sisi FRONT/REAR (OK, OK*, NG), Total Status
- shift     : tanggal produksi & shift (Shift 1 07.30-20.00, Shift 2 20.00-07.30)
- ingest    : collector -> MySQL
- analysis  : statistik per tool + aturan R1-R9 + dugaan penyebab
- export    : laporan Excel (dengan grafik) / CSV per shift & harian
"""

__version__ = "1.0.0"
