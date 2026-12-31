<?php
/**
 * Live Malaysia High-Resolution Wind Field, Rain Cells & Ocean API
 * External APIs (No API key required):
 *   1. Open-Meteo Seamless Atmospheric Model (24-node Malaysia + South China Sea Wind/Gust/Rain Grid)
 *   2. Open-Meteo Marine / Ocean API (wave_height, wave_direction, wave_period, sea_surface_temperature)
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/flood_intel.php';

function compass_dir(float $deg): string
{
    $dirs = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];
    $norm = ((((int)round($deg)) % 360) + 360) % 360;
    return $dirs[(int)round($norm / 45) % 8];
}

function fetch_marine_point(float $lat, float $lng): array
{
    $url = sprintf(
        'https://marine-api.open-meteo.com/v1/marine?latitude=%s&longitude=%s&current=wave_height,wave_direction,wave_period,sea_surface_temperature&timezone=Asia%%2FKuala_Lumpur',
        rawurlencode((string)$lat),
        rawurlencode((string)$lng)
    );
    $res = http_get_raw($url, 5);
    if (!$res['ok']) return ['ok' => false];
    $data = json_decode($res['body'], true);
    $c = $data['current'] ?? null;
    if (!is_array($c) || ($c['wave_height'] ?? null) === null) {
        return ['ok' => false];
    }
    $dir = (float)($c['wave_direction'] ?? 0);
    return [
        'ok'            => true,
        'wave_height_m' => round((float)$c['wave_height'], 2),
        'wave_period_s' => round((float)($c['wave_period'] ?? 0), 1),
        'wave_dir_deg'  => round($dir),
        'wave_compass'  => compass_dir($dir),
        'sea_temp_c'    => isset($c['sea_surface_temperature']) && $c['sea_surface_temperature'] !== null ? round((float)$c['sea_surface_temperature'], 1) : null,
    ];
}

function fetch_malaysia_atmosphere(): array
{
    // 24-point meteorological grid covering Peninsular Malaysia, Strait of Malacca, South China Sea, Sarawak & Sabah
    $gridStations = [
        // Peninsular North & West
        ['name' => 'Alor Setar',       'lat' => 6.12, 'lng' => 100.37],
        ['name' => 'Penang',           'lat' => 5.41, 'lng' => 100.33],
        ['name' => 'Ipoh',             'lat' => 4.60, 'lng' => 101.09],
        ['name' => 'Kuala Lumpur',     'lat' => 3.14, 'lng' => 101.69],
        ['name' => 'Melaka',           'lat' => 2.19, 'lng' => 102.25],
        ['name' => 'Johor Bahru',      'lat' => 1.49, 'lng' => 103.74],
        // Peninsular East Coast (Monsoon Belt)
        ['name' => 'Kota Bharu',       'lat' => 6.12, 'lng' => 102.24],
        ['name' => 'Kuala Terengganu', 'lat' => 5.33, 'lng' => 103.14],
        ['name' => 'Kemaman',          'lat' => 4.23, 'lng' => 103.42],
        ['name' => 'Kuantan',          'lat' => 3.81, 'lng' => 103.33],
        ['name' => 'Temerloh',         'lat' => 3.45, 'lng' => 102.42],
        ['name' => 'Pekan',            'lat' => 3.49, 'lng' => 103.39],
        ['name' => 'Mersing',          'lat' => 2.43, 'lng' => 103.84],
        // Surrounding Seas (used ONLY for smooth offshore wind curvature — excluded from land rain count!)
        ['name' => 'Malacca Strait',   'lat' => 3.60, 'lng' => 100.20, 'sea' => true],
        ['name' => 'SCS North',        'lat' => 6.40, 'lng' => 105.50, 'sea' => true],
        ['name' => 'SCS Central',      'lat' => 4.40, 'lng' => 106.40, 'sea' => true],
        ['name' => 'SCS South',        'lat' => 2.30, 'lng' => 106.80, 'sea' => true],
        ['name' => 'SCS Borneo West',  'lat' => 4.20, 'lng' => 111.00, 'sea' => true],
        // Sarawak & Sabah
        ['name' => 'Kuching',          'lat' => 1.55, 'lng' => 110.35],
        ['name' => 'Sibu',             'lat' => 2.29, 'lng' => 111.83],
        ['name' => 'Bintulu',          'lat' => 3.17, 'lng' => 113.04],
        ['name' => 'Miri',             'lat' => 4.40, 'lng' => 113.99],
        ['name' => 'Kota Kinabalu',    'lat' => 5.98, 'lng' => 116.07],
        ['name' => 'Sandakan',         'lat' => 5.84, 'lng' => 118.11],
    ];

    $lats = implode(',', array_column($gridStations, 'lat'));
    $lngs = implode(',', array_column($gridStations, 'lng'));

    $windUrl = "https://api.open-meteo.com/v1/forecast?latitude={$lats}&longitude={$lngs}&current=wind_speed_10m,wind_direction_10m,wind_gusts_10m,cloud_cover,precipitation,rain,showers,weather_code&timezone=Asia%2FKuala_Lumpur";
    $wRes = http_get_raw($windUrl, 7);

    $windVectors = [];
    $rainCells   = [];
    $landCount   = 0;
    if ($wRes['ok']) {
        $decoded = json_decode($wRes['body'], true);
        if (is_array($decoded)) {
            foreach ($gridStations as $i => $st) {
                $row = $decoded[$i]['current'] ?? null;
                if (!$row) continue;
                $isSea = !empty($st['sea']);
                if (!$isSea) $landCount++;
                $spd   = round((float)($row['wind_speed_10m'] ?? 8), 1);
                $gust  = round((float)($row['wind_gusts_10m'] ?? $spd), 1);
                $deg   = round((float)($row['wind_direction_10m'] ?? 45));
                $wCode = (int)($row['weather_code'] ?? 0);
                $prec  = max(
                    (float)($row['precipitation'] ?? 0),
                    (float)($row['rain'] ?? 0) + (float)($row['showers'] ?? 0)
                );
                $isRaining = ($prec > 0 || $wCode >= 51);

                $windVectors[] = [
                    'name'       => $st['name'],
                    'lat'        => $st['lat'],
                    'lng'        => $st['lng'],
                    'sea'        => $isSea,
                    'speed_kmh'  => $spd,
                    'gust_kmh'   => $gust,
                    'dir_deg'    => $deg,
                    'compass'    => compass_dir($deg),
                    'cloud_pct'  => (int)($row['cloud_cover'] ?? 50),
                    'rain_mm'    => ($prec > 0 && $prec < 0.1) ? round($prec, 2) : round($prec, 1),
                ];

                // ONLY include real Malaysian land towns in rain_cells (never middle of the sea!)
                if ($isRaining && !$isSea) {
                    $intensity = $wCode >= 95 ? 1.0
                        : ($wCode >= 63 || $prec >= 2.5 ? 0.85
                        : ($prec >= 0.4 || $wCode >= 61 ? 0.60 : 0.38));

                    $rainCells[] = [
                        'name'         => $st['name'],
                        'lat'          => $st['lat'],
                        'lng'          => $st['lng'],
                        'rain_mm'      => ($prec > 0 && $prec < 0.1) ? round($prec, 2) : round($prec, 1),
                        'weather_code' => $wCode,
                        'intensity'    => $intensity,
                    ];
                }
            }
        }
    }

    // Key Malaysian sea zones (South China Sea East Coast, Strait of Malacca, Sarawak Coast)
    $seaZones = [
        ['name' => 'Pahang Sea (Kuantan)',      'lat' => 3.82, 'lng' => 103.65],
        ['name' => 'Kelantan / Terengganu Sea', 'lat' => 5.60, 'lng' => 103.40],
        ['name' => 'Strait of Malacca',         'lat' => 3.50, 'lng' => 100.60],
        ['name' => 'Sarawak Sea',               'lat' => 2.20, 'lng' => 110.50],
    ];
    $mLats = implode(',', array_column($seaZones, 'lat'));
    $mLngs = implode(',', array_column($seaZones, 'lng'));
    $mUrl = "https://marine-api.open-meteo.com/v1/marine?latitude={$mLats}&longitude={$mLngs}&current=wave_height,wave_direction,wave_period,sea_surface_temperature&timezone=Asia%2FKuala_Lumpur";
    $mRes = http_get_raw($mUrl, 6);

    $oceanZones = [];
    if ($mRes['ok']) {
        $mDecoded = json_decode($mRes['body'], true);
        if (is_array($mDecoded)) {
            foreach ($seaZones as $i => $sz) {
                $c = $mDecoded[$i]['current'] ?? null;
                if (!$c || ($c['wave_height'] ?? null) === null) continue;
                $deg = (float)($c['wave_direction'] ?? 0);
                $oceanZones[] = [
                    'name'          => $sz['name'],
                    'lat'           => $sz['lat'],
                    'lng'           => $sz['lng'],
                    'wave_height_m' => round((float)$c['wave_height'], 2),
                    'wave_period_s' => round((float)($c['wave_period'] ?? 0), 1),
                    'wave_compass'  => compass_dir($deg),
                    'sea_temp_c'    => isset($c['sea_surface_temperature']) && $c['sea_surface_temperature'] !== null ? round((float)$c['sea_surface_temperature'], 1) : null,
                ];
            }
        }
    }

    $hasData = !empty($windVectors) || !empty($oceanZones);
    return [
        'ok'                 => $hasData,
        'error'              => $hasData ? '' : 'Atmospheric telemetry API temporarily unavailable.',
        'model'              => 'Open-Meteo ECMWF/GFS High-Res Grid',
        'land_station_count' => $landCount > 0 ? $landCount : 19,
        'wind_vectors'       => $windVectors,
        'rain_cells'         => $rainCells,
        'ocean_zones'        => $oceanZones,
    ];
}

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'atmosphere.php') {
    echo json_encode(fetch_malaysia_atmosphere(), JSON_UNESCAPED_SLASHES);
}
