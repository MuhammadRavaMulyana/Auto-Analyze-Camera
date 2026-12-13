@echo off
REM ============================================================================
REM  Klik 2x file ini untuk menyalakan website Camera Auto Analysis
REM  lalu membukanya di Microsoft Edge.
REM  - MySQL XAMPP (database) dinyalakan bila belum jalan
REM  - Apache XAMPP (untuk phpMyAdmin) dinyalakan bila belum jalan
REM  - Server web Laravel (port 8080) dinyalakan bila belum jalan
REM  Jendela kecil "WEB Camera Auto Analysis" di taskbar = server web.
REM  Jangan ditutup selama website dipakai. Tutup jendela itu untuk mematikan web.
REM  MySQL sengaja dinyalakan berdiri sendiri (Start-Process), supaya TIDAK ikut mati
REM  saat jendela ini tertutup -- MySQL yang mati paksa merusak tabel sistem XAMPP.
REM ============================================================================
setlocal
title Membuka Camera Auto Analysis...
cd /d "%~dp0"

set "XAMPP=C:\xampp"
set "PHP=%XAMPP%\php\php.exe"
set "PORT=8080"
set "URL=http://127.0.0.1:%PORT%/"

if not exist "%PHP%" (
    echo [GAGAL] PHP XAMPP tidak ditemukan di "%PHP%".
    echo         Install XAMPP di C:\xampp atau ubah baris "set XAMPP=" di file ini.
    pause
    exit /b 1
)
if not exist ".env" (
    echo [GAGAL] File .env belum ada. Jalankan dulu langkah instalasi di README.
    pause
    exit /b 1
)

REM ---------------------------------------------------------------- 1. MySQL
"%XAMPP%\mysql\bin\mysqladmin.exe" -u root -h 127.0.0.1 --connect-timeout=3 ping >nul 2>&1
if errorlevel 1 (
    echo [1/4] Menyalakan MySQL XAMPP...
    REM  Start-Process = MySQL punya proses sendiri, tidak ikut tertutup bersama jendela ini.
    powershell -NoProfile -Command "Start-Process -FilePath '%XAMPP%\mysql\bin\mysqld.exe' -ArgumentList '--defaults-file=%XAMPP%\mysql\bin\my.ini','--standalone' -WindowStyle Minimized"
) else (
    echo [1/4] MySQL sudah menyala.
)

REM Tunggu MySQL BENAR-BENAR menjawab (maks 40 detik). Port 3306 terbuka saja tidak cukup:
REM kalau tabel sistemnya rusak, MySQL tetap membuka port tetapi tidak pernah menjawab,
REM dan website jadi "muter terus" tanpa pesan error sama sekali.
set /a TRY=0
:waitdb
"%XAMPP%\mysql\bin\mysqladmin.exe" -u root -h 127.0.0.1 --connect-timeout=3 ping >nul 2>&1
if not errorlevel 1 goto dbready
set /a TRY+=1
if %TRY% geq 40 goto dbfail
%SystemRoot%\System32\ping.exe -n 2 127.0.0.1 >nul
goto waitdb
:dbready

REM ---------------------------------------------------------------- 2. Apache (phpMyAdmin)
netstat -ano | findstr /r /c:":80 .*LISTENING" >nul
if errorlevel 1 (
    echo [2/4] Menyalakan Apache XAMPP untuk phpMyAdmin...
    start "Apache XAMPP" /min /d "%XAMPP%\apache" "%XAMPP%\apache\bin\httpd.exe"
) else (
    echo [2/4] Apache sudah menyala.
)

REM ---------------------------------------------------------------- 3. Server web
if not exist "public\build\manifest.json" (
    echo [3/4] Tampilan web belum di-build, menjalankan npm run build...
    call npm run build
)
netstat -ano | findstr /r /c:":%PORT% .*LISTENING" >nul
if errorlevel 1 (
    echo [3/4] Menyalakan server web di port %PORT%...
    start "WEB Camera Auto Analysis - jangan ditutup" /min "%PHP%" artisan serve --host=127.0.0.1 --port=%PORT%
) else (
    echo [3/4] Server web sudah menyala.
)

REM tunggu server web siap (maks 30 detik)
set /a TRIES=0
:waitweb
netstat -ano | findstr /r /c:":%PORT% .*LISTENING" >nul
if not errorlevel 1 goto ready
set /a TRIES+=1
if %TRIES% geq 30 goto fail
%SystemRoot%\System32\ping.exe -n 2 127.0.0.1 >nul
goto waitweb

:ready
REM MySQL sempat mati/menggantung di tengah jalan? dicek sekali lagi di sini, supaya
REM ketahuan sekarang dan bukan berupa halaman browser yang muter terus.
"%XAMPP%\mysql\bin\mysqladmin.exe" -u root -h 127.0.0.1 --connect-timeout=3 ping >nul 2>&1
if errorlevel 1 goto dblost

REM ---------------------------------------------------------------- 4. Edge
echo [4/4] Membuka %URL% di Microsoft Edge...
set "EDGE=%ProgramFiles(x86)%\Microsoft\Edge\Application\msedge.exe"
if not exist "%EDGE%" set "EDGE=%ProgramFiles%\Microsoft\Edge\Application\msedge.exe"
if exist "%EDGE%" (
    start "" "%EDGE%" "%URL%"
) else (
    start "" "microsoft-edge:%URL%"
)
echo.
echo Website : %URL%
echo Database: http://localhost/phpmyadmin  (database cam_analyzer)
%SystemRoot%\System32\ping.exe -n 5 127.0.0.1 >nul
exit /b 0

:fail
echo.
echo [GAGAL] Server web belum menyala setelah 30 detik.
echo         Cek jendela "WEB Camera Auto Analysis" di taskbar untuk pesan errornya.
pause
exit /b 1

:dbfail
echo.
echo [GAGAL] MySQL tidak menjawab, jadi website pasti gagal: kalau MySQL benar-benar
echo         mati akan muncul error merah "SQLSTATE[HY000] [2002] No connection
echo         could be made...", kalau MySQL menggantung halamannya muter terus.
echo.
echo Pesan error terakhir dari MySQL:
echo ----------------------------------------------------------------------
powershell -NoProfile -Command "Get-Content '%XAMPP%\mysql\data\mysql_error.log' -Tail 60 | Select-String -Pattern 'ERROR' | Select-Object -Last 5 | ForEach-Object { $_.Line }"
echo ----------------------------------------------------------------------
echo.
echo Kalau tertulis "is marked as crashed" (biasanya setelah laptop mati mendadak
echo atau XAMPP ditutup paksa): tutup jendela ini, lalu klik 2x "Perbaiki Database.bat"
echo di folder yang sama, tunggu sampai selesai, baru buka lagi "Buka Website.bat".
echo Data upload/tracing TIDAK hilang -- yang diperbaiki hanya tabel sistem XAMPP.
echo Hal yang sama berlaku kalau halaman web cuma muter terus: itu tanda MySQL
echo menggantung, obatnya juga "Perbaiki Database.bat".
pause
exit /b 1

:dblost
echo.
echo [GAGAL] MySQL sempat menyala tetapi sekarang tidak menjawab lagi.
echo         Browser sengaja tidak dibuka, supaya tidak muter terus tanpa pesan.
echo.
echo Coba klik 2x "Buka Website.bat" ini sekali lagi. Kalau masih sama,
echo jalankan "Perbaiki Database.bat" di folder yang sama lebih dulu.
echo Data upload/tracing TIDAK hilang.
pause
exit /b 1
