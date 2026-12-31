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

$districtsParam = (string)($_GET['districts'] ?? 'Pekan,Kuantan,Temerloh,Kota Bharu,Petaling,WP Kuala Lumpur,Timur Laut');
$list = array_slice(array_filter(array_map('trim', explode(',', $districtsParam))), 0, 15);

function rainfall_intensity_band(float $mm): array
{
    if ($mm >= 60.0) {
        return ['level' => 'very_heavy', 'color' => '#dc2626', 'label' => 'Very Heavy (>=60mm)'];
    }
    if ($mm >= 30.0) {
        return ['level' => 'heavy', 'color' => '#ea580c', 'label' => 'Heavy (30-59mm)'];
    }
    if ($mm >= 10.0) {
        return ['level' => 'moderate', 'color' => '#f59e0b', 'label' => 'Moderate (10-29mm)'];
    }
    if ($mm > 0.0) {
        return ['level' => 'light', 'color' => '#38bdf8', 'label' => 'Light (<10mm)'];
    }
    return ['level' => 'dry', 'color' => '#94a3b8', 'label' => 'Dry (0mm)'];
}

$grid = [];
$allRecords = [];

foreach ($list as $name) {
    $resolved = function_exists('flood_intel_resolve_location')
        ? flood_intel_resolve_location($name)
        : ['district' => $name, 'label' => $name, 'lat' => null, 'lng' => null];
    $district = $resolved['district'];

    $records = [];
    $source = 'none';
    $stale = true;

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
                $records = function_exists('flood_intel_normalize_records')
                    ? flood_intel_normalize_records($rawData)['records']
                    : $rawData;
                $source = 'live';
                $stale = false;
                if (function_exists('flood_intel_save_cache')) {
                    flood_intel_save_cache($district, ['data' => $records]);
                }
            }
        }
    } catch (Throwable $e) {
        $source = 'error';
    }

    if ($source !== 'live' && function_exists('flood_intel_read_cache')) {
        $cached = flood_intel_read_cache($district, 86400 * 7);
        if ($cached !== null && isset($cached['payload']['data']) && is_array($cached['payload']['data'])) {
            $records = $cached['payload']['data'];
            $source = 'cache_fallback';
            $stale = true;
        }
    }

    $maxRain = 0.0;
    $sumRain = 0.0;
    $countRain = 0;

    foreach ($records as $row) {
        if (!is_array($row)) {
            continue;
        }
        $mm = (float)($row['rainfall_mm'] ?? 0);
        if ($mm > $maxRain) {
            $maxRain = $mm;
        }
        $sumRain += $mm;
        $countRain++;
        $allRecords[] = $row;
    }

    $avgRain = $countRain > 0 ? round($sumRain / $countRain, 2) : 0.0;
    $band = rainfall_intensity_band($maxRain);

    $grid[] = [
        'district'    => $district,
        'label'       => $resolved['label'],
        'lat'         => $resolved['lat'],
        'lng'         => $resolved['lng'],
        'source'      => $source,
        'stale'       => $stale,
        'stations'    => $countRain,
        'avg_rain_mm' => $avgRain,
        'max_rain_mm' => round($maxRain, 2),
        'intensity'   => $band,
    ];
}

$quality = function_exists('flood_intel_evaluate_quality')
    ? flood_intel_evaluate_quality($allRecords, 'mixed', false, 0)
    : null;

echo json_encode([
    'ok'           => true,
    'generated_at' => gmdate('c'),
    'legend'       => [
        rainfall_intensity_band(0),
        rainfall_intensity_band(5),
        rainfall_intensity_band(15),
        rainfall_intensity_band(35),
        rainfall_intensity_band(65),
    ],
    'grid'         => $grid,
    'data_quality' => $quality,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
