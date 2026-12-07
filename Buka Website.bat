@echo off
REM ============================================================================
REM  Klik 2x file ini untuk menyalakan website Camera Auto Analysis
REM  lalu membukanya di Microsoft Edge.
REM  - MySQL XAMPP (database) dinyalakan bila belum jalan
REM  - Apache XAMPP (untuk phpMyAdmin) dinyalakan bila belum jalan
REM  - Server web Laravel (port 8080) dinyalakan bila belum jalan
REM  Jendela kecil "WEB Camera Auto Analysis" di taskbar = server web.
REM  Jangan ditutup selama website dipakai. Tutup jendela itu untuk mematikan web.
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
netstat -ano | findstr /r /c:":3306 .*LISTENING" >nul
if errorlevel 1 (
    echo [1/4] Menyalakan MySQL XAMPP...
    start "MySQL XAMPP" /min "%XAMPP%\mysql\bin\mysqld.exe" --defaults-file="%XAMPP%\mysql\bin\my.ini" --standalone
) else (
    echo [1/4] MySQL sudah menyala.
)

REM tunggu MySQL siap (maks 30 detik) -- tanpa database, web cuma menampilkan error merah
set /a TRY=0
:waitdb
netstat -ano | findstr /r /c:":3306 .*LISTENING" >nul
if not errorlevel 1 goto dbready
set /a TRY+=1
if %TRY% geq 30 goto dbfail
%SystemRoot%\System32\timeout.exe /t 1 /nobreak >nul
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
%SystemRoot%\System32\timeout.exe /t 1 /nobreak >nul
goto waitweb

:ready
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
%SystemRoot%\System32\timeout.exe /t 4 >nul
exit /b 0

:fail
echo.
echo [GAGAL] Server web belum menyala setelah 30 detik.
echo         Cek jendela "WEB Camera Auto Analysis" di taskbar untuk pesan errornya.
pause
exit /b 1

:dbfail
echo.
echo [GAGAL] MySQL tidak mau menyala, jadi website pasti menampilkan error merah
echo         "SQLSTATE[HY000] [2002] No connection could be made...".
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
pause
exit /b 1
