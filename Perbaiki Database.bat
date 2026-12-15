@echo off
REM ============================================================================
REM  Klik 2x file ini kalau database bermasalah. Dua gejalanya:
REM   - website menampilkan error merah "SQLSTATE[HY000] [2002] No connection..."
REM     (MySQL benar-benar mati), atau
REM   - halaman web muter terus tanpa pesan apa pun (MySQL menyala, port 3306
REM     terbuka, tetapi menggantung di tengah proses start dan tidak pernah menjawab).
REM  Penyebab paling sering: laptop mati mendadak / XAMPP ditutup paksa sehingga
REM  tabel sistem XAMPP (mysql\db) ditandai "marked as crashed".
REM
REM  Yang dilakukan: hentikan MySQL -> cadangkan tabel sistem -> perbaiki
REM  (aria_chk / myisamchk) -> nyalakan MySQL lagi.
REM  Data upload & tracing (database cam_analyzer, InnoDB) TIDAK disentuh.
REM ============================================================================
setlocal
title Perbaiki Database XAMPP - Camera Auto Analysis
cd /d "%~dp0"

set "XAMPP=C:\xampp"
set "DATA=%XAMPP%\mysql\data"
set "BIN=%XAMPP%\mysql\bin"

if not exist "%BIN%\aria_chk.exe" (
    echo [GAGAL] XAMPP tidak ditemukan di "%XAMPP%".
    echo         Ubah baris "set XAMPP=" di file ini bila XAMPP ada di folder lain.
    pause
    exit /b 1
)

echo [1/4] Menghentikan MySQL dengan rapi bila sedang menyala...
REM  dimatikan paksa = tabel sistem ditandai crashed lagi, jadi coba shutdown normal dulu.
REM  --connect-timeout wajib: MySQL yang menggantung menerima koneksi tetapi tidak pernah
REM  menjawab, dan tanpa batas waktu skrip ini ikut menggantung di baris ini.
"%BIN%\mysqladmin.exe" -u root -h 127.0.0.1 --connect-timeout=5 shutdown >nul 2>&1
set /a TRY=0
:stopping
tasklist /fi "IMAGENAME eq mysqld.exe" | %SystemRoot%\System32\find.exe /i "mysqld.exe" >nul
if errorlevel 1 goto stopped
set /a TRY+=1
if %TRY% geq 20 (
    echo       Shutdown normal gagal, terpaksa dimatikan paksa.
    taskkill /f /im mysqld.exe >nul 2>&1
    goto stopped
)
%SystemRoot%\System32\ping.exe -n 2 127.0.0.1 >nul
goto stopping
:stopped
%SystemRoot%\System32\ping.exe -n 4 127.0.0.1 >nul

for /f %%i in ('powershell -NoProfile -Command "Get-Date -Format yyyyMMdd_HHmm"') do set "STAMP=%%i"
set "BAK=%XAMPP%\mysql\backup_tabel_sistem_%STAMP%"
echo [2/4] Mencadangkan tabel sistem ke:
echo       %BAK%
robocopy "%DATA%\mysql" "%BAK%" /E /NFL /NDL /NJH /NJS /NP >nul
if not exist "%BAK%" (
    echo [GAGAL] Cadangan tidak bisa dibuat, perbaikan dibatalkan.
    pause
    exit /b 1
)

echo [3/4] Memeriksa dan memperbaiki tabel sistem...
cd /d "%DATA%"
"%BIN%\aria_chk.exe" --check --silent mysql\*.MAI
if errorlevel 1 (
    echo       Ada tabel Aria yang rusak - memperbaiki...
    "%BIN%\aria_chk.exe" --safe-recover --force --sort_buffer_size=64M mysql\*.MAI
) else (
    echo       Tabel Aria sehat.
)
REM  --zerofill WAJIB sesudah perbaikan di luar server. Tanpa ini tabelnya masih
REM  bertanda "from another system / Corrupt" walau isinya sudah benar, karena nomor
REM  transaksi di dalamnya tidak cocok lagi dengan server -- dan itulah yang membuat
REM  MySQL menggantung waktu menyala (13-12-2026). Aman dijalankan walau tabelnya sehat.
echo       Menyamakan tabel sistem dengan server (zerofill)...
"%BIN%\aria_chk.exe" --zerofill --force --silent mysql\*.MAI
if exist "%DATA%\mysql\*.MYI" (
    "%BIN%\myisamchk.exe" --check --silent mysql\*.MYI
    if errorlevel 1 (
        echo       Ada tabel MyISAM yang rusak - memperbaiki...
        "%BIN%\myisamchk.exe" --safe-recover --force --sort_buffer_size=64M mysql\*.MYI
    ) else (
        echo       Tabel MyISAM sehat.
    )
)

echo       Memeriksa ulang hasil perbaikan...
"%BIN%\aria_chk.exe" --check --silent mysql\*.MAI
if errorlevel 1 (
    echo.
    echo [GAGAL] Masih ada tabel sistem yang rusak. Jangan dipakai dulu --
    echo         kembalikan isi folder cadangan di bawah ini ke %DATA%\mysql
    echo         lalu hubungi tim IT / developer:
    echo         %BAK%
    pause
    exit /b 1
)

echo [4/4] Menyalakan MySQL lagi...
REM  Start-Process = MySQL punya proses sendiri, tidak ikut mati saat jendela ini
REM  ditutup setelah "Press any key". Dulu MySQL ikut tertutup di sini, lalu rusak lagi.
powershell -NoProfile -Command "Start-Process -FilePath '%BIN%\mysqld.exe' -ArgumentList '--defaults-file=%BIN%\my.ini','--standalone' -WindowStyle Minimized"
set /a TRY=0
:wait
"%BIN%\mysqladmin.exe" -u root -h 127.0.0.1 --connect-timeout=3 ping >nul 2>&1
if not errorlevel 1 goto ok
set /a TRY+=1
if %TRY% geq 40 goto gagal
%SystemRoot%\System32\ping.exe -n 2 127.0.0.1 >nul
goto wait

:ok
REM  pastikan tidak mati lagi beberapa detik kemudian
%SystemRoot%\System32\ping.exe -n 4 127.0.0.1 >nul
"%BIN%\mysqladmin.exe" -u root -h 127.0.0.1 --connect-timeout=3 ping >nul 2>&1
if errorlevel 1 goto gagal
echo.
echo [SELESAI] MySQL sudah menyala lagi dan menjawab (port 3306).
echo           Sekarang klik 2x "Buka Website.bat" untuk membuka websitenya.
echo           Cadangan tabel sistem ada di: %BAK%
pause
exit /b 0

:gagal
echo.
echo [GAGAL] MySQL masih belum mau menyala. Pesan error terakhir:
echo ----------------------------------------------------------------------
powershell -NoProfile -Command "Get-Content '%DATA%\mysql_error.log' -Tail 60 | Select-String -Pattern 'ERROR' | Select-Object -Last 6 | ForEach-Object { $_.Line }"
echo ----------------------------------------------------------------------
echo Simpan pesan di atas dan tunjukkan ke tim IT / developer.
echo Cadangan tabel sistem sebelum perbaikan ada di: %BAK%
pause
exit /b 1
