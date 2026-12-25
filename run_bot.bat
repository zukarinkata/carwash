@echo off
REM ============================================================
REM  ربات تلگرام کارواش - اجرای یک چرخه long-polling
REM
REM  کاربرد: Windows Task Scheduler این فایل را هر ۱ دقیقه اجرا می‌کند.
REM  هر اجرا حدود ۳۵ ثانیه طول می‌کشد (getUpdates با timeout=30).
REM
REM  برای نصب خودکار در Task Scheduler:
REM      windows\install_task.bat
REM
REM  تفاوت با run_bot_loop.bat: این فایل یک چرخه اجرا می‌کند و خارج می‌شود؛
REM  run_bot_loop.bat در حلقه بی‌نهایت می‌ماند.
REM ============================================================
SETLOCAL

REM --- مسیر پروژه از محل خود این فایل استخراج می‌شود (نیازی به ویرایش نیست) ---
SET "PROJECT_DIR=%~dp0"
IF "%PROJECT_DIR:~-1%"=="\" SET "PROJECT_DIR=%PROJECT_DIR:~0,-1%"
SET "BOT_SCRIPT=%PROJECT_DIR%\public\bot_poll.php"

REM --- یافتن php.exe: متغیر محیطی، سپس مسیرهای رایج، سپس PATH ---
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
    echo [ERROR] php.exe پیدا نشد.
    echo مسیرهای بررسی‌شده: C:\xampp\php, C:\wamp64\bin\php, C:\laragon\bin\php و PATH
    echo راه‌حل: متغیر محیطی CARWASH_PHP_CLI را روی مسیر کامل php.exe تنظیم کنید.
    EXIT /B 1
)

IF NOT EXIST "%BOT_SCRIPT%" (
    echo [ERROR] اسکریپت ربات پیدا نشد: %BOT_SCRIPT%
    EXIT /B 1
)

"%PHP_EXE%" "%BOT_SCRIPT%"
EXIT /B %ERRORLEVEL%
