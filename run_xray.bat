@echo off
REM ============================================================
REM  Xray کارواش — اجرای دستی در Windows / XAMPP
REM  ابتدا از پنل ربات تلگرام فایل runtime\xray\config.json را تولید کنید.
REM ============================================================

SET XRAY_EXE=C:\xray\xray.exe
SET CONFIG_FILE=%~dp0runtime\xray\config.json

IF NOT EXIST "%XRAY_EXE%" (
    echo [ERROR] xray.exe پیدا نشد: %XRAY_EXE%
    echo مسیر XRAY_EXE را در همین فایل ویرایش کنید یا در پنل وارد کنید.
    exit /b 1
)

IF NOT EXIST "%CONFIG_FILE%" (
    echo [ERROR] فایل config پیدا نشد: %CONFIG_FILE%
    echo ابتدا در پنل تلگرام دکمه تولید فایل config Xray را بزنید.
    exit /b 1
)

"%XRAY_EXE%" run -config "%CONFIG_FILE%"
