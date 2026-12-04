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
echo [1/2] Checking database migrations...
php artisan migrate --no-interaction
if errorlevel 1 (
    echo.
    echo [WARNING] Database migration check failed. Make sure MySQL/MariaDB is running in Laragon/XAMPP!
    echo.
    pause
    exit /b 1
)

:: 4. Start Laravel HTTP Server (Zero background daemons: uses Laravel 11 defer() + Alpine Delta-Polling)
echo [2/2] Starting Laravel Web Server on http://127.0.0.1:8000 ...
start "ClickUp - Laravel Server" /D "%~dp0" cmd /k php artisan serve --host=127.0.0.1 --port=8000

timeout /t 2 /nobreak >nul
start "" "http://127.0.0.1:8000"

echo.
echo ============================================================
echo   Project is running! (Zero-Daemon Shared Hosting Mode)
echo   URL:         http://127.0.0.1:8000
echo   Demo Admin:  admin@clickup.local  /  password
echo   Demo Member: sara@clickup.local   /  password
echo ============================================================
echo.
echo Press any key to STOP the server (or close this window to keep running)...
pause >nul

echo Stopping ClickUp server...
taskkill /FI "WINDOWTITLE eq ClickUp - Laravel Server*" /T /F >nul 2>&1
echo Done.
timeout /t 2 /nobreak >nul
