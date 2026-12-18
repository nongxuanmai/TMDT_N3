@echo off
chcp 65001 >nul
rem Cai dat LUMIERE BEAUTY tren XAMPP: tao CSDL rieng, nap du lieu demo + du lieu san pham that (database\du_lieu_that)
cd /d "%~dp0"
C:\xampp\php\php.exe bin\install.php %*
echo.
echo Mo trinh duyet: http://localhost/beautyshop/public/
pause
