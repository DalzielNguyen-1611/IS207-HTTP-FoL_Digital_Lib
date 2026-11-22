@echo off
title FoL Digital Library - Local Server
cd /d "%~dp0"
if exist "project-fol-library" cd project-fol-library

set "PHP_BIN=php"
if exist "E:\xampp\php\php.exe" set "PHP_BIN=E:\xampp\php\php.exe"
if exist "C:\xampp\php\php.exe" set "PHP_BIN=C:\xampp\php\php.exe"
if exist "D:\xampp\php\php.exe" set "PHP_BIN=D:\xampp\php\php.exe"

echo ===================================================
echo   FoL DIGITAL LIBRARY - SERVER LOCAL (PORT 8000)
echo ===================================================
echo [1] Tim thay PHP tai: %PHP_BIN%
echo [2] Dang mo trinh duyet tai http://localhost:8000 ...
start http://localhost:8000

echo [3] Dang khoi chay may chu...
echo     (Luu y: Giu nguyen cua so nay de web hoat dong)
echo ===================================================

"%PHP_BIN%" -S localhost:8000 -t public
pause
