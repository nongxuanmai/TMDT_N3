@echo off
REM Tác vụ định kỳ cho XAMPP Windows. Tạo Task Scheduler chạy file này mỗi 5 phút
REM (xem docs/VAN_HANH.md). Sửa đường dẫn nếu XAMPP/dự án nằm chỗ khác.
cd /d "%~dp0.."
"C:\xampp\php\php.exe" bin\cron.php >> storage\logs\cron.log 2>&1
