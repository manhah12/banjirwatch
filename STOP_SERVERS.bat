@echo off
title BanjirWatch - Stop Local Servers
echo Stopping BanjirWatch local XAMPP servers (Apache, MySQL, Tomcat)...
powershell -NoProfile -ExecutionPolicy Bypass -Command "$x = @($env:XAMPP_HOME,'C:\xampp','D:\xampp','E:\xampp') | Where-Object { $_ -and (Test-Path $_) } | Select-Object -First 1; if ($x) { $ma = Join-Path $x 'mysql\bin\mysqladmin.exe'; if (Test-Path $ma) { & $ma -u root shutdown 2>$null }; $cat = Join-Path $x 'tomcat\bin\catalina.bat'; if (Test-Path $cat) { $env:CATALINA_HOME = Join-Path $x 'tomcat'; Start-Process -FilePath $cat -ArgumentList 'stop' -WorkingDirectory (Join-Path $x 'tomcat') -WindowStyle Hidden -ErrorAction SilentlyContinue } }; Get-Process httpd -ErrorAction SilentlyContinue | Stop-Process -Force -ErrorAction SilentlyContinue; Start-Sleep -Milliseconds 700; Get-Process mysqld -ErrorAction SilentlyContinue | Stop-Process -Force -ErrorAction SilentlyContinue; Write-Host 'All local BanjirWatch servers stopped cleanly.' -ForegroundColor Green"
echo.
pause
