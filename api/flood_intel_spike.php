<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

$mapperFile = dirname(__DIR__) . '/includes/flood_intel_mapper.php';
$qualityFile = dirname(__DIR__) . '/includes/flood_intel_quality.php';
$intelFile = __DIR__ . '/flood_intel.php';

if (is_file($mapperFile)) {
    require_once $mapperFile;
}
if (is_file($qualityFile)) {
    require_once $qualityFile;
}
if (is_file($intelFile)) {
    require_once $intelFile;
}

$rawLocation = (string)($_GET['district'] ?? $_GET['q'] ?? 'Kuantan');
$thresholdWater = (float)($_GET['water_threshold'] ?? 0.3);
$thresholdRain  = (float)($_GET['rain_threshold'] ?? 10.0);

$district = function_exists('flood_intel_resolve_location')
    ? flood_intel_resolve_location($rawLocation)['district']
    : trim($rawLocation);

// Baca snapshot sebelumnya (baseline) dari cache
$previousCache = function_exists('flood_intel_read_cache')
    ? flood_intel_read_cache($district, 86400 * 7)
    : null;
$previousRecords = [];
$previousTime = null;
if ($previousCache !== null && isset($previousCache['payload']['data']) && is_array($previousCache['payload']['data'])) {
    foreach ($previousCache['payload']['data'] as $r) {
        if (is_array($r) && isset($r['station'])) {
            $previousRecords[strtolower((string)$r['station'])] = $r;
        }
    }
    $previousTime = (string)($previousCache['saved_at'] ?? '');
}

// Ambil bacaan terkini
$currentRecords = [];
$source = 'none';
$stale = true;
$error = null;

try {
    if (function_exists('fetch_district_jps_river')) {
        $res = fetch_district_jps_river($district);
        if (is_array($res) && !empty($res['ok'])) {
            if (isset($res['data']) && is_array($res['data'])) {
                $rawData = $res['data'];
            } elseif (isset($res['name'])) {
                $rawData = [[
                    'station'     => (string)$res['name'],
                    'district'    => (string)($res['district'] ?? $district),
                    'water_level' => $res['level_m'] ?? null,
                    'rainfall_mm' => (float)($res['rain_1h_mm'] ?? 0.0),
                    'status'      => (string)($res['status'] ?? 'NORMAL'),
                ]];
            } else {
                $rawData = [];
            }
            $currentRecords = function_exists('flood_intel_normalize_records')
                ? flood_intel_normalize_records($rawData)['records']
                : $rawData;
            $source = 'live';
            $stale = false;
            if (function_exists('flood_intel_save_cache')) {
                flood_intel_save_cache($district, ['data' => $currentRecords]);
            }
        } elseif (is_array($res) && !empty($res['error'])) {
            $error = (string)$res['error'];
        }
    } else {
        $error = 'fetch_district_jps_river() not defined yet in api/flood_intel.php.';
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
}

// Jika live gagal, guna snapshot terakhir
if ($source !== 'live' && $previousCache !== null && isset($previousCache['payload']['data'])) {
    $currentRecords = $previousCache['payload']['data'];
    $source = 'cache_fallback';
    $stale = true;
}

// Bandingkan delta (kadar perubahan)
$spikes = [];
$comparisons = [];

foreach ($currentRecords as $curr) {
    if (!is_array($curr)) {
        continue;
    }
    $station = (string)($curr['station'] ?? 'Unknown Station');
    $key = strtolower($station);
    $prev = $previousRecords[$key] ?? null;

    $currWater = is_numeric($curr['water_level'] ?? null) ? (float)$curr['water_level'] : null;
    $prevWater = ($prev && is_numeric($prev['water_level'] ?? null)) ? (float)$prev['water_level'] : null;
    $waterDelta = ($currWater !== null && $prevWater !== null) ? round($currWater - $prevWater, 3) : null;

    $currRain = (float)($curr['rainfall_mm'] ?? 0);
    $prevRain = $prev ? (float)($prev['rainfall_mm'] ?? 0) : null;
    $rainDelta = ($prevRain !== null) ? round($currRain - $prevRain, 2) : null;

    $isSpike = ($waterDelta !== null && $waterDelta >= $thresholdWater)
        || ($rainDelta !== null && $rainDelta >= $thresholdRain);

    $item = [
        'station'      => $station,
        'district'     => (string)($curr['district'] ?? $district),
        'water_level'  => $currWater,
        'water_delta'  => $waterDelta,
        'rainfall_mm'  => $currRain,
        'rain_delta'   => $rainDelta,
        'status'       => (string)($curr['status'] ?? 'normal'),
        'spike_alert'  => $isSpike,
    ];
    $comparisons[] = $item;
    if ($isSpike) {
        $spikes[] = $item;
    }
}

$cacheAge = $previousCache['age_sec'] ?? 0;
$quality = function_exists('flood_intel_evaluate_quality')
    ? flood_intel_evaluate_quality($currentRecords, $source, $stale, (int)$cacheAge)
    : null;

echo json_encode([
    'ok'             => true,
    'district'       => $district,
    'source'         => $source,
    'stale'          => $stale,
    'baseline_at'    => $previousTime,
    'checked_at'     => gmdate('c'),
    'thresholds'     => [
        'water_delta_m' => $thresholdWater,
        'rain_delta_mm' => $thresholdRain,
    ],
    'spike_count'    => count($spikes),
    'spikes'         => $spikes,
    'stations'       => $comparisons,
    'data_quality'   => $quality,
    'error'          => $error,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
