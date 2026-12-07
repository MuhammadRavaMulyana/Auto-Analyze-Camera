"""Unit test tracing log mesin Line 1 (tanpa database).

Jalankan dari folder analyzer:   .venv/Scripts/python -m unittest discover -s tests -v
Contoh isi file diambil dari format asli mesin (baris judul, header "DATA No","DATE","TIME","INTERVAL",...).
"""
from __future__ import annotations

import sys
import tempfile
import unittest
from datetime import date
from pathlib import Path

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from cam_analyzer import trace  # noqa: E402

HDR = '"DATA No"     ,"DATE"     ,"TIME"     ,"INTERVAL"     '
SAMPLES = {
    "request": '"Request"   \n' + HDR + ',"yyyy"  ,"mmdd"  ,"serial"  \n'
               '         0,2026/11/24,08:59:54,         0,2026,1124,0212\n'
               '         0,2026/11/24,09:00:26,         0,2026,1124,211\n',
    "tightening": '"Tightening"\n' + HDR + ',"Torque","EM00500","EM00501","DM01200","DM01201","DM01202"\n'
                  '         0,2000/08/24,19:17:28,         0, 1267, 0, 0,2026,1116,0511\n'
                  '         0,2026/11/16,10:02:03,         0, 1250, 0, 0,2026,1116,0512\n',
    "weight1": '"WEIGHT1"\n' + HDR + ',"DC CODE","UPPER","LOWER","WEIGHT","serial"\n'
               '         0,2026/10/20,16:18:11,         0, 233,15000, 5000,11339,0151\n',
    "w2_final": '"Data_fin_wei"\n' + HDR + ',"Timbagnan"\n'
                '         0,2026/11/24,10:00:00,         0,11866\n',
    "cbt3": '"CAMERA_BOLT_THROUGH"\n' + HDR + ',"DC_CODE","LONG","SHORT"\n'
            '         0,2026/10/20,18:38:25,         0, 932, 0, 765848\n',
    "camera_ai": 'No,Date,Time,Result\n1,2026/11/24,10:00:00,OK\n',
    # Empty Weight: nama kolom memakai alamat memori PLC, kolom Timbangan = berat kosong
    "ew_complete": '"COMPLETE"\n' + HDR + ',"D08085","D08080","D08081","D08082","Timbangan"\n'
                   '         0,2000/03/28,16:36:18,         0,0243,2026,1204,2836,3480\n'
                   '         0,2000/03/28,16:36:33,         0,0243,2026,1204,2954,3477\n',
    # Empty Weight log0 lama: tidak ada baris nama kolom, dan lebar baris berubah di tengah file
    "ew_qr_tanpa_header": '"QR_Read"\n'
                          '         0,2000/03/28,04:35:30,         0,2026,1204,0850\n'
                          '         0,2000/03/28,04:35:44,         0,2026,1204,0883\n'
                          '         0,2000/03/28,04:35:58,         0,2026,1204,0897\n'
                          '         0,2000/03/30,11:09:27,         0,0409,2026,1205,3701\n'
                          '         0,2000/03/30,11:09:42,         0,0409,2026,1205,3702\n',
}


class TraceTest(unittest.TestCase):
    def setUp(self):
        self.tmp = tempfile.TemporaryDirectory()
        self.dir = Path(self.tmp.name)

    def tearDown(self):
        self.tmp.cleanup()

    def table(self, key: str, name: str = "x.csv") -> trace.LogTable:
        p = self.dir / name
        p.write_text(SAMPLES[key], encoding="utf-8")
        return trace.read_table(p)

    # ------------------------------------------------------------------ kode standar
    def test_codes(self):
        self.assertEqual([trace.code_of(p["key"], 0) for p in trace.positions()], [10, 20, 30, 40, 50])
        self.assertEqual(trace.code_of("PRV", 1), 41)
        self.assertEqual(trace.code_of("W1", 3), 13)

    def test_standard_name_regex(self):
        for ok in ("PRV_MC1_R_261124", "W2_MC2_P_261124_095928", "CBT_MC3_C_261121-2", "ew_mc0_b_261201"):
            self.assertIsNotNone(trace.STD_RE.match(ok), ok)
        for bad in ("PRV_MC4_R_261124", "log004_Request_261124", "PRV_MC1_X_261124"):
            self.assertIsNone(trace.STD_RE.match(bad), bad)

    # ------------------------------------------------------------------ deteksi pos & log
    def test_single_file_without_folder_knows_log_but_not_pos(self):
        det = trace.detect(self.table("request"), "log004_Request_261124.csv", "log004_Request_261124.csv")
        self.assertEqual(det.log_no, 1)
        self.assertIsNone(det.pos_key)  # pos dipastikan lewat cocok data / pilihan user
        self.assertEqual(det.date_token, "261124")

    def test_folder_gives_position(self):
        det = trace.detect(self.table("request"), "log004_Request_261124.csv",
                           "Line1/04. PRV/01. 26 November 26/log1/log004_Request_261124.csv")
        self.assertEqual((det.pos_key, det.log_no, det.method), ("PRV", 1, "folder"))

    def test_folder_name_variants(self):
        self.assertEqual(trace.path_hint("01.Weight1/01.26Nov26/log3/a.csv")[:2], ("W1", 3))
        self.assertEqual(trace.path_hint("03. Weight2/log0/a.csv")[:2], ("W2", 0))
        self.assertEqual(trace.path_hint("02. Bolt Through/x/log2/a.csv")[:2], ("CBT", 2))
        self.assertEqual(trace.path_hint("05. Empty Weight/log1/a.csv")[:2], ("EW", 1))

    def test_file_name_gives_position_when_there_is_no_pos_folder(self):
        """Hasil drag & drop tanpa folder pos: pos masih terbaca bila namanya menyebut posnya."""
        for name, want in [("Weight 1 - log004_Request_261124.csv", "W1"),
                           ("W2_log004_Request_261124.csv", "W2"),
                           ("Empty Weight log004_Request_261124.csv", "EW"),
                           ("log004_Request_261124 (prv).csv", "PRV")]:
            det = trace.detect(self.table("request"), name, name)
            self.assertEqual((det.pos_key, det.log_no, det.method), (want, 1, "nama file"), name)

    def test_folder_beats_file_name(self):
        det = trace.detect(self.table("request"), "W2_log004_Request_261124.csv",
                           "04. PRV/log1/W2_log004_Request_261124.csv")
        self.assertEqual((det.pos_key, det.method), ("PRV", "folder"))

    def test_date_folder_is_not_needed(self):
        """Struktur tanpa folder tanggal (pos/logN/file) terbaca sama dengan yang pakai folder tanggal."""
        a = trace.detect(self.table("request"), "log004_Request_261124.csv",
                         "01.Weight 1/log1/log004_Request_261124.csv")
        b = trace.detect(self.table("request"), "log004_Request_261124.csv",
                         "01.Weight 1/01. 24 Nov 26/log1/log004_Request_261124.csv")
        self.assertEqual((a.pos_key, a.log_no), (b.pos_key, b.log_no))
        self.assertEqual((a.pos_key, a.log_no), ("W1", 1))

    def test_content_signature_wins_over_wrong_folder(self):
        det = trace.detect(self.table("tightening"), "data.csv", "Line1/01.Weight1/log0/data.csv")
        self.assertEqual((det.pos_key, det.log_no, det.method), ("PRV", 3, "isi file"))
        self.assertTrue(det.warnings)

    def test_log3_signatures(self):
        self.assertEqual(trace.detect(self.table("weight1"), "a.csv", "a.csv").pos_key, "W1")
        self.assertEqual(trace.detect(self.table("cbt3"), "log000_CAMERA_BOLT_THROUGH261020.csv", "a.csv").pos_key, "CBT")
        d = trace.detect(self.table("w2_final"), "a.csv", "a.csv")
        self.assertEqual((d.pos_key, d.log_no), ("W2", 3))

    def test_standard_name_is_recognised_again(self):
        det = trace.detect(self.table("request"), "PRV_MC1_R_261124.csv", "PRV_MC1_R_261124.csv")
        self.assertEqual((det.pos_key, det.log_no, det.method), ("PRV", 1, "nama standar"))

    def test_ignored_folders_and_files(self):
        self.assertIsNotNone(trace.ignored_reason("Line1/camera trustberring/log0/a.csv", "a.csv"))
        self.assertIsNotNone(trace.ignored_reason("Line1/04. PRV/CSVL1/DATADC.csv", "DATADC.csv"))
        self.assertIsNotNone(trace.ignored_reason("a.csv", "MODEL_CTB38.csv"))
        self.assertIsNone(trace.ignored_reason("Line1/04. PRV/log1/a.csv", "a.csv"))

    def test_non_machine_file_is_rejected(self):
        p = self.dir / "cam.csv"
        p.write_text(SAMPLES["camera_ai"], encoding="utf-8")
        with self.assertRaises(trace.NotMachineLog):
            trace.read_table(p)

    # ------------------------------------------------------------------ baca baris
    def test_parse_request_pads_serial_and_uses_qr_date(self):
        ps = trace.parse_rows(self.table("request"))
        self.assertEqual([e["serial"] for e in ps.events], ["0212", "0211"])
        self.assertEqual(ps.events[0]["part_date"], date(2026, 11, 24))
        self.assertEqual(ps.events[0]["shift"], 1)

    def test_tightening_dm_columns_and_bad_clock(self):
        ps = trace.parse_rows(self.table("tightening"))
        self.assertEqual(len(ps.events), 2)
        bad, good = ps.events
        self.assertEqual((bad["serial"], bad["part_date"], bad["clock_ok"]), ("0511", date(2026, 11, 16), 0))
        self.assertIsNone(bad["shift"])  # jam mesin tahun 2000 tidak dipakai untuk shift
        self.assertEqual(good["clock_ok"], 1)
        self.assertEqual(good["measure_label"], "Torsi")
        self.assertEqual(ps.bad_clock, 1)

    def test_weight1_without_mmdd_takes_scan_date(self):
        e = trace.parse_rows(self.table("weight1")).events[0]
        self.assertEqual((e["serial"], e["dc_code"], e["date_source"]), ("0151", 233, "scan"))
        self.assertEqual(e["measure_value"], 11339)

    # ------------------------------------------------------------------ Empty Weight
    def test_empty_weight_plc_column_names(self):
        """D08085/D08080/D08081/D08082 (stations.json -> column_aliases) dibaca sebagai dc_code/yyyy/mmdd/serial."""
        t = self.table("ew_complete")
        det = trace.detect(t, "log001_COMPLETE_000328.csv", "05.Empty Weight/log2/log001_COMPLETE_000328.csv")
        self.assertEqual((det.pos_key, det.log_no), ("EW", 2))
        self.assertEqual(trace.code_of(det.pos_key, det.log_no), 52)
        ps = trace.parse_rows(t)
        self.assertTrue(ps.has_serial)
        self.assertEqual(len(ps.events), 2)
        e = ps.events[0]
        self.assertEqual(e["serial"], "2836")
        self.assertEqual(e["part_date"], date(2026, 12, 4))     # dari D08080/D08081, bukan dari jam mesin
        self.assertEqual(e["dc_code"], 243)
        self.assertEqual(e["date_source"], "qr")
        self.assertEqual(e["clock_ok"], 0)                      # jam mesin masih di tahun 2000
        self.assertEqual((e["measure_value"], e["measure_label"]), (3480.0, "Berat kosong"))
        self.assertIsNone(e["extra"])                           # kolom PLC tidak diulang lagi di "extra"
        self.assertEqual(ps.bad_clock, 2)

    def test_empty_weight_file_without_header_row(self):
        """File hanya berisi judul lalu langsung data: kolom dikenali dari pola isi tiap baris."""
        t = self.table("ew_qr_tanpa_header")
        self.assertEqual(trace.norm(t.title), "QRREAD")
        det = trace.detect(t, "log000_QR_READ_000328.csv", "05.Empty Weight/log0/log000_QR_READ_000328.csv")
        self.assertEqual((det.pos_key, det.log_no), ("EW", 0))
        ps = trace.parse_rows(t)
        self.assertEqual([e["serial"] for e in ps.events], ["0850", "0883", "0897", "3701", "3702"])
        self.assertEqual(ps.events[0]["part_date"], date(2026, 12, 4))
        self.assertIsNone(ps.events[0]["dc_code"])              # baris 7 kolom: belum ada dc_code
        self.assertEqual(ps.events[3]["part_date"], date(2026, 12, 5))
        self.assertEqual(ps.events[3]["dc_code"], 409)          # baris 8 kolom: dc_code tepat sebelum tahun
        self.assertEqual(ps.first_valid_qr, date(2026, 12, 4))  # dipakai sebagai tanggal nama file standar

    def test_file_without_header_and_without_known_title_is_rejected(self):
        """Pengaman: file lain yang kebetulan berbentuk tabel tidak ikut dibaca sebagai log mesin."""
        p = self.dir / "lain.csv"
        p.write_text('"Rekap Harian"\n0,2026/12/04,04:35:30,0,2026,1204,0850\n' * 3, encoding="utf-8")
        with self.assertRaises(trace.NotMachineLog):
            trace.read_table(p)

    def test_files_without_serial(self):
        for key in ("w2_final", "cbt3"):
            ps = trace.parse_rows(self.table(key))
            self.assertFalse(ps.has_serial, key)
            self.assertEqual(ps.events, [])
            self.assertIsNotNone(ps.scan_from)

    # ------------------------------------------------------------------ screening OK/NG
    def test_screening_weight1_upper_lower(self):
        ps = trace.parse_rows(self.table("weight1"))
        ev = ps.events[0]
        ev["measure_value"] = 65533  # kasus serial 2115: nilai NG tercatat di log Completed
        ng = trace.apply_screening(13, [ev])
        self.assertEqual(ng, 1)
        self.assertEqual((ev["limit_lower"], ev["limit_upper"], ev["judgement"]), (5000.0, 15000.0, "NG"))
        ev2 = trace.parse_rows(self.table("weight1")).events[0]
        self.assertEqual(trace.apply_screening(13, [ev2]), 0)
        self.assertEqual(ev2["judgement"], "OK")

    def test_screening_weight2_columns_and_codes_without_rule(self):
        ev = {"measure_value": None, "extra": '{"DM20814": "8744", "EM00102": "7448", "DM05012": "7478", "DM05013": "7398"}'}
        trace.apply_screening(22, [ev])
        self.assertEqual((ev["measure_value"], ev["judgement"], ev["measure_label"]), (7448.0, "OK", "Berat W2"))
        other = {"measure_value": 1270.0, "extra": '{"EM00500": "0"}'}
        trace.apply_screening(43, [other])  # torsi PRV belum punya batas -> tidak dinilai
        self.assertIsNone(other["judgement"])

    # ------------------------------------------------------------------ file standar
    def test_write_standard_appends_kode_column(self):
        src = self.dir / "log004_Request_261124.csv"
        src.write_text(SAMPLES["request"], encoding="utf-8")
        out = self.dir / "std" / "PRV_MC1_R_261124.csv"
        trace.write_standard(src, trace.read_table(src), 41, out)
        lines = out.read_text(encoding="utf-8").splitlines()
        self.assertTrue(lines[1].endswith(',"kode"'))
        self.assertTrue(all(ln.endswith(",41") for ln in lines[2:]))
        self.assertEqual(lines[0].strip(), '"Request"')


if __name__ == "__main__":
    unittest.main()
