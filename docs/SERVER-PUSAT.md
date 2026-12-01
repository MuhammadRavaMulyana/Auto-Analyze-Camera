# Server & database pusat (1 laptop jadi pusat XAMPP + phpMyAdmin)

Panduan memindahkan website + database (termasuk fitur **Upload & Logging / tracing log mesin Line 1**) ke satu
laptop pusat, supaya seluruh tim memakai **satu database phpMyAdmin yang sama**.

## Konsep singkat

| Yang dipindah | Lewat apa | Keterangan |
|---|---|---|
| **Struktur database** (tabel, view, 20 kode standar 10–53) | GitHub → `php artisan migrate` | Tidak perlu bikin tabel manual di phpMyAdmin |
| **Kode website + engine Python** | GitHub → `git clone` / `git pull` | |
| **Isi data** (catatan serial, riwayat upload) | Upload ulang folder Line1 di web pusat | Atau export/import, lihat bagian C |
| **File hasil rename** (`storage/app/private/trace/standar`) | Ikut terbentuk saat upload di web pusat | Tidak ada di GitHub |

**Rekomendasi: laptop pusat menjalankan web + database + file sekaligus.** Anggota tim lain cukup membuka
`http://IP-laptop-pusat:8080` dari browser (satu WiFi/LAN).

Alasannya: file upload (file mentah + file standar yang di-rename + kolom `kode`) disimpan di laptop yang
menjalankan web. Kalau tiap laptop menjalankan web sendiri tapi databasenya pusat, link **⤓ unduh** dan **Hapus**
hanya benar di laptop yang dulu meng-upload file tersebut.

---

## A. Menyiapkan laptop pusat (sekali saja)

1. **Install:** XAMPP (PHP 8.2), Git, Composer, Node.js LTS, dan Python 3.13. Saat install Python, centang
   *Add python.exe to PATH*.
2. Buka **XAMPP Control Panel** → **Start** Apache dan MySQL.
3. Buka http://localhost/phpmyadmin → **New** → nama database `cam_analyzer`, collation
   `utf8mb4_unicode_ci` → **Create**.
4. Buka VS Code → Terminal → New Terminal. Jalankan perintah ini satu per satu:

```powershell
git clone https://github.com/MuhammadRavaMulyana/Auto-Analyze-Camera.git
cd Auto-Analyze-Camera
composer install
copy .env.example .env
php artisan key:generate
php artisan migrate --seed
python -m venv analyzer\.venv
analyzer\.venv\Scripts\pip install -r analyzer\requirements.txt
npm install
npm run build
```

   Kalau muncul *php tidak dikenal*, ganti `php` dengan `C:\xampp\php\php.exe`.

5. **Cek di phpMyAdmin** (`cam_analyzer`):
   * Tabel `trace_stations`: 20 baris (kode 10–53).
   * Tabel `trace_batches`, `trace_files`, dan `trace_events` (masih kosong).
   * View `v_trace_events`, `v_trace_rename`, dan `v_trace_resume`.
   * Tabel fitur kamera Vision AI (`parts`, `uploads`, `analysis_*`, `thresholds`, …).
6. Jalankan web untuk jaringan:

```powershell
php artisan serve --host=0.0.0.0 --port=8080
```

7. Buka http://127.0.0.1:8080/upload → bagian **01** → **Pilih folder** → pilih folder `Line1` → tunggu
   sampai 100%. Setelah selesai, data tracing dan file standar ada di laptop pusat.

## B. Supaya laptop lain bisa membuka web pusat

1. Di laptop pusat, buka PowerShell lalu jalankan `ipconfig`. Catat **IPv4 Address**, misalnya `192.168.1.20`.
2. Buka port 8080 di firewall. Jalankan di PowerShell **Run as administrator** (cukup sekali):

```powershell
New-NetFirewallRule -DisplayName "Camera Dashboard 8080" -Direction Inbound -Protocol TCP -LocalPort 8080 -Action Allow -Profile Private
```

3. Pastikan jaringan WiFi diset sebagai **Private**: Settings → Network → nama WiFi → Private network.
4. Di laptop lain (WiFi/LAN yang sama), buka `http://192.168.1.20:8080`.
5. Laptop pusat harus menyala, tidak sleep, dan XAMPP MySQL + `php artisan serve` tetap berjalan. Supaya IP tidak
   berganti-ganti, minta *IP reservation* di router atau ke IT.

> Untuk pemakaian resmi di PT TACI, laptop pusat sebaiknya diganti PC/server kantor yang disetujui IT (langkahnya
> sama). Lihat juga bagian *Deploy di PC server (Apache XAMPP)* di README.

## C. (Opsional) Menyalin data persis dari laptop lama

Cara yang paling aman adalah **upload ulang folder Line1** di web pusat (langkah A.7), karena data dan file
standarnya pasti cocok. Kalau ingin salinan persis:

1. Di **laptop lama**, buka phpMyAdmin → `cam_analyzer` → **Export** → Format SQL → **Export**. Hasilnya file
   `cam_analyzer.sql`.
2. Salin juga folder `storage\app\private` dari laptop lama, karena isinya file upload dan file standar.
3. Di **laptop pusat**, lakukan langkah A.1–A.4 **tanpa** `php artisan migrate --seed`. Lalu buka phpMyAdmin →
   `cam_analyzer` (masih kosong) → **Import** → pilih `cam_analyzer.sql` → **Import**.
4. Tempel folder `private` tadi ke `storage\app\` di laptop pusat.
5. Jalankan `php artisan migrate`. Perintah ini hanya menambah migration yang lebih baru, data tidak hilang.

## D. (Opsional) Laptop developer memakai database pusat langsung

Bagian ini hanya untuk anggota tim yang menjalankan Laravel sendiri tapi ingin datanya langsung masuk ke database
pusat.

**Di laptop pusat:**
1. phpMyAdmin → **User accounts** → **Add user account**:
   * User name: `tim`
   * Host name: `%`
   * Password: buat password yang kuat
   * Di bagian *Database for user account*, **jangan** centang global privileges.
2. Buka user `tim` → **Database** → `cam_analyzer` → centang **All privileges**.
   **Jangan pernah membuka user `root` tanpa password ke jaringan.**
3. Buka port MySQL di firewall (PowerShell admin):

```powershell
New-NetFirewallRule -DisplayName "MySQL LAN 3306" -Direction Inbound -Protocol TCP -LocalPort 3306 -Action Allow -Profile Private
```

**Di laptop developer:** ubah file `.env` seperti ini:

```
DB_HOST=192.168.1.20
DB_DATABASE=cam_analyzer
DB_USERNAME=tim
DB_PASSWORD=passwordnya
```

Lalu jalankan `php artisan config:clear`.

Aturan saat memakai database pusat:
* Upload dan hapus log mesin **lewat web pusat**, karena file standar harus tersimpan di laptop pusat.
* **Dilarang** menjalankan `php artisan migrate:fresh`, `migrate:reset`, atau `db:wipe`, karena semua data
  tim akan terhapus.
* Engine Python otomatis ikut memakai database yang sama, karena membaca setting DB dari `.env` Laravel.

## E. Alur update fitur baru (semua anggota tim)

1. **Developer:** tabel atau kolom baru **selalu dibuat lewat migration** (`php artisan make:migration ...`),
   jangan diklik manual di phpMyAdmin, karena perubahan manual tidak ikut GitHub. Setelah itu `git pull`, commit,
   dan `git push`.
2. **Laptop pusat:** setiap ada update, jalankan:

```powershell
git pull origin main
composer install
php artisan migrate
php artisan optimize:clear
npm install
npm run build
```

   Setelah itu restart `php artisan serve --host=0.0.0.0 --port=8080`. Data lama tetap aman, karena `migrate`
   hanya menambah perubahan baru.
