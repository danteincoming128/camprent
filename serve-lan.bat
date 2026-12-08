@echo off
REM Server untuk demo QRIS: bisa dibuka dari ponsel di Wi-Fi/hotspot yang sama.
echo Alamat IP laptop (pakai salah satu di ponsel, port 8000):
ipconfig | findstr /i "IPv4"
echo.
php artisan serve --host=0.0.0.0 --port=8000
