@echo off
title Aplikasi HPP Sticky Milk
color 6F
echo ================================================================
echo         APLIKASI PERHITUNGAN HPP - STICKY MILK
echo ================================================================
echo.

cd /d "%~dp0"

REM Cek apakah MySQL sudah aktif di port 3306
netstat -ano | findstr ":3306 " | findstr "LISTENING" >nul
if %errorlevel%==0 (
    echo [OK] Layanan MySQL sudah berjalan di port 3306.
) else (
    echo [INFO] MySQL belum berjalan. Mencoba menjalankan MySQL...
    if exist "C:\laragon\bin\mysql\mysql-8.0.19-winx64\bin\mysqld.exe" (
        start "" /min "C:\laragon\bin\mysql\mysql-8.0.19-winx64\bin\mysqld.exe" --defaults-file="C:\laragon\bin\mysql\mysql-8.0.19-winx64\my.ini"
        echo [INFO] Menunggu MySQL Laragon siap...
        timeout /t 4 /nobreak >nul
    ) else if exist "C:\xampp\mysql\bin\mysqld.exe" (
        start "" /min "C:\xampp\mysql\bin\mysqld.exe" --defaults-file="C:\xampp\mysql\bin\my.ini"
        echo [INFO] Menunggu MySQL XAMPP siap...
        timeout /t 4 /nobreak >nul
    ) else (
        echo [PERINGATAN] Silakan jalankan MySQL/MariaDB dari Laragon atau XAMPP secara manual.
    )
)

echo.
echo [INFO] Menjalankan server web PHP di http://localhost:8080 ...
echo [INFO] Jangan tutup jendela ini selama menggunakan aplikasi.
echo.

start "" "http://localhost:8080"
php -S 127.0.0.1:8080
pause
