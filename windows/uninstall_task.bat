@echo off
REM ============================================================
REM  حذف Task ربات تلگرام کارواش از Windows Task Scheduler
REM
REM  نحوه اجرا: راست‌کلیک > Run as administrator
REM ============================================================
SETLOCAL

SET "TASK_NAME=CarwashTelegramBot"

net session >nul 2>&1
IF ERRORLEVEL 1 (
    echo [ERROR] این اسکریپت به دسترسی Administrator نیاز دارد.
    PAUSE
    EXIT /B 1
)

schtasks /query /tn "%TASK_NAME%" >nul 2>&1
IF ERRORLEVEL 1 (
    echo Task با نام "%TASK_NAME%" وجود ندارد.
    PAUSE
    EXIT /B 0
)

schtasks /delete /tn "%TASK_NAME%" /f
IF ERRORLEVEL 1 (
    echo [ERROR] حذف Task ناموفق بود.
) ELSE (
    echo Task "%TASK_NAME%" حذف شد. ربات دیگر خودکار اجرا نمی‌شود.
    echo برای اجرای دستی: run_bot_loop.bat
)

echo.
PAUSE
