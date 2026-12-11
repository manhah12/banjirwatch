<?php
/**
 * Official Malaysia JPS / Public Infobanjir Live River Water-Level Stations API
 * External API (Free, No API Key Required):
 *   https://api.data.gov.my/flood-warning
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/flood_intel.php';

function fetch_jps_river_stations(int $limit = 150): array
{
    $url = 'https://api.data.gov.my/flood-warning?limit=' . $limit;
    $res = http_get_raw($url, 7);
    if (!$res['ok']) {
        return ['ok' => false, 'stations' => [], 'error' => 'JPS river API temporarily unavailable.'];
    }

    $rows = json_decode($res['body'], true);
    if (!is_array($rows)) {
        return ['ok' => false, 'stations' => [], 'error' => 'Invalid response from JPS river API.'];
    }

    $stations = [];
    $alertCount = 0;
    foreach ($rows as $r) {
        if (!is_array($r)) continue;
        $lat = isset($r['latitude']) ? (float)$r['latitude'] : 0.0;
        $lng = isset($r['longitude']) ? (float)$r['longitude'] : 0.0;
        $lvl = $r['water_level_current'] ?? null;
        $ind = strtoupper(trim((string)($r['water_level_indicator'] ?? 'NORMAL')));

        if ($lat < 0.5 || $lat > 8.0 || $lng < 99.0 || $lng > 120.0 || $lvl === null || $ind === 'ERROR') {
            continue;
        }

        $normal  = isset($r['water_level_normal_level']) && is_numeric($r['water_level_normal_level']) ? (float)$r['water_level_normal_level'] : null;
        $alert   = isset($r['water_level_alert_level']) && is_numeric($r['water_level_alert_level']) ? (float)$r['water_level_alert_level'] : null;
        $warning = isset($r['water_level_warning_level']) && is_numeric($r['water_level_warning_level']) ? (float)$r['water_level_warning_level'] : null;
        $danger  = isset($r['water_level_danger_level']) && is_numeric($r['water_level_danger_level']) ? (float)$r['water_level_danger_level'] : null;
        $current = round((float)$lvl, 2);

        // Compute clean danger fill percentage (0-100%)
        $pct = 25;
        if ($normal !== null && $danger !== null && $danger > $normal) {
            $pct = (int)max(8, min(100, round((($current - $normal) / ($danger - $normal)) * 100)));
        } elseif ($ind === 'DANGER') {
            $pct = 98;
        } elseif ($ind === 'WARNING') {
            $pct = 78;
        } elseif ($ind === 'ALERT') {
            $pct = 58;
        }

        if (in_array($ind, ['ALERT', 'WARNING', 'DANGER'], true)) {
            $alertCount++;
        }

        $stations[] = [
            'id'         => (string)($r['station_id'] ?? ''),
            'name'       => trim((string)($r['station_name'] ?? 'River Gauge')),
            'district'   => trim((string)($r['district'] ?? '')),
            'state'      => trim((string)($r['state'] ?? '')),
            'basin'      => trim((string)($r['main_basin'] ?? $r['sub_basin'] ?? '')),
            'lat'        => round($lat, 5),
            'lng'        => round($lng, 5),
            'level_m'    => $current,
            'normal_m'   => $normal !== null ? round($normal, 2) : null,
            'alert_m'    => $alert !== null ? round($alert, 2) : null,
            'warning_m'  => $warning !== null ? round($warning, 2) : null,
            'danger_m'   => $danger !== null ? round($danger, 2) : null,
            'fill_pct'   => $pct,
            'status'     => $ind,
            'trend'      => strtoupper(trim((string)($r['water_level_trend'] ?? 'STEADY'))),
            'rain_1h_mm' => isset($r['rainfall_latest_1hr']) && is_numeric($r['rainfall_latest_1hr']) ? round((float)$r['rainfall_latest_1hr'], 1) : 0.0,
        ];
    }

    return [
        'ok'          => true,
        'source'      => 'JPS / Public Infobanjir (data.gov.my)',
        'count'       => count($stations),
        'alert_count' => $alertCount,
        'stations'    => $stations,
    ];
}

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'rivers.php') {
    echo json_encode(fetch_jps_river_stations(150), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
