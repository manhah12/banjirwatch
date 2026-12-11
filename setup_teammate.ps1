<#
.SYNOPSIS
    BanjirWatch 1-Click Teammate Setup Script (Windows + XAMPP)
    - Copies config.example.php -> config.local.php if missing
    - Syncs project into C:\xampp\htdocs\banjirwatch
    - Imports database\banjirwatch.sql into MySQL (if MySQL is running)
    - Deploys pre-compiled Java FloodServlet into C:\xampp\tomcat\webapps\banjirwatch-servlet (no JDK needed!)
#>

$ErrorActionPreference = 'Stop'
$Root = Split-Path -Parent $MyInvocation.MyCommand.Path
$Xampp = 'C:\xampp'
$WebDest = Join-Path $Xampp 'htdocs\banjirwatch'
$MysqlExe = Join-Path $Xampp 'mysql\bin\mysql.exe'
$TomcatApps = Join-Path $Xampp 'tomcat\webapps\banjirwatch-servlet'

Write-Host ""
Write-Host "==========================================================" -ForegroundColor Cyan
Write-Host "  BanjirWatch — 1-Click Teammate Setup (BCI2323 UMPSA)" -ForegroundColor Cyan
Write-Host "==========================================================" -ForegroundColor Cyan

if (-not (Test-Path $Xampp)) {
    Write-Host "[ERROR] XAMPP not found at C:\xampp. Please install XAMPP first, then re-run this script." -ForegroundColor Red
    exit 1
}

# 1. Ensure config.local.php exists (never overwrites an existing one)
$LocalCfg = Join-Path $Root 'config.local.php'
$ExampleCfg = Join-Path $Root 'config.example.php'
if (-not (Test-Path $LocalCfg) -and (Test-Path $ExampleCfg)) {
    Copy-Item $ExampleCfg $LocalCfg
    Write-Host "[1/4] Created config.local.php from template — paste your DeepSeek API key inside it!" -ForegroundColor Yellow
} else {
    Write-Host "[1/4] config.local.php already present (kept intact)." -ForegroundColor Green
}

# 2. Sync project to C:\xampp\htdocs\banjirwatch (skip if already running directly inside htdocs\banjirwatch)
if ($Root.TrimEnd('\').ToLower() -ne $WebDest.TrimEnd('\').ToLower()) {
    Write-Host "[2/4] Syncing files to $WebDest ..." -ForegroundColor White
    New-Item -ItemType Directory -Force -Path $WebDest | Out-Null
    & robocopy $Root $WebDest /E /NFL /NDL /NJH /NJS /NC /NS /XD ".git" ".vscode" ".vs" "servlet" | Out-Null
    if ($LASTEXITCODE -gt 7) {
        Write-Host "[ERROR] Robocopy failed with exit code $LASTEXITCODE" -ForegroundColor Red
        exit 1
    }
    Write-Host "      Synced cleanly to $WebDest" -ForegroundColor Green
} else {
    Write-Host "[2/4] Project is already inside $WebDest." -ForegroundColor Green
}

# 3. Import database\banjirwatch.sql if MySQL is running on port 3306
$SqlFile = Join-Path $Root 'database\banjirwatch.sql'
$MysqlUp = $false
try {
    $tcp = New-Object System.Net.Sockets.TcpClient
    $iar = $tcp.BeginConnect('127.0.0.1', 3306, $null, $null)
    if ($iar.AsyncWaitHandle.WaitOne(700, $false)) {
        $tcp.EndConnect($iar)
        $MysqlUp = $true
    }
    $tcp.Close()
} catch { $MysqlUp = $false }

if ($MysqlUp -and (Test-Path $MysqlExe) -and (Test-Path $SqlFile)) {
    Write-Host "[3/4] Importing database\banjirwatch.sql into MySQL..." -ForegroundColor White
    Get-Content $SqlFile -Raw | & $MysqlExe -u root
    if ($LASTEXITCODE -eq 0) {
        Write-Host "      MySQL database 'banjirwatch' imported cleanly!" -ForegroundColor Green
    } else {
        Write-Host "      [WARN] MySQL import returned exit $LASTEXITCODE (if your root has a password, import database\banjirwatch.sql via phpMyAdmin)." -ForegroundColor Yellow
    }
} else {
    Write-Host "[3/4] MySQL is not started yet — open XAMPP Control Panel, Start Apache + MySQL + Tomcat, then re-run this script (or import database\banjirwatch.sql in phpMyAdmin)." -ForegroundColor Yellow
}

# 4. Deploy pre-compiled Java FloodServlet to XAMPP Tomcat (no JDK needed!)
$PrebuiltServlet = Join-Path $Root 'servlet\prebuilt\banjirwatch-servlet'
if (Test-Path $PrebuiltServlet) {
    if (Test-Path (Join-Path $Xampp 'tomcat\webapps')) {
        Write-Host "[4/4] Deploying pre-compiled Java Servlet to $TomcatApps ..." -ForegroundColor White
        New-Item -ItemType Directory -Force -Path $TomcatApps | Out-Null
        & robocopy $PrebuiltServlet $TomcatApps /E /NFL /NDL /NJH /NJS /NC /NS | Out-Null
        Write-Host "      Java Servlet deployed! (Start Tomcat in XAMPP to test http://localhost:8080/banjirwatch-servlet/flood)" -ForegroundColor Green
    } else {
        Write-Host "[4/4] Tomcat folder not found in C:\xampp\tomcat — app still works with PHP fallback!" -ForegroundColor Yellow
    }
} else {
    Write-Host "[4/4] Run servlet\deploy_servlet.bat if you want to compile FloodServlet.java with JDK." -ForegroundColor Yellow
}

Write-Host ""
Write-Host "==========================================================" -ForegroundColor Cyan
Write-Host "  READY! Opening http://localhost/banjirwatch/ ..." -ForegroundColor Green
Write-Host "  Demo Admin : admin@banjirwatch.my  / password" -ForegroundColor White
Write-Host "  Demo User  : aisyah@banjirwatch.my / password" -ForegroundColor White
Write-Host "==========================================================" -ForegroundColor Cyan
Write-Host ""

# Automatically open the live website in the default browser!
Start-Process "http://localhost/banjirwatch/"

