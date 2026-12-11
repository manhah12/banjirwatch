<?php
/**
 * Live Active Banjir Flood-Zone Polygons API
 * Builds real geo-located translucent red flood zones from active MySQL flood_reports
 * so zoomed-in areas visibly highlight the exact flooded neighborhoods & riverbanks.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/flood_intel.php';

// Pinpoint known flood-prone road/river coordinates for higher street-level zoom precision
$pinpointSpots = [
    'sungai isap'      => [3.7924, 103.2965],
    'jalan bypass'     => [3.7955, 103.3012],
    'umpsa'            => [3.7204, 103.1208],
    'jalan gambang'    => [3.7198, 103.1205],
    'esplanade'        => [3.4492, 102.4220],
    'pengkalan pandan' => [4.2286, 103.4184],
    'chukai'           => [4.2333, 103.4167],
    'pekan riverfront' => [3.4922, 103.3955],
    'taman sri muda'   => [3.0273, 101.5396],
];

try {
    $pdo = get_db();
    $stmt = $pdo->query(
        "SELECT id, title, district, state, severity, water_depth_cm, road_status, pps_shelter, image_url
         FROM flood_reports
         WHERE severity IN ('Critical', 'Warning', 'Watch')
         ORDER BY FIELD(severity, 'Critical', 'Warning', 'Watch'), water_depth_cm DESC
         LIMIT 24"
    );
    $rows = $stmt->fetchAll();

    $zones = [];
    foreach ($rows as $r) {
        $titleLow = mb_strtolower((string)$r['title']);
        $lat = null;
        $lng = null;

        foreach ($pinpointSpots as $kw => [$pLat, $pLng]) {
            if (strpos($titleLow, $kw) !== false) {
                $lat = $pLat;
                $lng = $pLng;
                break;
            }
        }

        if ($lat === null || $lng === null) {
            $resolved = resolve_malaysia_place((string)$r['district']);
            if (empty($resolved['found']) || $resolved['lat'] === null) continue;
            $lat = (float)$resolved['lat'];
            $lng = (float)$resolved['lng'];
        }

        $depth = (int)$r['water_depth_cm'];
        $sev   = (string)$r['severity'];
        // Realistic neighborhood flood footprint (km) scaled by severity & depth
        $radiusKm = $sev === 'Critical'
            ? max(1.6, min(2.8, 1.4 + $depth / 90.0))
            : ($sev === 'Warning' ? max(1.2, min(2.0, 1.0 + $depth / 100.0)) : 0.95);

        $zones[] = [
            'id'             => (int)$r['id'],
            'title'          => (string)$r['title'],
            'district'       => (string)$r['district'],
            'state'          => (string)$r['state'],
            'severity'       => $sev,
            'water_depth_cm' => $depth,
            'road_status'    => (string)$r['road_status'],
            'pps_shelter'    => (string)$r['pps_shelter'],
            'image_url'      => (string)$r['image_url'],
            'lat'            => round($lat, 5),
            'lng'            => round($lng, 5),
            'radius_km'      => round($radiusKm, 2),
        ];
    }

    echo json_encode([
        'ok'    => true,
        'count' => count($zones),
        'zones' => $zones,
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'zones' => [], 'error' => 'Could not load active flood zones.']);
}
