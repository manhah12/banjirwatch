<#
.SYNOPSIS
    BanjirWatch True 1-Click Setup & Launch Script (Windows + XAMPP)
    - Auto-locates XAMPP (C:\xampp, D:\xampp, E:\xampp)
    - Preserves any existing DeepSeek/Gemini API keys in config.local.php
    - Syncs project into <XAMPP>\htdocs\banjirwatch
    - Automatically starts Apache, MySQL, and Tomcat (Java Servlet) as detached background services
    - Automatically imports database\banjirwatch.sql into MySQL on first run (use -ResetDb to re-import)
    - Verifies http://localhost/banjirwatch/ returns HTTP 200 BEFORE opening the browser
#>

param(
    [switch]$ResetDb,
    [switch]$NoBrowser
)

$ErrorActionPreference = 'Continue'
$Root = Split-Path -Parent $MyInvocation.MyCommand.Path

function Test-TcpPort {
    param([string]$HostName = '127.0.0.1', [int]$Port, [int]$TimeoutMs = 450)
    try {
        $tcp = New-Object System.Net.Sockets.TcpClient
        $iar = $tcp.BeginConnect($HostName, $Port, $null, $null)
        if ($iar.AsyncWaitHandle.WaitOne($TimeoutMs, $false)) {
            $tcp.EndConnect($iar)
            $tcp.Close()
            return $true
        }
        $tcp.Close()
    } catch {}
    return $false
}

function Wait-TcpPort {
    param([int]$Port, [int]$TimeoutSec = 18)
    $deadline = (Get-Date).AddSeconds($TimeoutSec)
    while ((Get-Date) -lt $deadline) {
        if (Test-TcpPort -Port $Port -TimeoutMs 400) { return $true }
        Start-Sleep -Milliseconds 350
    }
    return $false
}

function Test-HttpOk {
    param([string]$Url, [int]$TimeoutSec = 4)
    try {
        $resp = Invoke-WebRequest -UseBasicParsing -Uri $Url -TimeoutSec $TimeoutSec -ErrorAction Stop
        return ($resp.StatusCode -ge 200 -and $resp.StatusCode -lt 400)
    } catch {
        return $false
    }
}

function Start-DetachedHidden {
    param(
        [string]$CommandLine,
        [string]$WorkingDirectory,
        [string]$FallbackFile,
        [string[]]$FallbackArgs = @()
    )
    # Try WMI Win32_Process.Create first so background daemons survive closing CLICK_ME.bat cleanly
    try {
        $startup = New-CimInstance -ClassName Win32_ProcessStartup -Property @{ ShowWindow = [uint16]0 } -ClientOnly -ErrorAction Stop
        $res = Invoke-CimMethod -ClassName Win32_Process -MethodName Create -Arguments @{
            CommandLine               = $CommandLine
            CurrentDirectory          = $WorkingDirectory
            ProcessStartupInformation = $startup
        } -ErrorAction Stop
        if ($res.ReturnValue -eq 0) {
            return $true
        }
    } catch {}

    # Fallback: Start-Process -WindowStyle Hidden
    try {
        if ($FallbackArgs.Count -gt 0) {
            Start-Process -FilePath $FallbackFile -ArgumentList $FallbackArgs -WorkingDirectory $WorkingDirectory -WindowStyle Hidden -ErrorAction Stop | Out-Null
        } else {
            Start-Process -FilePath $FallbackFile -WorkingDirectory $WorkingDirectory -WindowStyle Hidden -ErrorAction Stop | Out-Null
        }
        return $true
    } catch {
        return $false
    }
}

function Test-HasRealApiKey {
    param([string]$CfgPath)
    if (-not (Test-Path $CfgPath)) { return $false }
    $txt = Get-Content $CfgPath -Raw -ErrorAction SilentlyContinue
    if (-not $txt) { return $false }
    if ($txt -match "'deepseek_api_key'\s*=>\s*'([^']+)'") {
        $val = $Matches[1].Trim()
        if ($val -and $val -notmatch 'YOUR_|PASTE_|REPLACE_|CHANGE_ME') { return $true }
    }
    if ($txt -match "'gemini_api_key'\s*=>\s*'([^']+)'") {
        $val = $Matches[1].Trim()
        if ($val -and $val -notmatch 'YOUR_|PASTE_|REPLACE_|CHANGE_ME') { return $true }
    }
    return $false
}

function Find-JavaHome {
    foreach ($candidate in @($env:JAVA_HOME, $env:JRE_HOME)) {
        if ($candidate -and (Test-Path (Join-Path $candidate 'bin\java.exe'))) {
            return $candidate
        }
    }
    $searchBases = @(
        'C:\Program Files\Java',
        'C:\Program Files\Eclipse Adoptium',
        'C:\Program Files\Microsoft',
        'C:\Program Files\Zulu',
        'C:\Program Files\Amazon Corretto',
        'C:\Program Files (x86)\Java'
    )
    $foundJdks = @()
    $foundJres = @()
    foreach ($base in $searchBases) {
        if (-not (Test-Path $base)) { continue }
        $dirs = Get-ChildItem $base -Directory -ErrorAction SilentlyContinue | Sort-Object Name -Descending
        foreach ($d in $dirs) {
            if (Test-Path (Join-Path $d.FullName 'bin\java.exe')) {
                if (Test-Path (Join-Path $d.FullName 'bin\javac.exe')) {
                    $foundJdks += $d.FullName
                } else {
                    $foundJres += $d.FullName
                }
            }
        }
    }
    if ($foundJdks.Count -gt 0) { return $foundJdks[0] }
    if ($foundJres.Count -gt 0) { return $foundJres[0] }
    return $null
}

function Get-PortOwnerName {
    param([int]$Port)
    try {
        $conn = Get-NetTCPConnection -LocalPort $Port -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($conn) {
            $proc = Get-Process -Id $conn.OwningProcess -ErrorAction SilentlyContinue
            if ($proc) { return "$($proc.Name) (PID $($proc.Id))" }
            return "PID $($conn.OwningProcess)"
        }
    } catch {}
    return $null
}

Write-Host ""
Write-Host "==========================================================" -ForegroundColor Cyan
Write-Host "  BanjirWatch - 1-Click Setup and Launch (BCI2323 UMPSA)" -ForegroundColor Cyan
Write-Host "==========================================================" -ForegroundColor Cyan

# --- STEP 1: Locate XAMPP & check config.local.php ---
$XamppCandidates = @($env:XAMPP_HOME, 'C:\xampp', 'D:\xampp', 'E:\xampp') | Where-Object { $_ -and (Test-Path $_) }
$Xampp = $XamppCandidates | Select-Object -First 1
if (-not $Xampp) {
    Write-Host "[ERROR] XAMPP not found (checked C:\xampp, D:\xampp, E:\xampp)." -ForegroundColor Red
    Write-Host "        Install XAMPP from https://www.apachefriends.org/download.html then re-run CLICK_ME.bat." -ForegroundColor Yellow
    exit 1
}

$WebDest     = Join-Path $Xampp 'htdocs\banjirwatch'
$ApacheDir   = Join-Path $Xampp 'apache'
$HttpdExe    = Join-Path $Xampp 'apache\bin\httpd.exe'
$HttpdConf   = Join-Path $Xampp 'apache\conf\httpd.conf'
$MysqldExe   = Join-Path $Xampp 'mysql\bin\mysqld.exe'
$MysqlExe    = Join-Path $Xampp 'mysql\bin\mysql.exe'
$MysqlIni    = Join-Path $Xampp 'mysql\bin\my.ini'
$TomcatDir   = Join-Path $Xampp 'tomcat'
$TomcatApps  = Join-Path $TomcatDir 'webapps\banjirwatch-servlet'

# Detect Apache port from httpd.conf (default 80)
$ApachePort = 80
if (Test-Path $HttpdConf) {
    $listenMatch = Select-String -Path $HttpdConf -Pattern '^\s*Listen\s+(?:[\d\.]+:)?(\d+)' | Select-Object -First 1
    if ($listenMatch) {
        $ApachePort = [int]$listenMatch.Matches[0].Groups[1].Value
    }
}
$AppUrl = if ($ApachePort -eq 80) { 'http://localhost/banjirwatch/' } else { "http://localhost:$ApachePort/banjirwatch/" }

$LocalCfg   = Join-Path $Root 'config.local.php'
$DestCfg    = Join-Path $WebDest 'config.local.php'
$ExampleCfg = Join-Path $Root 'config.example.php'

$PreserveDestKey = (-not (Test-HasRealApiKey $LocalCfg)) -and (Test-HasRealApiKey $DestCfg)

if ($PreserveDestKey) {
    Write-Host "[1/6] XAMPP found at $Xampp (keeping your existing API key in htdocs)." -ForegroundColor Green
} elseif (-not (Test-Path $LocalCfg) -and (Test-Path $ExampleCfg)) {
    Copy-Item $ExampleCfg $LocalCfg
    Write-Host "[1/6] XAMPP found at $Xampp. Created config.local.php (press Ctrl+Shift+K on the site to add your API key)." -ForegroundColor Yellow
} else {
    Write-Host "[1/6] XAMPP found at $Xampp. config.local.php ready." -ForegroundColor Green
}

# --- STEP 2: Sync project to XAMPP htdocs ---
if ($Root.TrimEnd('\').ToLower() -ne $WebDest.TrimEnd('\').ToLower()) {
    Write-Host "[2/6] Syncing files to $WebDest ..." -ForegroundColor White
    New-Item -ItemType Directory -Force -Path $WebDest | Out-Null
    $roboArgs = @($Root, $WebDest, '/E', '/NFL', '/NDL', '/NJH', '/NJS', '/NC', '/NS', '/XD', '.git', '.vscode', '.vs', 'servlet')
    if ($PreserveDestKey) {
        $roboArgs += @('/XF', 'config.local.php')
    }
    & robocopy @roboArgs | Out-Null
    if ($LASTEXITCODE -gt 7) {
        Write-Host "[ERROR] File sync failed (robocopy exit $LASTEXITCODE)." -ForegroundColor Red
        exit 1
    }
    Write-Host "      Synced cleanly to $WebDest" -ForegroundColor Green
} else {
    Write-Host "[2/6] Project is already inside $WebDest." -ForegroundColor Green
}

# --- STEP 3: Auto-Start Apache ---
$ApacheUp = Test-TcpPort -Port $ApachePort
if (-not $ApacheUp) {
    if (-not (Test-Path $HttpdExe)) {
        Write-Host "[3/6] [ERROR] Apache binary missing at $HttpdExe" -ForegroundColor Red
        exit 1
    }
    Write-Host "[3/6] Starting Apache web server (port $ApachePort) ..." -ForegroundColor White
    $apacheDirSlash = $ApacheDir -replace '\\', '/'
    Start-DetachedHidden `
        -CommandLine "`"$HttpdExe`" -d `"$apacheDirSlash`"" `
        -WorkingDirectory $Xampp `
        -FallbackFile $HttpdExe `
        -FallbackArgs @('-d', $apacheDirSlash) | Out-Null

    $ApacheUp = Wait-TcpPort -Port $ApachePort -TimeoutSec 15
    if ($ApacheUp) {
        Write-Host "      Apache started on port $ApachePort!" -ForegroundColor Green
    } else {
        $owner = Get-PortOwnerName -Port $ApachePort
        Write-Host "      [ERROR] Apache failed to start on port $ApachePort." -ForegroundColor Red
        if ($owner) {
            Write-Host "      Port $ApachePort is used by: $owner" -ForegroundColor Yellow
        }
        $errLog = Join-Path $Xampp 'apache\logs\error.log'
        if (Test-Path $errLog) {
            Write-Host "      Last Apache log lines:" -ForegroundColor Yellow
            Get-Content $errLog -Tail 4 | ForEach-Object { Write-Host "        $_" -ForegroundColor DarkYellow }
        }
        exit 1
    }
} else {
    Write-Host "[3/6] Apache is already running on port $ApachePort." -ForegroundColor Green
}

# --- STEP 4: Auto-Start MySQL & Auto-Import Database ---
$MysqlUp = Test-TcpPort -Port 3306
if (-not $MysqlUp) {
    if (-not (Test-Path $MysqldExe)) {
        Write-Host "[4/6] [ERROR] MySQL binary missing at $MysqldExe" -ForegroundColor Red
        exit 1
    }
    Write-Host "[4/6] Starting MySQL database server (port 3306) ..." -ForegroundColor White
    Start-DetachedHidden `
        -CommandLine "`"$MysqldExe`" --defaults-file=`"$MysqlIni`" --standalone" `
        -WorkingDirectory $Xampp `
        -FallbackFile $MysqldExe `
        -FallbackArgs @("--defaults-file=$MysqlIni", '--standalone') | Out-Null

    $MysqlUp = Wait-TcpPort -Port 3306 -TimeoutSec 22
    if (-not $MysqlUp) {
        Write-Host "      [ERROR] MySQL failed to start on port 3306. Check $Xampp\mysql\data\mysql_error.log." -ForegroundColor Red
        exit 1
    }
    Write-Host "      MySQL started on port 3306!" -ForegroundColor Green
} else {
    Write-Host "[4/6] MySQL is already running on port 3306." -ForegroundColor Green
}

# Wait until MySQL accepts SQL queries (InnoDB warm-up)
$MysqlReady = $false
if (Test-Path $MysqlExe) {
    for ($i = 0; $i -lt 15; $i++) {
        & $MysqlExe -u root -e "SELECT 1;" 2>$null | Out-Null
        if ($LASTEXITCODE -eq 0) {
            $MysqlReady = $true
            break
        }
        Start-Sleep -Milliseconds 450
    }
}

$DbStatus = 'Needs check'
$SqlFile = Join-Path $Root 'database\banjirwatch.sql'
if ($MysqlReady -and (Test-Path $SqlFile)) {
    $tblCount = (& $MysqlExe -u root -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='banjirwatch' AND table_name='flood_reports';" 2>$null | Out-String).Trim()
    if ((-not $ResetDb) -and ($tblCount -eq '1')) {
        $ppsCount = (& $MysqlExe -u root -N -B -e "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='banjirwatch' AND table_name='pps_shelters';" 2>$null | Out-String).Trim()
        $PpsSqlFile = Join-Path $Root 'database\pps_shelters.sql'
        if (($ppsCount -ne '1') -and (Test-Path $PpsSqlFile)) {
            Write-Host "      Adding new 'pps_shelters' table to existing 'banjirwatch' database ..." -ForegroundColor White
            $psiPps = New-Object System.Diagnostics.ProcessStartInfo
            $psiPps.FileName = $MysqlExe
            $psiPps.Arguments = '--default-character-set=utf8mb4 -u root banjirwatch'
            $psiPps.RedirectStandardInput = $true
            $psiPps.RedirectStandardError = $true
            $psiPps.UseShellExecute = $false
            $psiPps.CreateNoWindow = $true
            $procPps = [System.Diagnostics.Process]::Start($psiPps)
            $ppsBytes = [System.IO.File]::ReadAllBytes($PpsSqlFile)
            $procPps.StandardInput.BaseStream.Write($ppsBytes, 0, $ppsBytes.Length)
            $procPps.StandardInput.Close()
            $procPps.WaitForExit()
        }
        Write-Host "      Database 'banjirwatch' already exists (kept your saved reports intact)." -ForegroundColor Green
        $DbStatus = 'Ready (existing data preserved)'
    } else {
        Write-Host "      Importing database\banjirwatch.sql into MySQL ..." -ForegroundColor White
        $psi = New-Object System.Diagnostics.ProcessStartInfo
        $psi.FileName = $MysqlExe
        $psi.Arguments = '--default-character-set=utf8mb4 -u root'
        $psi.RedirectStandardInput = $true
        $psi.RedirectStandardError = $true
        $psi.UseShellExecute = $false
        $psi.CreateNoWindow = $true
        $proc = [System.Diagnostics.Process]::Start($psi)
        $sqlBytes = [System.IO.File]::ReadAllBytes($SqlFile)
        $proc.StandardInput.BaseStream.Write($sqlBytes, 0, $sqlBytes.Length)
        $proc.StandardInput.Close()
        $errText = $proc.StandardError.ReadToEnd()
        $proc.WaitForExit()
        if ($proc.ExitCode -eq 0) {
            Write-Host "      MySQL database 'banjirwatch' imported cleanly!" -ForegroundColor Green
            $DbStatus = 'Imported cleanly'
        } else {
            Write-Host "      [WARN] MySQL import returned exit $($proc.ExitCode): $errText" -ForegroundColor Yellow
            $DbStatus = 'Import warning (check phpMyAdmin)'
        }
    }
} else {
    Write-Host "      [WARN] Could not log into MySQL as root without password. If you set a MySQL root password, import database\banjirwatch.sql via phpMyAdmin." -ForegroundColor Yellow
    $DbStatus = 'Password protected (import manually)'
}

# --- STEP 5: Deploy & Auto-Start Java Servlet (Tomcat) ---
$ServletUrl = 'http://localhost:8080/banjirwatch-servlet/flood'
$ServletStatus = 'PHP Fallback active'
$PrebuiltServlet = Join-Path $Root 'servlet\prebuilt\banjirwatch-servlet'

if ((Test-Path $PrebuiltServlet) -and (Test-Path (Join-Path $TomcatDir 'webapps'))) {
    Write-Host "[5/6] Deploying pre-compiled Java FloodServlet ..." -ForegroundColor White
    New-Item -ItemType Directory -Force -Path $TomcatApps | Out-Null
    & robocopy $PrebuiltServlet $TomcatApps /E /NFL /NDL /NJH /NJS /NC /NS | Out-Null

    if (Test-HttpOk -Url $ServletUrl -TimeoutSec 2) {
        Write-Host "      Tomcat Java Servlet is already running!" -ForegroundColor Green
        $ServletStatus = 'RUNNING (Tomcat :8080)'
    } else {
        $port8080Owner = Get-PortOwnerName -Port 8080
        if ($port8080Owner -and ($port8080Owner -notmatch 'java')) {
            Write-Host "      Port 8080 is currently held by $port8080Owner." -ForegroundColor Yellow
            Write-Host "      Tomcat skipped for now (website works 100% via PHP fallback; close that app and re-run if you need Tomcat)." -ForegroundColor Yellow
            $ServletStatus = "PHP Fallback (port 8080 busy: $port8080Owner)"
        } else {
            $JavaHome = Find-JavaHome
            $CatalinaBat = Join-Path $TomcatDir 'bin\catalina.bat'
            if ($JavaHome -and (Test-Path $CatalinaBat)) {
                Write-Host "      Starting Tomcat with Java ($JavaHome) ..." -ForegroundColor White
                $tomcatCmd = "cmd.exe /c `"set JAVA_HOME=$JavaHome&& set CATALINA_HOME=$TomcatDir&& set CATALINA_BASE=$TomcatDir&& call `"$CatalinaBat`" run`""
                $env:JAVA_HOME = $JavaHome
                $env:CATALINA_HOME = $TomcatDir
                $env:CATALINA_BASE = $TomcatDir
                Start-DetachedHidden `
                    -CommandLine $tomcatCmd `
                    -WorkingDirectory $TomcatDir `
                    -FallbackFile 'cmd.exe' `
                    -FallbackArgs @('/c', "`"$CatalinaBat`" run") | Out-Null

                $deadline = (Get-Date).AddSeconds(16)
                $tomcatReady = $false
                while ((Get-Date) -lt $deadline) {
                    if (Test-HttpOk -Url $ServletUrl -TimeoutSec 2) {
                        $tomcatReady = $true
                        break
                    }
                    Start-Sleep -Milliseconds 600
                }
                if ($tomcatReady) {
                    Write-Host "      Tomcat Java Servlet is LIVE at $ServletUrl" -ForegroundColor Green
                    $ServletStatus = 'RUNNING (Tomcat :8080)'
                } else {
                    Write-Host "      Tomcat is still warming up (website works immediately via PHP fallback)." -ForegroundColor Yellow
                    $ServletStatus = 'Starting / PHP Fallback'
                }
            } else {
                Write-Host "      Java JDK/JRE not detected - deployed servlet files, using PHP fallback." -ForegroundColor Yellow
                $ServletStatus = 'PHP Fallback (Java not installed)'
            }
        }
    }
} else {
    Write-Host "[5/6] Tomcat not installed in XAMPP - using PHP fallback (app works 100%)." -ForegroundColor Yellow
}

# --- STEP 6: Verify Website & MySQL API Respond HTTP 200 BEFORE Opening Browser ---
Write-Host "[6/6] Verifying $AppUrl is live ..." -ForegroundColor White
$SiteReady = $false
for ($i = 0; $i -lt 12; $i++) {
    if (Test-HttpOk -Url $AppUrl -TimeoutSec 3) {
        $SiteReady = $true
        break
    }
    Start-Sleep -Milliseconds 400
}

Write-Host ""
Write-Host "==========================================================" -ForegroundColor Cyan
if ($SiteReady) {
    Write-Host "  ALL SYSTEMS LIVE! Opening $AppUrl" -ForegroundColor Green
} else {
    Write-Host "  [WARN] Apache started, but $AppUrl did not answer HTTP 200 yet." -ForegroundColor Yellow
}
Write-Host "  Apache       : RUNNING (port $ApachePort)" -ForegroundColor White
Write-Host "  MySQL        : RUNNING (port 3306) - $DbStatus" -ForegroundColor White
Write-Host "  Java Servlet : $ServletStatus" -ForegroundColor White
Write-Host "  --------------------------------------------------------" -ForegroundColor DarkCyan
Write-Host "  Demo Admin   : admin@banjirwatch.my  / password" -ForegroundColor White
Write-Host "  Demo User    : aisyah@banjirwatch.my / password" -ForegroundColor White
Write-Host "  AI API Key   : Press Ctrl+Shift+K on the site (or run set_api_key.bat)" -ForegroundColor White
Write-Host "  Stop Servers : Double-click STOP_SERVERS.bat when finished" -ForegroundColor DarkGray
Write-Host "==========================================================" -ForegroundColor Cyan
Write-Host ""

if (-not $NoBrowser) {
    Start-Process $AppUrl
}
