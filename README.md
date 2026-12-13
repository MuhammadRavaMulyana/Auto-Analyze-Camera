# Camera Auto Analysis — Website Auto Analysis Parameter Kamera Vision AI

Dashboard untuk kamera AI thrust bearing **Line 4 (program SA Rev 02)**: merekam nilai 20 tool per part,
menampilkan grafik parameter, menganalisa otomatis per **shift** dan per **hari**, lalu mengekspor hasilnya.

| Lapisan | Teknologi | Tugas |
|---|---|---|
| Web | **Laravel 12** (PHP 8.2+), Blade, Chart.js (Vite) | Dashboard, upload, API JSON, unduhan |
| Engine | **Python 3.10+** (pandas, numpy, openpyxl, PyMySQL) — folder `analyzer/` | Baca file kamera, hitung ulang SET & OK/OK*/NG, aturan R1–R9, export Excel |
| Database | **MySQL / MariaDB** | 1 baris per part + hasil analisa |

```
File CSV/XLSX kamera ──drag & drop──► Laravel (simpan file) ──► Python ingest ──► MySQL (parts)
                                         ▲   log NDJSON di-stream ke browser      │
                                         │                                        ▼
                    Dashboard grafik ◄── Laravel API ◄── MySQL ◄── Python analysis (R1–R9 per shift/hari)
                                                                  Python export (Excel + grafik / CSV)
```

## Fitur

1. **Upload & Logging Data Mesin + Tracing (Comp Assy Line 1)** — tarik **folder** (mis. `Line1`, bisa bertingkat),
   beberapa file sekaligus (Ctrl + A), atau 1 file ke halaman *Upload & Logging*. Pos & log tiap file dikenali
   otomatis, file di-rename ke nama standar + diberi kolom `kode` (10–53), lalu tiap serial masuk database.
   Di halaman yang sama: **Tracing serial** (alur pos dengan panah + kalimat kesimpulan + alasan data kosong),
   **drill per kode**, **tabel tracking** format *Log Tracking* (4 baris log per serial) + export Excel, dan
   **riwayat upload** yang bisa dibuka ulang / dihapus. Lihat [Tracing log mesin Line 1](#tracing-log-mesin-line-1-kode-1053).
   File CSV kamera Vision AI yang ikut ter-upload tetap diproses ke Monitoring & Analisa seperti sebelumnya.
2. **Grafik parameter monitoring** — halaman *Parameter Monitoring*:
   * **Nilai part (Edge Width)**: SWASH TO JIG, PART, PART 2, 8 tool race, intensity — run chart per part
     + garis threshold + batas kendali ±3σ + rata-rata bergerak + penanda lonjakan R1, histogram & Cpk.
   * **Posisi X, Y (EDGE)**: run chart X dan Y, peta centering X vs Y, selisih rata-rata per jig.
   * **AI Classification**: skor FRONT 1–4 / REAR 1–4, distribusi kelas AI, kesehatan AI per SET.
3. **Analisa 1 hari = 2 shift** — *Shift 1 07.30–20.00*, *Shift 2 20.00–07.30 (hari berikutnya)*.
   Part jam 00.00–07.29 masuk Shift 2 tanggal produksi sebelumnya. Halaman *Analisa Shift & Harian* menampilkan
   ringkasan Shift 1 / Shift 2 / Harian, tren per jam 07.30→07.30, perbandingan statistik parameter antar shift,
   dan temuan **R1–R9** lengkap dengan dugaan penyebab.
4. **Export** — hasil grafik fitur 2 untuk **Shift 1**, **Shift 2**, dan **Harian (2 shift)** ke Excel
   (grafik native Excel yang bisa diedit + statistik + temuan + data mentah) atau CSV. Tersedia di halaman
   *Export Hasil*, di filter bar halaman Monitoring, dan di kartu tiap shift halaman Analisa. Tiap grafik di
   dashboard juga bisa diunduh sebagai PNG.
5. **Collector otomatis** — file CSV/TXT/XLSX baru di folder output FTP kamera (`COLLECTOR_DIR`) di-ingest
   tanpa drag & drop, lalu tampil di *Riwayat Upload* dengan label **Collector**. Lihat
   [Collector otomatis](#collector-otomatis-folder-ftp-kamera).

Pendukung: **Master Threshold** (batas bawah/atas per tool per revisi program — dipakai untuk garis batas, R3, Cpk),
riwayat upload & export, notifikasi temuan di ikon lonceng.

## Instalasi (Windows + XAMPP)

Prasyarat: PHP 8.2+ (XAMPP), Composer, Node.js 18+, Python 3.10+, MySQL/MariaDB berjalan.

```powershell
# 1. dependensi PHP & konfigurasi
composer install
copy .env.example .env
php artisan key:generate
```

Edit `.env` bila perlu: `DB_DATABASE=cam_analyzer`, `DB_USERNAME`, `DB_PASSWORD`, `ANALYZER_PYTHON`.

```powershell
# 2. database (buat dulu database cam_analyzer di MySQL / phpMyAdmin)
php artisan migrate --seed

# 3. engine Python (virtual env di analyzer\.venv)
python -m venv analyzer\.venv
analyzer\.venv\Scripts\pip install -r analyzer\requirements.txt
analyzer\.venv\Scripts\python analyzer\cli.py check

# 4. aset frontend
npm install
npm run build

# 5. jalankan
php artisan serve
```

Buka http://127.0.0.1:8000.

**Cara cepat (sesudah instalasi):** klik 2x **`Buka Website.bat`** di folder project. File ini menyalakan MySQL &
Apache XAMPP (bila belum), server web di port 8080, lalu membuka http://127.0.0.1:8080 di Microsoft Edge. Jendela
kecil *WEB Camera Auto Analysis* di taskbar adalah server web — jangan ditutup selama web dipakai.

**Kalau website tampil error merah `SQLSTATE[HY000] [2002] No connection could be made`:** MySQL-nya tidak
menyala. Penyebab paling sering, laptop mati mendadak / XAMPP ditutup paksa sehingga tabel sistem XAMPP
(`mysql\db`) ditandai *marked as crashed* dan MySQL menolak start (pesannya ada di
`C:\xampp\mysql\data\mysql_error.log`). Klik 2x **`Perbaiki Database.bat`**: MySQL dimatikan dengan rapi,
tabel sistem dicadangkan ke `C:\xampp\mysql\backup_tabel_sistem_<tanggal>`, diperbaiki dengan
`aria_chk --safe-recover`, diperiksa ulang, lalu MySQL dinyalakan lagi. Data upload & tracing
(database `cam_analyzer`, InnoDB) tidak ikut disentuh.
Supaya tidak terulang: matikan MySQL lewat tombol **Stop** di XAMPP Control Panel (jangan di-End task,
jangan langsung matikan laptop saat XAMPP masih jalan).

**Kalau halaman web muter terus tanpa pesan apa pun:** obatnya sama — `Perbaiki Database.bat`. Gejala ini
beda dari error merah di atas dan sempat membingungkan (13-12-2026): MySQL **menyala**, port 3306 terbuka,
tetapi tabel sistem `roles_mapping` & `tables_priv` rusak sehingga MySQL menggantung di tengah proses start
dan tidak pernah mengirim handshake. Semua halaman yang menyentuh database menunggu selamanya, sementara
halaman tanpa database (`/up`) tetap normal — itu cara tercepat memastikan penyebabnya memang database.

**Dua skrip `.bat` itu dibuat tahan kejadian di atas:**

| Dulu bermasalah | Sekarang |
|---|---|
| MySQL dinyalakan dengan `start`, jadi ikut mati saat jendela skrip tertutup — dan MySQL yang mati paksa merusak tabel sistem, berulang terus | dinyalakan lewat `powershell Start-Process`, prosesnya berdiri sendiri |
| Kesiapan MySQL diukur dari "port 3306 terbuka" | diukur dari `mysqladmin ping`, yaitu MySQL benar-benar **menjawab** |
| `Perbaiki Database.bat` ikut menggantung di `mysqladmin shutdown` kalau MySQL-nya menggantung | `--connect-timeout=5`, jadi pasti lanjut ke langkah berikutnya |
| `timeout.exe` gagal (`Input redirection is not supported`) saat skrip dijalankan otomatis | jeda memakai `ping -n` |

`Buka Website.bat` juga memeriksa MySQL sekali lagi tepat sebelum membuka browser: kalau MySQL sudah tidak
menjawab, browser sengaja tidak dibuka dan pesannya ditampilkan, supaya tidak berakhir sebagai halaman muter.

**Data contoh** (selama file asli VS Creator belum tersedia — Fase 0): `analyzer\.venv\Scripts\python analyzer\sample_data.py`
membuat CSV per tanggal di folder `samples/` (21–26 Nov 2026) dengan skenario uji: tetesan oli (R1), jig 7
bergeser (R5), lighting turun saat malam (R2/R3/R4/R6), OK* naik (R7), SET 2–4 naik (R8), Total Status
terlewat (R9), kerak (R2). Tarik file-file itu ke halaman Upload.

## Format file kamera

Satu baris = satu part. Header dicari otomatis di 40 baris pertama; delimiter `, ; TAB |` dan desimal koma
dideteksi. Nama kolom dinormalisasi (huruf besar, tanpa spasi/simbol) lalu dicocokkan ke field kanonik.
Contoh header yang dikenali (format usulan Data Output PRD, sama dengan file `samples/`):

```
Date, Time, Model, Program, Counter, Jig, Image File,
EDGE X, EDGE Y, EDGE Judge,
SWASH TO JIG, SWASH TO JIG Judge, PART, PART Judge, PART 2, PART 2 Judge,
FRONT 1 Class, FRONT 1 Score, FRONT 1 Judge, … FRONT 4 …, REAR 1 … REAR 4 …,
F RACE IN, F RACE IN Judge, F RACE OUT, …, R RACE OUT,
F RACE IN NG, F RACE IN NG Judge, …, R RACE OUT NG, R RACE OUT NG Judge,
Intensity, Total Status
```

* Waktu: kolom `Date`+`Time`, satu kolom `Timestamp`, `Tanggal`+`Jam`+`Menit` (format CSV lama), atau jam saja
  dengan tanggal dari nama file (`…20261125…`). Format tanggal `YYYY/MM/DD`, `YYYY-MM-DD`, `DD/MM/YYYY`, dll.
* Judgement: `OK/NG`, `PASS/FAIL`, `GO/NOGO`, `1/0` (arti angka diatur di `analyzer/config/settings.json`).
* Tool yang tidak jalan dibiarkan **kosong** (bukan 0).
* Format CSV lama (hanya hasil FRONT 1–4, REAR 1, good/fail count) tetap bisa dibaca sebagai "Hasil saja".
* Nama kolom berbeda? Tambahkan alias di `analyzer/config/column_map.json`:

```json
{ "aliases": { "edge_x": ["POS X EDGE"], "f1_score": ["AI F1 SKOR"] } }
```

Nama field kanonik = nama kolom tabel `parts` (lihat `analyzer/config/tools.json`).

## Logika yang dihitung ulang (sesuai PRD)

* **Routing SET**: SWASH TO JIG Fail → SET 4; PART Pass → SET 1; PART Fail & PART 2 Pass → SET 2; PART 2 Fail → SET 3.
* **Hasil sisi** SET 1: AI Pass → RACE IN/OUT (Pass → OK, Fail → NG); AI Fail → RACE IN NG/OUT NG
  (Pass → **OK\***, Fail → NG). SET 2–4: hasil sisi = hasil AI.
* **Total Status**: OK bila FRONT & REAR = OK/OK*; EDGE Fail selalu NG. Dibandingkan dengan Total Status kamera (R9)
  + cek Execute Condition (tool jalan di luar urutan).
* Nilai **Fail pada tool routing = pindah SET**, bukan NG — di grafik ditandai abu-abu, dan statistik (rata-rata, σ,
  batas kendali, Cpk) dihitung dari populasi judge OK.

## Aturan auto analysis (R1–R9)

Parameter ada di `analyzer/config/settings.json` (usulan awal PRD, disetel saat trial). Baseline = data 14 hari
sebelumnya (min. 200 part, shift yang sama untuk analisa per shift); bila belum cukup dipakai data periode itu sendiri.

| Kode | Aturan | Dugaan penyebab |
|---|---|---|
| R1 | Lonjakan > ±3σ dari 100 part terakhir (signifikan vs tingkat normal / ekstrem ≥5σ) | Tetesan oli / benda asing (otomatis "oli" bila skor AI part yang sama ikut turun) |
| R2 | 8 rata-rata subgrup berturut-turut di satu sisi garis tengah, atau rata-rata bergeser > 1σ dari baseline | Kerak / penurunan lighting |
| R3 | > 5% part dalam ±5% dari threshold | Setting threshold / variasi part |
| R4 | ≥ 3 tool bergeser pada jam yang sama | Lighting / kondisi kamera |
| R5 | Rata-rata EDGE X/Y satu jig beda > 2σ dari jig lain | Centering / jig tidak seragam |
| R6 | Rata-rata Shift 1 (siang) vs Shift 2 (malam) beda > 1σ | Cahaya luar |
| R7 | OK* per shift > 2× baseline | AI drift, tambah datasheet |
| R8 | Proporsi SET 2–4 > 2× baseline (prioritas tinggi) | Miss handling / routing salah baca |
| R9 | Total Status hitung ulang ≠ kamera | Centang Total Status / Execute Condition |

## Tracing log mesin Line 1 (kode 10–53)

Standar ada di `analyzer/config/stations.json` (dibaca Python **dan** Laravel; tabel `trace_stations` diisi dari sini).

| Pos (urutan alur) | Log 0 Barcode | Log 1 Request | Log 2 Completed | Log 3 Proses | Catatan log 3 |
|---|---|---|---|---|---|
| Weight 1     | 10 | 11 | 12 | 13 | `WEIGHT1` — DC CODE, WEIGHT, serial (tanpa mmdd → tanggal diambil dari log pos yang sama) |
| Weight 2     | 20 | 21 | 22 | 23 | `Data_fin_wei` — hanya kolom Timbagnan, **tanpa serial** |
| Camera BT    | 30 | 31 | 32 | 33 | `CAMERA_BOLT_THROUGH` — DC_CODE, LONG, SHORT, **tanpa serial** |
| PRV          | 40 | 41 | 42 | 43 | `Tightening` — DM01200 = tahun, DM01201 = mmdd, DM01202 = serial |
| Empty Weight | 50 | 51 | 52 | 53 | mesin **tidak punya log 3** — berat kosong justru ada di log 2 (kolom `Timbangan`) |

* **Identitas barang** = tanggal QR (`yyyy` + `mmdd` di log) + serial 4 digit (serial reset tiap hari). DC code = atribut.
* **Nama log mesin** (nama di mesin memang tertukar dengan dugaan awal): log 0 **Barcode**, log 1 **Request**,
  log 2 **Completed** (file berjudul `Complete`), log 3 **Proses** (`WEIGHT1`, `Tightening`, `Data_fin_wei`, …).
* **Nama standar**: `{POS}_MC{log}_{B|R|C|P}_{yymmdd}` (huruf = log 0 B, 1 R, 2 C, 3 P) — contoh `log004_Request_261124.csv` di folder `PRV/log1`
  → `PRV_MC1_R_261124.csv`. Bila nama sudah dipakai file lain: akhiran jam (`_095928`) atau `-2`. File standar
  disimpan di `storage/app/private/trace/standar/{POS}/` dengan kolom tambahan `kode` di paling kanan;
  file asli tetap disimpan di `storage/app/private/trace/batch_{id}/raw/`.
* **Pengenalan pos & log (anti meleset)**, berurutan: nama file standar → tanda khas isi file (judul log 3,
  DM01200–2, DM20814, Timbagnan) → nama folder (`01.Weight1`, `02. Bolt Through`, `log0..3`, …) → nama file yang
  menyebut pos (`W1_log004_…`, `Weight 1 - …`) → **cocok data**
  (serial + jam ±60 dtk dengan data pos lain yang sudah ada di database) → bila tetap ragu, status
  **Perlu pilih pos** dan user memilih pos di daftar file. Isi file menang bila bertentangan dengan folder (ada peringatan).
* **Struktur folder tidak wajib rapi** (hasil drag & drop apa adanya sudah benar):

  | Yang dibaca | Dari mana | Wajib? |
  |---|---|---|
  | Tanggal barang | kolom `yyyy` + `mmdd` **di dalam** file (fallback: jam mesin, lalu `relink_dates`) | folder tanggal **tidak dipakai sama sekali** |
  | Jenis log (0–3) | judul di dalam file (`QR_Read`, `Request`, `Complete`, judul log 3) → nama file (`log011_QR_READ_261202`) → folder `logN` | tidak — nama file mesin sudah cukup |
  | Pos (W1…EW) | tanda khas isi file (hanya log 3) → nama file bila menyebut pos (`W1_…`, `Weight 1 - …`) → folder pos (`01.Weight 1`) | **ya untuk log 0/1/2** |

  Keduanya terbaca sama: `01.Weight 1/log0/…` (tanpa folder tanggal) dan `01.Weight 1/01. 24 Nov 26/log0/…`.
  **Mengapa folder pos masih perlu:** mesin menulis log 0/1/2 **identik di semua pos** — judul (`QR_Read`) dan header
  (`DATA No,DATE,TIME,INTERVAL,yyyy,mmdd,serial,dc_code`) sama persis, dan nama filenya (`log000_QR_READ_261020.csv`)
  juga sama, jadi posnya memang tidak ada di dalam data. Kalau folder pos tidak ikut terbawa, file masuk status
  **Perlu pilih pos** dan panel **Tetapkan pos sekaligus** di section 01 mengelompokkannya per folder + jenis log
  sehingga ratusan file selesai dalam beberapa klik (`POST /api/trace/files/assign-bulk`, 1 proses engine, 1 kali relink tanggal).
  Log 3 tidak terpengaruh: posnya dikenali dari isi file.
* **Dilewati**: folder `CSVL1` (data master mesin) dan semua yang berkaitan dengan *camera trustberring* / model CTB.
* **Jam mesin salah** (tahun 2000, PRV lama & seluruh Empty Weight): tanggal barang tetap dari QR, jam ditandai tidak valid (tidak dipakai untuk urutan/shift).
* **Empty Weight (pos 5, aktif sejak 07-12-2026)** — program mesinnya menulis log dengan cara sendiri, jadi ada 3 hal
  yang ditangani khusus (semuanya dari isi file, nama folder tetap tidak dipakai untuk tanggal):

  | Hal | Yang terjadi di file mesin | Yang dilakukan sistem |
  |---|---|---|
  | Nama kolom | header memakai alamat memori PLC: `D08085,D08080,D08081,D08082` (+ `Timbangan`) | diterjemahkan lewat `stations.json` → `column_aliases`: `D08085` = dc_code, `D08080` = tahun, `D08081` = mmdd, `D08082` = serial |
  | Tidak ada baris header | file log0 pertama hanya berisi judul `"QR_Read"` lalu langsung data, dan **lebar barisnya berubah di tengah file** (7 kolom → 8 kolom saat dc_code mulai ditulis) | kolom tahun/mmdd/serial dicari **per baris** dari polanya (tahun 2015–2099 → mmdd yang membentuk tanggal sah → angka serial), dc_code = kolom tepat sebelum tahun. Pengaman: hanya untuk file yang judulnya memang judul log mesin |
  | Jam mesin tahun 2000 | kolom `DATE` seluruhnya `2000/03/28` (jam PLC belum diset) | tanggal barang tetap dari `D08080`/`D08081`, jam ditandai tidak valid, nama file standar memakai tanggal dari data (`EW_MC0_B_261204.csv`, bukan `…_000328`) |

  Hasil timbang **berat kosong** ada di **log 2 / Completed** (kolom `Timbangan`), bukan di log 3 — mesin Empty Weight
  memang tidak mengeluarkan log 3, dan itu tercatat sebagai status mesin (kode 53), bukan peringatan data hilang.
* **Data duplikat** aman: satu catatan unik per (kode, tanggal QR, serial, jam). Upload ulang folder yang sama tidak menggandakan data.
  Serial yang tercatat > 1× di satu kode = **diulang** (indikasi NG / retry) dan ditandai di tracing & tabel.
* **Alasan kolom kosong** di tracing: *tidak lewat* (log ada untuk tanggal itu, serial tidak ada) vs *tidak bisa
  ditrace* (log tidak ada / folder kosong / file tanpa kolom serial / log belum mencakup tanggal itu).

**Screening OK/NG & warna kotak kode** (aturan di `analyzer/config/stations.json` → `screening`, analisa di
`app/Services/TraceAnalyzer.php`): nilai ukur dibanding batas UPPER/LOWER yang tertulis di baris log yang sama.
Kode 13 = `WEIGHT` vs `UPPER`/`LOWER` (log WEIGHT1). Kode 22 = `EM00102` vs `DM05013` (lower) / `DM05012` (upper) —
dibaca dari pola data, perlu konfirmasi tim mesin. Torsi PRV (kode 43) belum punya batas di file sehingga tidak dinilai.

| Warna | Arti |
|---|---|
| Hijau | lewat 1× tanpa pengulangan, nilai (bila ada) dalam batas |
| Kuning | diulang di log yang sama, hasil akhir OK — termasuk nilai NG (mis. 65533) yang diulang sampai OK |
| Merah | hasil terakhir di log itu NG (out of range) dan tidak diulang lagi → lolos padahal NG |
| Abu | tidak ada catatan (log tidak ada / tidak lewat / tanpa serial) |

Cycle di 1 pos dihitung ulang setiap kali log yang sama muncul lagi (urutan log boleh tidak rapi, mis. log2 ditulis
1 detik sesudah log3). Selisih yang dihitung: antar cycle di 1 log (klik kotak kode), antar log di 1 pos (klik kotak
pos), antar pos (tombol *Selisih antar pos & resume lengkap*). Nilai ≥ 65000 ditandai tidak wajar (error/overflow).

**Selisih timbangan final (log 3 / Proses)** — `TraceAnalyzer::weights()`: Weight 1 log 3 (kode 13) & Weight 2 log 3
(kode 23). Dalam 1 log: cycle n − cycle n-1 (2 cycle → c2−c1; 3 cycle → c2−c1 & c3−c2). Antar weight: selalu
**Weight 2 cycle n − Weight 1 cycle n**. Bila jumlah cycle tidak sama (mis. W1 2 cycle, W2 1 cycle) cycle yang tidak
berpasangan ditandai **HOLD** (bahan analisa). W2 log 3 saat ini tanpa serial (program kamera), jadi W2 − W1 tertulis
"belum bisa dihitung" sampai datanya ada. Tampil di panel bawah alur tracing, pop-up kode 13/23, pop-up antar pos,
kolom *Selisih timbangan* di tabel Data Logging & Excel, dan resume checksheet.

**Tabel 03 Data Logging menampilkan 1 tanggal saja**: begitu serial diketik, tanggal QR yang ada datanya tampil
sebagai kartu pilihan di atas tabel (bentuknya sama dengan kartu kunjungan di bagian 02) dan tabel membuka
**tanggal terakhir** dulu — klik kartu lain untuk pindah tanggal, atau **Semua tanggal** kalau memang mau
dibandingkan sekaligus (`all_dates=1`). Selain supaya tidak campur aduk, ini jauh lebih ringan: serial 1817
(5 tanggal) ≈ 2,5 detik untuk 1 tanggal dibanding ≈ 20 detik untuk semua tanggal. Export Excel mengikuti
pilihan yang sedang aktif.

**Panel yang disembunyikan untuk presentasi** (`config/camera.php` → `ui`): kartu *Ringkasan upload*, *Peringatan data*,
*Serial per tanggal QR*, *Hasil per file*, *Drill per kode*, dan identitas operator di pojok kanan atas. Kodenya tetap ada —
set `UI_PANEL_BATCH_SUMMARY` / `UI_PANEL_DATA_ALERTS` / `UI_PANEL_SERIAL_PER_DATE` / `UI_PANEL_FILE_RESULTS` /
`UI_PANEL_DRILL` / `UI_SHOW_OPERATOR` ke `true` di `.env` untuk menampilkannya lagi. *Hasil per file* tetap muncul
otomatis bila ada file berstatus **Perlu pilih pos** / **Gagal**, supaya tidak ada pekerjaan yang tersembunyi.

**Nama file standar bisa diklik** di pop-up kode & tabel detail per kode → langsung mengunduh CSV standar file itu
(`GET /api/trace/files/{id}/download`) sebagai bukti mentah di balik angka yang ditampilkan.

**Status log di mesin** (`stations.json` → `availability`): kode 21 = sedang diperbaiki di mesin; kode 53 = mesin
Empty Weight tidak mengeluarkan log 3; kode 23 & 33 = program tidak mengeluarkan serial (by design). Ditampilkan
sebagai catatan, bukan peringatan data hilang. Kode 50–52 (Empty Weight log 0/1/2) sudah aktif sejak 07-12-2026.

**Tanpa dropdown tanggal & shift** (revisi 04-12-2026, permintaan manajer): di *02 Tracing* cukup ketik serial
number; sistem mencari di semua tanggal dan membuka **kunjungan terbaru**. Serial 4 digit adalah nomor urut harian
yang mengulang (rata-rata 1 serial muncul di ±8 tanggal), jadi hasilnya berupa **kartu kunjungan** (`TraceService::visits()`)
— tanggal, shift, jam & DC tampil di kartu dan di tooltip tiap kode sebagai bukti. Dua tanggal QR berurutan yang
jaraknya ≤ 2 jam digabung jadi 1 kartu (jaring pengaman part yang diproses melewati tengah malam). *03 Data Logging*
juga tanpa dropdown: kosong = tanggal terakhir, ada serial = cari di semua tanggal.

**3 kemungkinan kalau kotak kode kosong** (`missingReason()` → `kind`, warna & tooltip dibedakan):

| kind | Warna kotak | Arti |
|---|---|---|
| `tidak_lewat` | merah tipis | File log tanggal itu ADA & serial lain tercatat, serial ini tidak → barang memang tidak lewat / QR tidak terbaca |
| `file_belum_ada` | biru garis miring | File log-nya belum diunduh/diupload sampai tanggal itu (mis. kode 10 terakhir 02-12 padahal part jalan 03-12) → **bukan** berarti tidak lewat |
| `status_mesin` | abu polos | Mesin memang belum mengeluarkan data: kode 21 diperbaiki, 53 tidak ada di mesin, 23 & 33 tanpa serial by design |

**Data Logging (Tracking)**: kotak cari menerima banyak serial sekaligus (`2115, 2140 2174` / baris baru). Export Excel (dibuat Laravel → dirender `cli.py xlsx-render`): sheet
*Tracking* (matriks berwarna + status + resume per serial), *Alur per Serial* (kotak pos + panah selisih + matriks),
*Kode & Warna*. 1 tanggal penuh (±3.000 serial) ± 5 detik.

**Checksheet masalah** (bagian 04, tabel `trace_checksheets` + `trace_checksheet_items`): input format kertas (NO,
POS dropdown, PART NO, MODEL, SERIAL, Qty, MASALAH, ACTION, Status) → tombol **Resume** menganalisa tiap serial
(dicari dari tanggal + shift checksheet; shift Malam tanggal X juga mencari produksi X-1 shift 2) → kolom resume +
Excel 2 sheet (checksheet + resume, alur kotak-panah & matriks per serial).

**Tabel database** (migration `2026_11_30_000001_create_trace_tables.php`): `trace_stations` (master kode),
`trace_batches` (riwayat upload), `trace_files` (nama asli → nama standar, kode, hasil baca per file),
`trace_events` (1 baris per serial per log mesin — inti tracing; kolom `limit_upper`, `limit_lower`, `judgement` dari migration `2026_12_02_000001`), plus view siap baca `v_trace_events` dan
`v_trace_resume` (1 baris per serial: kode yang dilewati, jam pertama/terakhir).
View `v_trace_rename` (migration `2026_12_01_000001`): daftar rename otomatis — nama asli → nama standar, kode, pos,
log, folder asal, dan lokasi file standar (`storage/app/private/trace/standar/<POS>/`, kolom `kode` di ujung kanan).

**Melihat isi database**: phpMyAdmin (XAMPP → Start Apache + MySQL → http://localhost/phpmyadmin → database
`cam_analyzer`) atau ekstensi VS Code *Database Client* (host 127.0.0.1, port 3306, user root). Untuk presentasi:
`trace_stations` (standar kode 10–53), `v_trace_rename` (bukti rename), `v_trace_resume` (hasil tracing per serial).

**Kerja tim (Git)**: yang di-push hanya **kode + struktur database** (migration & seed). **Isi database dan file
upload tidak di-push** (terlalu besar, berubah tiap hari, `storage/app/private` sudah di-ignore). Setelah `git pull`:

```powershell
php artisan migrate          # membuat / memperbarui tabel trace_* di MySQL masing-masing
npm run build
```

lalu upload folder `Line1` sendiri di halaman *Upload & Logging* untuk mengisi data.

## Perintah engine (manual / terjadwal)

```powershell
analyzer\.venv\Scripts\python analyzer\cli.py ingest  --file D:\ftp\L4_20261125.csv
analyzer\.venv\Scripts\python analyzer\cli.py analyze --date 2026-11-25
analyzer\.venv\Scripts\python analyzer\cli.py analyze --all
analyzer\.venv\Scripts\python analyzer\cli.py export  --date 2026-11-25 --scope day --out laporan.xlsx
analyzer\.venv\Scripts\python analyzer\cli.py watch   --text        # collector folder FTP, lihat bagian berikut
analyzer\.venv\Scripts\python analyzer\cli.py trace-batch  --batch-id 1               # proses ulang 1 upload log mesin
analyzer\.venv\Scripts\python analyzer\cli.py trace-assign --file-id 25 --pos PRV      # tetapkan pos file "Perlu pilih pos"
analyzer\.venv\Scripts\python analyzer\cli.py trace-export --date 2026-11-25 --shift 1 --out tracking.xlsx
```

## Collector otomatis (folder FTP kamera)

Sesuai PRD (*collector: baca CSV baru, cek format, petakan kolom per revisi*), file hasil kamera yang masuk ke
folder output FTP di-ingest otomatis tanpa drag & drop. Folder kamera **hanya dibaca**: tidak ada file yang
dipindah, diubah, atau dihapus.

**Konfigurasi `.env`** (kosongkan `COLLECTOR_DIR` untuk menonaktifkan collector):

| Variabel | Default | Arti |
|---|---|---|
| `COLLECTOR_DIR` | – | Folder yang dipantau; path relatif dihitung dari root project. Untuk path Windows pakai `/` (atau kutip tunggal), mis. `COLLECTOR_DIR="D:/FTP/Line 4/Data"` |
| `COLLECTOR_INTERVAL` | `30` | Jeda antar scan (detik) pada mode `watch` |
| `COLLECTOR_STABLE_SECONDS` | `5` | Ukuran & waktu ubah file harus tetap selama N detik sebelum diproses |
| `COLLECTOR_RECURSIVE` | `false` | Ikut memindai subfolder |
| `COLLECTOR_PATTERN` | `*` | Pola nama file, pisahkan dengan `;`, mis. `L4_*.csv;L4_*.txt` |

**Menjalankan:**

```powershell
# pantau terus-menerus (Ctrl+C untuk berhenti), log teks biasa
analyzer\.venv\Scripts\python analyzer\cli.py watch --text
# 1x scan lalu keluar (yang dijadwalkan Laravel). Opsi: --dir=D:/FTP/Line4  --retry-failed  --no-analyze
php artisan camera:collect
```

Cara kerja tiap scan:

1. File `.csv / .txt / .xlsx / .xlsm` yang cocok `COLLECTOR_PATTERN` diproses dari yang paling lama diubah.
   File tersembunyi, file kunci Excel (`~$…`), dan file sementara (`.part`, `.tmp`) dilewati.
2. **Duplikat dilewati** — hash SHA-256 file dicocokkan ke tabel `uploads`: status `done` → dilewati;
   `failed` → dilewati juga (supaya Riwayat Upload tidak terisi kegagalan yang sama tiap scan) kecuali dijalankan
   dengan `--retry-failed` atau baris gagal itu dihapus di Riwayat Upload; masih `processing` oleh upload manual
   → ditunda ke scan berikutnya.
3. **File yang masih ditulis dilewati** — ukuran & waktu ubah harus tetap selama `COLLECTOR_STABLE_SECONDS` dan
   file harus bisa dibuka (tidak dikunci server FTP); bila belum, file dicek lagi pada scan berikutnya.
4. File disalin ke folder sementara lalu diproses `run_ingest()` yang sama dengan upload manual: parse & mapping
   kolom per revisi, simpan MySQL (duplikat per baris dilewati lewat `row_hash`), auto analysis R1–R9.
   Hasilnya tampil di *Upload > Riwayat Upload* dengan label **Collector** (riwayat disegarkan tiap 30 detik).
5. File harian yang **terus bertambah** (isi lama = awalan isi baru) memperbarui baris upload yang sama: hanya
   baris baru yang disimpan, dan Riwayat Upload tidak bertambah satu baris tiap scan.

Menghapus upload collector di Riwayat Upload hanya menghapus datanya di database. Selama file aslinya masih ada
di folder kamera, collector akan memprosesnya lagi pada scan berikutnya. Dua collector tidak pernah memproses
bersamaan (kunci `GET_LOCK` MySQL), jadi `watch` dan jadwal `camera:collect` aman berjalan bersamaan.

**Penjadwalan (Windows Task Scheduler).** `routes/console.php` menjadwalkan `camera:collect` tiap menit (tanpa
tumpang tindih, log ke `storage/logs/collector.log`) selama `COLLECTOR_DIR` diisi. Scheduler Laravel cukup
dipanggil tiap menit; daftarkan sekali dari PowerShell di PC server:

```powershell
$project = "D:\path\ke\project"   # ganti dengan folder project ini
$action  = New-ScheduledTaskAction -Execute "C:\xampp\php\php.exe" -Argument "artisan schedule:run" -WorkingDirectory $project
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 1)
Register-ScheduledTask -TaskName "CameraAutoAnalysis Scheduler" -Action $action -Trigger $trigger
```

Tanpa Task Scheduler: biarkan `php artisan schedule:work` berjalan di terminal, atau jalankan
`analyzer\.venv\Scripts\python analyzer\cli.py watch --text` saat logon. MySQL XAMPP harus sudah berjalan. Bila
folder FTP berupa share jaringan, jalankan task dengan akun Windows yang punya akses ke share itu.

## Struktur

```
app/Services/AnalyzerService.php   jembatan Laravel → Python (proses + stream NDJSON)
app/Services/CameraData.php        query dashboard, cek hasil analisa masih segar
app/Http/Controllers/*             halaman & API (/api/parts, /api/monitoring/*, /api/analysis, /api/exports…)
resources/views/pages/*            Blade tiap halaman,  resources/js/pages/*  logika & grafik tiap halaman
analyzer/cam_analyzer/             parser, sequence, shift, ingest, collector, analysis (R1–R9), export
app/Console/Commands/              camera:collect (collector folder FTP, dijadwalkan di routes/console.php)
analyzer/config/tools.json         registry 20 tool + threshold default (dibaca Laravel & Python)
analyzer/config/settings.json      shift, baseline, parameter aturan, token parser
analyzer/config/stations.json      standar kode tracing 10–53, kata kunci folder, folder yang dilewati
analyzer/cam_analyzer/trace.py     engine tracing log mesin: deteksi pos/log, rename, kolom kode, simpan, ringkasan
app/Services/TraceService.php      query tracing serial, drill kode, tabel tracking   (API /api/trace/*)
database/migrations/               skema MySQL (kolom tool dibangkitkan dari tools.json)
```

## Test

```powershell
php artisan test
analyzer\.venv\Scripts\python -m unittest discover -s analyzer\tests -v
```

## Server & database pusat (1 laptop untuk seluruh tim)

Panduan langkah demi langkah memindahkan web + database phpMyAdmin (termasuk fitur tracing log mesin) ke satu
laptop pusat, membuka akses dari laptop lain, menyalin data, dan alur update tim: **[docs/SERVER-PUSAT.md](docs/SERVER-PUSAT.md)**.

## Deploy di PC server (Apache XAMPP)

* Arahkan DocumentRoot/VirtualHost ke folder `public/`, jalankan `npm run build` sekali.
* `php.ini`: `upload_max_filesize` & `post_max_size` ≥ ukuran file kamera (default 40M), `max_execution_time`
  cukup untuk file besar. Agar log upload benar-benar tampil bertahap, matikan kompresi/buffer untuk respons
  `/upload` (mis. `output_buffering=Off`, tanpa `mod_deflate` untuk `application/x-ndjson`); bila tetap
  ter-buffer, log tetap muncul lengkap setelah proses selesai.
* `.env`: `APP_ENV=production`, `APP_DEBUG=false`, kredensial MySQL, `ANALYZER_PYTHON` (path absolut python venv
  bila perlu), opsional `IMAGE_BASE_URL` agar nama file gambar di detail part menjadi link ke folder FTP gambar.
* Collector: isi `COLLECTOR_DIR` dengan folder output FTP kamera dan daftarkan Task Scheduler untuk
  `schedule:run` (lihat [Collector otomatis](#collector-otomatis-folder-ftp-kamera)).
* Website bersifat **read-only** terhadap kamera & PLC — tidak mengirim perintah apa pun ke mesin.
