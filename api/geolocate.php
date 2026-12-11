<?php
/**
 * Privacy-Respecting IP Geolocation Endpoint (called ONLY after explicit user permission)
 * Uses free keyless ipwho.is with fallback to ip-api.com.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/flood_intel.php';

$clientIp = trim((string)($_SERVER['REMOTE_ADDR'] ?? ''));
// When running on localhost (XAMPP), query without IP so provider uses server's real outbound Malaysian ISP IP
$isLocal = ($clientIp === '' || $clientIp === '127.0.0.1' || $clientIp === '::1' || str_starts_with($clientIp, '192.168.') || str_starts_with($clientIp, '10.'));
$url1 = $isLocal ? 'https://ipwho.is/' : ('https://ipwho.is/' . rawurlencode($clientIp));

$res = http_get_raw($url1, 5);
if ($res['ok']) {
    $d = json_decode($res['body'], true);
    if (is_array($d) && !empty($d['success']) && isset($d['latitude'], $d['longitude'])) {
        $lat = round((float)$d['latitude'], 5);
        $lng = round((float)$d['longitude'], 5);
        $inMy = strtoupper((string)($d['country_code'] ?? '')) === 'MY' && is_malaysia_bounds($lat, $lng);
        echo json_encode([
            'ok'               => true,
            'source'           => 'ip',
            'city'             => trim((string)($d['city'] ?? $d['region'] ?? 'Malaysia')),
            'region'           => trim((string)($d['region'] ?? 'Malaysia')),
            'country_code'     => strtoupper((string)($d['country_code'] ?? '')),
            'lat'              => $lat,
            'lng'              => $lng,
            'in_malaysia'      => $inMy,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// Fallback: ip-api.com (free keyless)
$url2 = $isLocal
    ? 'http://ip-api.com/json/?fields=status,countryCode,regionName,city,lat,lon'
    : ('http://ip-api.com/json/' . rawurlencode($clientIp) . '?fields=status,countryCode,regionName,city,lat,lon');
$res2 = http_get_raw($url2, 5);
if ($res2['ok']) {
    $d2 = json_decode($res2['body'], true);
    if (is_array($d2) && ($d2['status'] ?? '') === 'success') {
        $lat = round((float)$d2['lat'], 5);
        $lng = round((float)$d2['lon'], 5);
        $inMy = strtoupper((string)($d2['countryCode'] ?? '')) === 'MY' && is_malaysia_bounds($lat, $lng);
        echo json_encode([
            'ok'               => true,
            'source'           => 'ip',
            'city'             => trim((string)($d2['city'] ?? $d2['regionName'] ?? 'Malaysia')),
            'region'           => trim((string)($d2['regionName'] ?? 'Malaysia')),
            'country_code'     => strtoupper((string)($d2['countryCode'] ?? '')),
            'lat'              => $lat,
            'lng'              => $lng,
            'in_malaysia'      => $inMy,
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}

echo json_encode([
    'ok'    => false,
    'error' => 'Could not detect IP location automatically. Please type your Malaysian town manually.',
], JSON_UNESCAPED_SLASHES);
