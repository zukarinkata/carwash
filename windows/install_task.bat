@echo off
REM ============================================================
REM  نصب خودکار ربات تلگرام کارواش در Windows Task Scheduler
REM
REM  این اسکریپت یک Task می‌سازد که هنگام ورود به ویندوز شروع می‌شود
REM  و هر ۱ دقیقه run_bot.bat را اجرا می‌کند.
REM
REM  نحوه اجرا: روی این فایل راست‌کلیک کنید و
REM             «Run as administrator» را بزنید.
REM
REM  حذف Task:  windows\uninstall_task.bat
REM ============================================================
SETLOCAL

SET "TASK_NAME=CarwashTelegramBot"
SET "SCRIPT_DIR=%~dp0"
IF "%SCRIPT_DIR:~-1%"=="\" SET "SCRIPT_DIR=%SCRIPT_DIR:~0,-1%"

REM مسیر پروژه یک سطح بالاتر از پوشه windows است
FOR %%I IN ("%SCRIPT_DIR%\..") DO SET "PROJECT_DIR=%%~fI"
SET "BOT_BAT=%PROJECT_DIR%\run_bot.bat"

echo ============================================
echo   نصب Task ربات تلگرام کارواش
echo ============================================
echo   پروژه: %PROJECT_DIR%
echo.

IF NOT EXIST "%BOT_BAT%" (
    echo [ERROR] فایل run_bot.bat پیدا نشد: %BOT_BAT%
    echo مطمئن شوید این اسکریپت داخل پوشه windows پروژه است.
    PAUSE
    EXIT /B 1
)

REM بررسی دسترسی ادمین
net session >nul 2>&1
IF ERRORLEVEL 1 (
    echo [ERROR] این اسکریپت به دسترسی Administrator نیاز دارد.
    echo راست‌کلیک روی فایل و انتخاب "Run as administrator".
    PAUSE
    EXIT /B 1
)

REM حذف Task قبلی در صورت وجود، تا نصب مجدد بی‌خطا باشد
schtasks /query /tn "%TASK_NAME%" >nul 2>&1
IF NOT ERRORLEVEL 1 (
    echo Task قبلی پیدا شد؛ حذف و نصب مجدد...
    schtasks /delete /tn "%TASK_NAME%" /f >nul 2>&1
)

REM ساخت Task: شروع در ورود به ویندوز، تکرار هر ۱ دقیقه به‌صورت نامحدود
schtasks /create ^
    /tn "%TASK_NAME%" ^
    /tr "\"%BOT_BAT%\"" ^
    /sc onlogon ^
    /ri 1 ^
    /du 9999:59 ^
    /rl highest ^
    /f

IF ERRORLEVEL 1 (
    echo.
    echo [ERROR] ساخت Task ناموفق بود.
    echo اگر خطای دسترسی است، CMD را به‌عنوان Administrator اجرا کنید.
    PAUSE
    EXIT /B 1
)

echo.
echo ============================================
echo   نصب با موفقیت انجام شد.
echo ============================================
echo.
echo   نام Task:      %TASK_NAME%
echo   اجرا:          هر ۱ دقیقه، از هنگام ورود به ویندوز
echo.
echo   اجرای فوری برای تست:
echo     schtasks /run /tn "%TASK_NAME%"
echo.
echo   مشاهده وضعیت:
echo     schtasks /query /tn "%TASK_NAME%" /v /fo LIST
echo.
echo   حذف:
echo     windows\uninstall_task.bat
echo.
echo   نکته: برای کارکرد ربات، VPN سیستم باید روشن باشد
echo         (تلگرام در ایران فیلتر است).
echo.

REM اجرای اولیه برای تست فوری
echo اجرای آزمایشی Task...
schtasks /run /tn "%TASK_NAME%" >nul 2>&1
IF ERRORLEVEL 1 (
    echo [WARN] اجرای آزمایشی ناموفق بود؛ دستی تست کنید.
) ELSE (
    echo Task اجرا شد. برای دیدن نتیجه، bot.log را بررسی کنید.
)

echo.
PAUSE
