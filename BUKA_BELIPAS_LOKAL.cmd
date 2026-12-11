@echo off
cd /d "%~dp0"
echo BeliPas lokal - data historis v2
echo Buka http://127.0.0.1:8012/login di browser.
echo Akun ada di storage\app\private\AKUN_LOKAL.txt
echo Biarkan jendela ini terbuka selama memakai aplikasi.
php artisan serve --host=127.0.0.1 --port=8012 --no-reload
pause
