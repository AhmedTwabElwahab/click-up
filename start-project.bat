@echo off
chcp 65001 >nul
title ClickUp Core - Launcher
cd /d "%~dp0"

echo ============================================================
echo   ClickUp Core - Local Environment Launcher
echo ============================================================
echo.

:: 1. Verify PHP is available
where php >nul 2>&1
if errorlevel 1 (
    if exist "C:\xampp\php\php.exe" (
        set "PATH=C:\xampp\php;%PATH%"
    ) else (
        echo [ERROR] PHP not found in PATH. Please install PHP or add it to PATH.
        pause
        exit /b 1
    )
)

:: 2. Build Vite frontend assets if missing
if not exist "public\build\manifest.json" (
    echo [INFO] Frontend build not found. Building Vite assets...
    call npm.cmd run build
    if errorlevel 1 (
        echo [ERROR] Vite build failed.
        pause
        exit /b 1
    )
)

:: 3. Ensure database migrations are up to date
echo [1/4] Checking database migrations...
php artisan migrate --no-interaction
if errorlevel 1 (
    echo.
    echo [WARNING] Database migration check failed. Make sure MySQL/MariaDB is running in Laragon/XAMPP!
    echo.
    pause
    exit /b 1
)

:: 4. Start Laravel HTTP Server, Queue Worker, and Reverb WebSockets
echo [2/4] Starting Laravel Web Server on http://127.0.0.1:8000 ...
start "ClickUp - Laravel Server" /D "%~dp0" cmd /k php artisan serve --host=127.0.0.1 --port=8000

echo [3/4] Starting Queue Worker (Activity Log & Jobs)...
start "ClickUp - Queue Worker" /D "%~dp0" cmd /k php artisan queue:work database --sleep=2 --tries=3

echo [4/4] Starting Laravel Reverb (Real-Time WebSockets)...
start "ClickUp - Reverb Server" /D "%~dp0" cmd /k php artisan reverb:start --host=127.0.0.1 --port=8080

timeout /t 2 /nobreak >nul
start "" "http://127.0.0.1:8000"

echo.
echo ============================================================
echo   Project is running!
echo   URL:         http://127.0.0.1:8000
echo   Demo Admin:  admin@clickup.local  /  password
echo   Demo Member: sara@clickup.local   /  password
echo ============================================================
echo.
echo Press any key to STOP all 3 services (or close this window to keep running)...
pause >nul

echo Stopping ClickUp services...
taskkill /FI "WINDOWTITLE eq ClickUp - Laravel Server*" /T /F >nul 2>&1
taskkill /FI "WINDOWTITLE eq ClickUp - Queue Worker*" /T /F >nul 2>&1
taskkill /FI "WINDOWTITLE eq ClickUp - Reverb Server*" /T /F >nul 2>&1
echo Done.
timeout /t 2 /nobreak >nul
