@echo off
title BanjirWatch - 1-Click Setup and Launch
powershell -NoProfile -ExecutionPolicy Bypass -File "%~dp0setup_teammate.ps1" %*
if errorlevel 1 (
    echo.
    pause
    exit /b 1
)
ping -n 4 127.0.0.1 >nul
exit /b 0
