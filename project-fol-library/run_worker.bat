@echo off
chcp 65001 >nul
echo =======================================================================
echo    FoL DIGITAL LIBRARY - CIRCULATION & EMAIL BACKGROUND WORKER
echo =======================================================================
echo Đang quét hàng đợi Email và cập nhật dữ liệu tự động...
"E:\xampp\php\php.exe" "%~dp0bin\circulation_worker.php"
echo Hoàn tất.
pause

