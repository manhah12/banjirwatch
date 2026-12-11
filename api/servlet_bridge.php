<?php
/**
 * Simple Java Servlet Bridge (Extra-Mark Component)
 * Sends live DB flood totals to Tomcat FloodServlet to calculate the national risk tier,
 * falling back cleanly to PHP/PDO if Tomcat is offline.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/db.php';

function fetch_servlet_or_fallback_summary(): array
{
    $pdo = get_db();

    $rStats = $pdo->query("
        SELECT
            COUNT(*) AS total_reports,
            SUM(CASE WHEN severity = 'Critical' THEN 1 ELSE 0 END) AS critical_reports,
            SUM(CASE WHEN severity = 'Warning' THEN 1 ELSE 0 END) AS warning_reports,
            COALESCE(MAX(water_depth_cm), 0) AS max_depth_cm
        FROM flood_reports
    ")->fetch();

    $aStats = $pdo->query("
        SELECT
            COUNT(*) AS total_aid,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) AS pending_aid
        FROM assistance_requests
    ")->fetch();

    $maxDepth = (int)($rStats['max_depth_cm'] ?? 0);
    $critical = (int)($rStats['critical_reports'] ?? 0);

    // Default fallback calculation
    $riskTier = ($maxDepth >= 70 || $critical >= 2) ? 'HIGH ALERT' : ($maxDepth >= 30 ? 'WARNING' : 'WATCH');
    $source = 'php-fallback';
    $servletVisits = null;

    $servletBase = app_config('servlet_url', 'http://127.0.0.1:8080/banjirwatch-servlet/flood');
    $callUrl = $servletBase . '?format=json&depth=' . $maxDepth . '&rain=' . ($critical * 20);

    if ($servletBase !== '' && function_exists('curl_init')) {
        $ch = curl_init($callUrl);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 1,
            CURLOPT_TIMEOUT        => 2,
            CURLOPT_HTTPHEADER     => ['Accept: application/json'],
        ]);
        $raw  = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);

        if ($raw !== false && $code >= 200 && $code < 300) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded) && !empty($decoded['ok'])) {
                $source        = 'java-servlet';
                $riskTier      = (string)($decoded['risk_tier'] ?? $riskTier);
                $servletVisits = (int)($decoded['visits'] ?? 1);
            }
        }
    }

    return [
        'ok'               => true,
        'source'           => $source,
        'endpoint'         => $servletBase,
        'servlet_visits'   => $servletVisits,
        'total_reports'    => (int)($rStats['total_reports'] ?? 0),
        'critical_reports' => $critical,
        'warning_reports'  => (int)($rStats['warning_reports'] ?? 0),
        'max_depth_cm'     => $maxDepth,
        'total_aid'        => (int)($aStats['total_aid'] ?? 0),
        'pending_aid'      => (int)($aStats['pending_aid'] ?? 0),
        'risk_tier'        => $riskTier,
    ];
}

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'servlet_bridge.php') {
    try {
        echo json_encode(fetch_servlet_or_fallback_summary(), JSON_UNESCAPED_SLASHES);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Failed to load summary.']);
    }
}
