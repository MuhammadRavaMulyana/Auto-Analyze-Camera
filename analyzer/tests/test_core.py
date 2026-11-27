"""Unit test engine (tanpa database).

Jalankan dari folder analyzer:   .venv/Scripts/python -m unittest discover -s tests -v
"""
from __future__ import annotations

import sys
import tempfile
import unittest
from datetime import date, datetime
from pathlib import Path

import pandas as pd

sys.path.insert(0, str(Path(__file__).resolve().parents[1]))

from cam_analyzer import sequence  # noqa: E402
from cam_analyzer import shift as shiftmod  # noqa: E402
from cam_analyzer.analysis import _poisson_sf, near_band  # noqa: E402
from cam_analyzer.parser import ParseError, parse_file  # noqa: E402


class ShiftTest(unittest.TestCase):
    def check(self, ts: str, prod: str, sh: int):
        p, s = shiftmod.assign_one(datetime.strptime(ts, "%Y-%m-%d %H:%M:%S"))
        self.assertEqual((p.isoformat(), s), (prod, sh), ts)

    def test_boundaries(self):
        self.check("2026-11-25 07:29:59", "2026-11-24", 2)
        self.check("2026-11-25 07:30:00", "2026-11-25", 1)
        self.check("2026-11-25 19:59:59", "2026-11-25", 1)
        self.check("2026-11-25 20:00:00", "2026-11-25", 2)
        self.check("2026-11-25 23:59:59", "2026-11-25", 2)
        self.check("2026-11-26 00:00:00", "2026-11-25", 2)

    def test_vectorized_matches_scalar(self):
        ts = pd.Series(pd.to_datetime(["2026-11-25 07:29:59", "2026-11-25 07:30:00", "2026-11-25 20:00:00",
                                       "2026-11-26 03:15:00"]))
        prod, sh = shiftmod.assign(ts)
        self.assertEqual([d.isoformat() for d in prod], ["2026-11-24", "2026-11-25", "2026-11-25", "2026-11-25"])
        self.assertEqual(sh.tolist(), [2, 1, 2, 2])

    def test_window_and_buckets(self):
        s, e = shiftmod.window(date(2026, 11, 25), "shift2")
        self.assertEqual((s, e), (datetime(2026, 11, 25, 20, 0), datetime(2026, 11, 26, 7, 30)))
        b = shiftmod.hour_buckets(date(2026, 11, 25), "day")
        self.assertEqual(b[0], datetime(2026, 11, 25, 7, 30))
        self.assertEqual(b[1], datetime(2026, 11, 25, 8, 0))
        self.assertEqual(b[-1], datetime(2026, 11, 26, 7, 0))
        self.assertEqual(len(b), 25)


class SequenceTest(unittest.TestCase):
    P, F = 1, 0

    def test_routing(self):
        self.assertEqual(sequence.route(self.F, None, None), 4)
        self.assertEqual(sequence.route(self.P, self.P, None), 1)
        self.assertEqual(sequence.route(self.P, self.F, self.P), 2)
        self.assertEqual(sequence.route(self.P, self.F, self.F), 3)
        self.assertIsNone(sequence.route(None, None, None))

    def test_set1_matrix(self):
        # AI Pass + race pass -> OK ; AI Pass + race fail -> NG
        self.assertEqual(sequence.side_result(1, self.P, [self.P, self.P], [None, None]), "OK")
        self.assertEqual(sequence.side_result(1, self.P, [self.P, self.F], [None, None]), "NG")
        # AI Fail + race NG pass -> OK* ; AI Fail + race NG fail -> NG
        self.assertEqual(sequence.side_result(1, self.F, [None, None], [self.P, self.P]), "OK*")
        self.assertEqual(sequence.side_result(1, self.F, [None, None], [self.F, self.P]), "NG")

    def test_set2_4_follow_ai(self):
        for s in (2, 3, 4):
            self.assertEqual(sequence.side_result(s, self.P, [], []), "OK")
            self.assertEqual(sequence.side_result(s, self.F, [], []), "NG")

    def test_total_status(self):
        self.assertEqual(sequence.total_status(self.P, "OK", "OK*"), "OK")
        self.assertEqual(sequence.total_status(self.F, "OK", "OK"), "NG")  # EDGE Fail selalu NG
        self.assertEqual(sequence.total_status(self.P, "OK", "NG"), "NG")

    def test_compute_dataframe(self):
        df = pd.DataFrame([{
            "edge_jdg": 1.0, "swash_jdg": 1.0, "part_jdg": 1.0, "part2_jdg": None,
            "f1_jdg": 0.0, "r1_jdg": 1.0, "f_race_in_ng_jdg": 1.0, "f_race_out_ng_jdg": 1.0,
            "r_race_in_jdg": 1.0, "r_race_out_jdg": 1.0, "total_status_cam": "NG",
        }])
        out = sequence.compute(df)
        self.assertEqual(int(out.at[0, "set_no"]), 1)
        self.assertEqual(out.at[0, "front_result"], "OK*")
        self.assertEqual(out.at[0, "rear_result"], "OK")
        self.assertEqual(out.at[0, "total_status"], "OK")
        self.assertEqual(out.at[0, "logic_mismatch"], 1)  # kamera NG, hitung ulang OK


class ParserTest(unittest.TestCase):
    def write(self, name: str, text: str, encoding="utf-8") -> Path:
        d = Path(tempfile.mkdtemp())
        p = d / name
        p.write_text(text, encoding=encoding)
        return p

    def test_semicolon_decimal_comma_with_info_lines(self):
        txt = ("Program;SA Rev 02\nLine;4\n"
               "Tanggal;Jam;Model;EDGE X;EDGE Y;EDGE Judge;SWASH TO JIG;SWASH TO JIG Judge;PART;PART Judge;"
               "FRONT 1 Score;FRONT 1 Judge;REAR 1 Score;REAR 1 Judge;Total Status\n"
               "25/11/2026;08:00:01;SA11/13;512,25;384,10;OK;85,1;OK;142,7;OK;93,2;OK;94,0;OK;OK\n"
               "25/11/2026;08:00:31;SA11/13;511,90;383,95;OK;84,9;OK;;;;;;;NG\n")
        res = parse_file(self.write("a.csv", txt))
        self.assertEqual(res.delimiter, ";")
        self.assertTrue(res.decimal_comma)
        self.assertEqual(res.header_line, 3)
        df = res.df
        self.assertAlmostEqual(df.at[0, "edge_x"], 512.25)
        self.assertEqual(df.at[0, "measured_at"], pd.Timestamp("2026-11-25 08:00:01"))
        self.assertTrue(pd.isna(df.at[1, "part_w"]))  # tool tidak jalan = kosong, bukan nol
        self.assertEqual(df.at[0, "f1_jdg"], 1.0)

    def test_legacy_hour_minute_columns(self):
        txt = ("Tanggal,Jam,Menit,Model,FRONT 1,FRONT 2,FRONT 3,FRONT 4,REAR 1,Good Count,Fail Count\n"
               "2026/11/25,21,5,SA11/13,OK,,,,OK,120,1\n"
               "2026/11/25,21,6,SA11/13,NG,,,,OK,120,2\n")
        res = parse_file(self.write("legacy.csv", txt))
        self.assertIn("format CSV lama", res.fmt)
        self.assertEqual(res.df.at[0, "measured_at"], pd.Timestamp("2026-11-25 21:05:00"))
        self.assertEqual(res.df.at[1, "f1_jdg"], 0.0)
        self.assertTrue(res.legacy)

    def test_date_from_filename_with_midnight_rollover(self):
        txt = "Time,EDGE X,EDGE Y,PART,PART Judge\n23:59:40,512,384,142,OK\n00:00:10,512,384,142,OK\n"
        res = parse_file(self.write("L4_20261125.csv", txt))
        self.assertEqual(res.df["measured_at"].tolist(),
                         [pd.Timestamp("2026-11-25 23:59:40"), pd.Timestamp("2026-11-26 00:00:10")])

    def test_value_column_with_ok_ng_becomes_judgement(self):
        txt = "Date,Time,EDGE,PART,PART 2\n2026-11-25,10:00:00,OK,OK,\n2026-11-25,10:00:30,OK,NG,OK\n"
        res = parse_file(self.write("j.csv", txt))
        self.assertEqual(res.df["part_jdg"].tolist()[:2], [1.0, 0.0])
        self.assertTrue(res.df["part_w"].isna().all())

    def test_unknown_header_raises(self):
        with self.assertRaises(ParseError):
            parse_file(self.write("x.csv", "foo,bar\n1,2\n"))


class HelperTest(unittest.TestCase):
    def test_poisson(self):
        self.assertAlmostEqual(_poisson_sf(0, 3.0), 1.0)
        self.assertAlmostEqual(_poisson_sf(1, 2.0), 1 - 0.1353352832, places=6)

    def test_near_band(self):
        self.assertAlmostEqual(near_band(135.0, 150.0, 5.0), 0.75)
        self.assertAlmostEqual(near_band(70.0, None, 5.0), 3.5)


if __name__ == "__main__":
    unittest.main()
