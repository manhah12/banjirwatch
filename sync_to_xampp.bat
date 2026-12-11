@echo off
REM Quick 1-click sync from this workspace folder to XAMPP Apache (C:\xampp\htdocs\banjirwatch)
setlocal
set SRC=%~dp0
if "%SRC:~-1%"=="\" set SRC=%SRC:~0,-1%
set DEST=C:\xampp\htdocs\banjirwatch

if /I "%SRC%"=="%DEST%" (
    echo Already editing directly inside %DEST% — no sync needed!
    exit /b 0
)

robocopy "%SRC%" "%DEST%" /E /NFL /NDL /NJH /NJS /NC /NS /XD ".git" ".vscode" ".vs" "servlet"
if %ERRORLEVEL% GTR 7 (
    echo [ERROR] Sync failed with code %ERRORLEVEL%
    exit /b 1
)
echo [OK] Synced to http://localhost/banjirwatch/
exit /b 0
