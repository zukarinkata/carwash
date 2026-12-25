@echo off
REM ============================================================
REM  ربات تلگرام کارواش - اجرای دائمی در حلقه بی‌نهایت
REM
REM  کاربرد: پاسخ real-time ربات، بدون نیاز به Task Scheduler.
REM  این فایل را در یک پنجره CMD اجرا کنید. برای توقف Ctrl+C بزنید.
REM
REM  تفاوت با run_bot.bat: آن یک چرخه اجرا می‌کند و خارج می‌شود؛
REM  این فایل تا زمان بستن پنجره ادامه می‌دهد.
REM
REM  گزینه بهتر: سامانه یک worker پس‌زمینه دارد که با باز شدن هر صفحه
REM  خودکار اجرا می‌شود (پنل مدیریت > ربات تلگرام > دکمه «شروع worker»).
REM  در آن حالت نیازی به این فایل نیست.
REM ============================================================
SETLOCAL

SET "PROJECT_DIR=%~dp0"
IF "%PROJECT_DIR:~-1%"=="\" SET "PROJECT_DIR=%PROJECT_DIR:~0,-1%"
SET "BOT_SCRIPT=%PROJECT_DIR%\public\bot_poll.php"
SET "LOG_FILE=%PROJECT_DIR%\bot.log"

REM --- یافتن php.exe ---
IF NOT "%CARWASH_PHP_CLI%"=="" (
    IF EXIST "%CARWASH_PHP_CLI%" SET "PHP_EXE=%CARWASH_PHP_CLI%"
)
IF "%PHP_EXE%"=="" IF EXIST "C:\xampp\php\php.exe" SET "PHP_EXE=C:\xampp\php\php.exe"
IF "%PHP_EXE%"=="" IF EXIST "C:\wamp64\bin\php\php.exe" SET "PHP_EXE=C:\wamp64\bin\php\php.exe"
IF "%PHP_EXE%"=="" IF EXIST "C:\laragon\bin\php\php.exe" SET "PHP_EXE=C:\laragon\bin\php\php.exe"
IF "%PHP_EXE%"=="" (
    FOR /F "delims=" %%P IN ('where php.exe 2^>nul') DO IF "%PHP_EXE%"=="" SET "PHP_EXE=%%P"
)

IF "%PHP_EXE%"=="" (
    echo [ERROR] php.exe پیدا نشد. متغیر CARWASH_PHP_CLI را تنظیم کنید.
    EXIT /B 1
)
IF NOT EXIST "%BOT_SCRIPT%" (
    echo [ERROR] اسکریپت ربات پیدا نشد: %BOT_SCRIPT%
    EXIT /B 1
)

echo ============================================
echo   ربات تلگرام کارواش - حالت دائمی
echo   PHP: %PHP_EXE%
echo   پروژه: %PROJECT_DIR%
echo   برای توقف Ctrl+C بزنید.
echo ============================================
echo.

REM شمارنده خطاهای متوالی برای جلوگیری از حلقه داغ در صورت خرابی دائمی
SET /A FAILS=0

:LOOP
"%PHP_EXE%" "%BOT_SCRIPT%"
IF ERRORLEVEL 1 (
    SET /A FAILS+=1
) ELSE (
    SET /A FAILS=0
)

IF %FAILS% GEQ 5 (
    echo [%date% %time%] پنج خطای متوالی. ۶۰ ثانیه توقف قبل از تلاش بعدی. >> "%LOG_FILE%"
    echo [WARN] پنج خطای متوالی - ۶۰ ثانیه توقف. توکن/اینترنت/VPN را بررسی کنید.
    timeout /t 60 /nobreak >nul
    SET /A FAILS=0
) ELSE (
    timeout /t 5 /nobreak >nul
)
GOTO LOOP
