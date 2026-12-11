<#
.SYNOPSIS
    1-Click Shortcut to insert your own DeepSeek & optional Gemini Search API keys into config.local.php
    and sync them to XAMPP (C:\xampp\htdocs\banjirwatch\config.local.php).
#>

$Root = Split-Path -Parent $MyInvocation.MyCommand.Path
$LocalPath = Join-Path $Root 'config.local.php'
$XamppCfg  = 'C:\xampp\htdocs\banjirwatch\config.local.php'

Write-Host ""
Write-Host "==========================================================" -ForegroundColor Cyan
Write-Host "  BanjirWatch — Insert Your Own API Keys" -ForegroundColor Cyan
Write-Host "==========================================================" -ForegroundColor Cyan
Write-Host "  DeepSeek key : https://platform.deepseek.com/api_keys" -ForegroundColor Gray
Write-Host "  Gemini key   : https://aistudio.google.com/apikey (optional)" -ForegroundColor Gray
Write-Host "  Tip: Leave a field blank to keep the existing key." -ForegroundColor Gray
Write-Host ""

$dsKey = (Read-Host "Paste DeepSeek API Key (sk-...)").Trim()
$gmKey = (Read-Host "Paste Gemini Search API Key (AIza..., optional)").Trim()

if ($dsKey -eq '' -and $gmKey -eq '') {
    Write-Host "[INFO] Nothing entered — config.local.php unchanged." -ForegroundColor Yellow
    exit 0
}

# Use PHP to safely merge & write config.local.php with var_export
$phpExe = 'C:\xampp\php\php.exe'
if (-not (Test-Path $phpExe)) {
    Write-Host "[ERROR] C:\xampp\php\php.exe not found. Please install XAMPP first." -ForegroundColor Red
    exit 1
}

$env:BW_DS_KEY = $dsKey
$env:BW_GM_KEY = $gmKey
$env:BW_CFG_TARGET = $LocalPath

$phpCode = @'
$path = getenv('BW_CFG_TARGET');
$cfg = [
    'db_host'          => '127.0.0.1',
    'db_port'          => '3306',
    'db_name'          => 'banjirwatch',
    'db_user'          => 'root',
    'db_pass'          => '',
    'deepseek_api_key' => '',
    'deepseek_model'   => 'deepseek-chat',
    'deepseek_url'     => 'https://api.deepseek.com/chat/completions',
    'gemini_api_key'   => '',
    'gemini_model'     => 'gemini-2.5-flash',
    'servlet_url'      => 'http://127.0.0.1:8080/banjirwatch-servlet/flood',
];
if (is_file($path)) {
    $loaded = @require $path;
    if (is_array($loaded)) $cfg = array_merge($cfg, $loaded);
}
$ds = trim((string)getenv('BW_DS_KEY'));
$gm = trim((string)getenv('BW_GM_KEY'));
if ($ds !== '') $cfg['deepseek_api_key'] = $ds;
if ($gm !== '') $cfg['gemini_api_key'] = $gm;
$lines = ["<?php", "/**", " * Local runtime configuration (excluded from Git via .gitignore).", " */", "return ["];
foreach ($cfg as $k => $v) {
    $lines[] = '    ' . var_export((string)$k, true) . ' => ' . var_export((string)$v, true) . ',';
}
$lines[] = "];";
$lines[] = "";
file_put_contents($path, implode("\n", $lines), LOCK_EX);
echo "OK";
'@

$res = & $phpExe -r $phpCode
if ($res -ne 'OK') {
    Write-Host "[ERROR] Failed to write $LocalPath" -ForegroundColor Red
    exit 1
}

Write-Host "[OK] Saved API keys to $LocalPath" -ForegroundColor Green
if ((Test-Path 'C:\xampp\htdocs\banjirwatch') -and ($LocalPath.ToLower() -ne $XamppCfg.ToLower())) {
    Copy-Item -Force $LocalPath $XamppCfg
    Write-Host "[OK] Synced config.local.php to $XamppCfg" -ForegroundColor Green
}
Write-Host ""
Write-Host "You can now open http://localhost/banjirwatch/ and chat with DeepSeek!" -ForegroundColor Cyan
