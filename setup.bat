@echo off
REM Setup CampRent di Laragon (jalankan dari folder proyek)
echo [1/4] composer install...
call composer install || goto gagal
if not exist .env copy .env.example .env
echo [2/4] key:generate...
php artisan key:generate || goto gagal
echo [3/4] membuat database camprent (MySQL Laragon)...
mysql -u root -e "CREATE DATABASE IF NOT EXISTS camprent CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci" 2>nul
echo [4/4] migrate:fresh --seed...
php artisan migrate:fresh --seed --force || goto gagal
echo.
echo Selesai. Jalankan serve-lan.bat lalu buka http://localhost:8000
echo Akun: petugas/petugas123  -  pemilik/pemilik123
pause
exit /b 0
:gagal
echo Setup gagal. Periksa pesan di atas.
pause
exit /b 1
