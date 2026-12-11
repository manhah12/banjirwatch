<?php
/**
 * BanjirWatch Local API Key Shortcut Endpoint (Localhost-only)
 * Lets anyone who clones the repo from GitHub press Ctrl+Shift+K (or click the key icon)
 * to save their own DeepSeek / Gemini API key directly into gitignored config.local.php.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../config.php';

$remoteIp = (string)($_SERVER['REMOTE_ADDR'] ?? '');
$isLocal = in_array($remoteIp, ['127.0.0.1', '::1', 'localhost'], true);

function mask_key(string $k): string
{
    $k = trim($k);
    if ($k === '' || str_starts_with($k, 'YOUR_')) return '';
    if (strlen($k) <= 10) return str_repeat('*', strlen($k));
    return substr($k, 0, 6) . '••••' . substr($k, -4);
}

$localPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config.local.php';

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $ds = app_config('deepseek_api_key', '');
    $gm = app_config('gemini_api_key', '');
    $dsOk = $ds !== '' && $ds !== 'YOUR_DEEPSEEK_API_KEY_HERE';
    $gmOk = $gm !== '' && $gm !== 'YOUR_GEMINI_API_KEY_HERE';
    echo json_encode([
        'ok'              => true,
        'can_save'        => $isLocal,
        'has_deepseek'    => $dsOk,
        'has_gemini'      => $gmOk,
        'deepseek_masked' => $dsOk ? mask_key($ds) : '',
        'gemini_masked'   => $gmOk ? mask_key($gm) : '',
    ], JSON_UNESCAPED_SLASHES);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!$isLocal) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'API key editing is restricted to localhost (127.0.0.1).']);
    exit;
}

$payload = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON payload']);
    exit;
}

// Start from existing config.local.php if present, else clean defaults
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

if (is_file($localPath)) {
    $loaded = @require $localPath;
    if (is_array($loaded)) {
        $cfg = array_merge($cfg, $loaded);
    }
}

$dsInput = trim((string)($payload['deepseek_api_key'] ?? ''));
$gmInput = trim((string)($payload['gemini_api_key'] ?? ''));

if (!empty($payload['clear_deepseek'])) {
    $cfg['deepseek_api_key'] = '';
} elseif ($dsInput !== '') {
    $cfg['deepseek_api_key'] = mb_substr($dsInput, 0, 240);
}

if (!empty($payload['clear_gemini'])) {
    $cfg['gemini_api_key'] = '';
} elseif ($gmInput !== '') {
    $cfg['gemini_api_key'] = mb_substr($gmInput, 0, 240);
}

$lines = [
    '<?php',
    '/**',
    ' * Local runtime configuration (excluded from Git via .gitignore).',
    ' * Managed safely via Ctrl+Shift+K shortcut or set_api_key.bat.',
    ' */',
    'return [',
];
foreach ($cfg as $k => $v) {
    $lines[] = '    ' . var_export((string)$k, true) . ' => ' . var_export((string)$v, true) . ',';
}
$lines[] = '];';
$lines[] = '';

$written = @file_put_contents($localPath, implode("\n", $lines), LOCK_EX);
if ($written === false) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'error' => 'Could not write config.local.php — check folder permissions.']);
    exit;
}

$dsNow = (string)($cfg['deepseek_api_key'] ?? '');
$gmNow = (string)($cfg['gemini_api_key'] ?? '');
$dsOk = $dsNow !== '' && $dsNow !== 'YOUR_DEEPSEEK_API_KEY_HERE';
$gmOk = $gmNow !== '' && $gmNow !== 'YOUR_GEMINI_API_KEY_HERE';

echo json_encode([
    'ok'              => true,
    'has_deepseek'    => $dsOk,
    'has_gemini'      => $gmOk,
    'deepseek_masked' => $dsOk ? mask_key($dsNow) : '',
    'gemini_masked'   => $gmOk ? mask_key($gmNow) : '',
], JSON_UNESCAPED_SLASHES);
