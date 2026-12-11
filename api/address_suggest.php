<?php
/**
 * High-Accuracy Malaysian Street & Address Autocomplete + Resolver API
 * Combines (all free & keyless, strictly locked to Malaysia):
 *   1. Direct Coordinate / Google Maps URL parser (paste any Google Maps link or lat,lng!)
 *   2. Esri ArcGIS World Geocoding Service (HERE/TomTom commercial Malaysian road + postcode data)
 *   3. Photon by Komoot (OpenStreetMap search-as-you-type with Malaysian No./Lot prefix normalization)
 *   4. Built-in Malaysia Gazetteer (campuses, abbreviations, major districts)
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/flood_intel.php';

// Mode A: Resolve an Esri ArcGIS suggestion magicKey to exact score=100 street coordinates
$resolveKey = trim((string)($_GET['resolve_key'] ?? ''));
$resolveTxt = trim((string)($_GET['text'] ?? ''));
if ($resolveKey !== '' && $resolveTxt !== '') {
    $url = 'https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/findAddressCandidates?f=json'
         . '&SingleLine=' . rawurlencode($resolveTxt)
         . '&magicKey=' . rawurlencode($resolveKey)
         . '&countryCode=MYS&maxLocations=1&outFields=Match_addr,StAddr,City,Region,Postal';
    $res = http_get_raw($url, 5);
    if ($res['ok']) {
        $d = json_decode($res['body'], true);
        $cand = $d['candidates'][0] ?? null;
        if (is_array($cand) && isset($cand['location']['y'], $cand['location']['x'])) {
            $lat = round((float)$cand['location']['y'], 6);
            $lng = round((float)$cand['location']['x'], 6);
            if (is_malaysia_bounds($lat, $lng)) {
                $attr = $cand['attributes'] ?? [];
                $addr = trim((string)($cand['address'] ?? $resolveTxt));
                $parts = array_map('trim', explode(',', $addr));
                $title = $parts[0] ?: $addr;
                $sub   = count($parts) > 1 ? implode(', ', array_slice($parts, 1)) : trim((string)($attr['Region'] ?? 'Malaysia'));
                echo json_encode([
                    'ok'       => true,
                    'title'    => $title,
                    'subtitle' => $sub,
                    'state'    => trim((string)($attr['Region'] ?? '')),
                    'lat'      => $lat,
                    'lng'      => $lng,
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                exit;
            }
        }
    }
    echo json_encode(['ok' => false, 'error' => 'Could not resolve selected address coordinates.']);
    exit;
}

// Mode B: Instant Malaysian Street / Address Suggestions
$rawQ = trim(preg_replace('/\s+/', ' ', (string)($_GET['q'] ?? '')));
if (mb_strlen($rawQ) < 2 || mb_strlen($rawQ) > 220) {
    echo json_encode(['ok' => true, 'suggestions' => []]);
    exit;
}

$suggestions = [];
$seen = [];

$addSuggestion = static function (string $title, string $subtitle, ?float $lat, ?float $lng, string $magicKey = '', string $fullText = '') use (&$suggestions, &$seen): void {
    if ($lat !== null && $lng !== null && !is_malaysia_bounds($lat, $lng)) return;
    $title = trim($title);
    if ($title === '') return;
    $subtitle = trim(preg_replace('/,?\s*(MYS|Malaysia)$/i', '', trim($subtitle)));
    if ($subtitle === '') $subtitle = 'Malaysia';
    $key = mb_strtolower($title . '|' . $subtitle);
    if (isset($seen[$key])) return;
    $seen[$key] = true;
    $suggestions[] = [
        'title'     => $title,
        'subtitle'  => $subtitle,
        'lat'       => $lat !== null ? round($lat, 6) : null,
        'lng'       => $lng !== null ? round($lng, 6) : null,
        'magic_key' => $magicKey,
        'full_text' => $fullText !== '' ? $fullText : ($title . ', ' . $subtitle),
    ];
};

// 0. Direct Google Maps URL or raw "lat, lng" paste support!
if (preg_match('/@?(-?\d+\.\d{3,})\s*,\s*(-?\d+\.\d{3,})/', $rawQ, $m)) {
    $pLat = (float)$m[1];
    $pLng = (float)$m[2];
    if (is_malaysia_bounds($pLat, $pLng)) {
        $addSuggestion(
            sprintf('Exact Pin (%.5f°N, %.5f°E)', $pLat, $pLng),
            'Pasted Google Maps / GPS Coordinates, Malaysia',
            $pLat,
            $pLng
        );
        echo json_encode(['ok' => true, 'query' => $rawQ, 'suggestions' => $suggestions], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
}

// Strip Malaysian house/lot/unit prefixes (e.g. "no 9 lorong bkp 17 kuantan" -> "lorong bkp 17 kuantan")
// so OSM/ArcGIS match the exact street instead of jumping to a random road with number "9"!
$cleanStreet = trim(preg_replace('/^(no\.?\s*\d+[a-z]?|lot\s*\d+[a-z]?|pt\s*\d+|unit\s*[\w\-]+|blok\s*\w+)\s*,?\s*/iu', '', $rawQ));
if ($cleanStreet === '') $cleanStreet = $rawQ;

// Also compute parent street without specific lorong number (e.g. "lorong bkp 17 kuantan" -> "lorong bkp kuantan")
$parentStreet = trim(preg_replace('/\b(lorong|jln|jalan|persiaran|lebuh|taman)\s+([a-z\s]{2,25}?)\s+\d+[a-z]?(?:\/\d+)?\b/iu', '$1 $2', $cleanStreet));

// 1. Instant prefix match from Malaysia Gazetteer (UMPSA, KL, JB, KK, Kuantan, etc.)
$qLow = mb_strtolower($cleanStreet);
foreach (malaysia_gazetteer() as $k => [$gName, $gState, $gLat, $gLng, $gPps]) {
    if (count($suggestions) >= 2) break;
    if (str_starts_with($k, $qLow) || str_starts_with(mb_strtolower($gName), $qLow)) {
        $addSuggestion($gName, $gState, $gLat, $gLng);
    }
}

// 2. Esri ArcGIS World Geocoder Suggest (commercial HERE/TomTom Malaysian road + postcode coverage!)
$arcQueries = array_values(array_unique(array_filter([$cleanStreet, $rawQ !== $cleanStreet ? $rawQ : '', $parentStreet !== $cleanStreet ? $parentStreet : ''])));
foreach ($arcQueries as $aq) {
    if (count($suggestions) >= 5) break;
    $arcUrl = 'https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/suggest?f=json'
            . '&text=' . rawurlencode($aq)
            . '&countryCode=MYS&maxSuggestions=6';
    $arcRes = http_get_raw($arcUrl, 4);
    if (!$arcRes['ok']) continue;
    $arcData = json_decode($arcRes['body'], true);
    if (empty($arcData['suggestions']) || !is_array($arcData['suggestions'])) continue;

    foreach ($arcData['suggestions'] as $sg) {
        if (count($suggestions) >= 5) break;
        if (!empty($sg['isCollection'])) continue;
        $txt = trim((string)($sg['text'] ?? ''));
        $mk  = trim((string)($sg['magicKey'] ?? ''));
        if ($txt === '' || $mk === '') continue;

        $parts = array_map('trim', explode(',', $txt));
        $title = $parts[0] ?: $txt;
        $sub   = count($parts) > 1 ? implode(', ', array_slice($parts, 1)) : 'Malaysia';
        $addSuggestion($title, $sub, null, null, $mk, $txt);
    }
}

// 3. Photon (OpenStreetMap street database — catches newer Malaysian housing lorongs not yet in commercial maps!)
$phQueries = array_values(array_unique(array_filter([$cleanStreet, $parentStreet !== $cleanStreet ? $parentStreet : ''])));
foreach ($phQueries as $pq) {
    if (count($suggestions) >= 7) break;
    $phUrl = 'https://photon.komoot.io/api/?q=' . rawurlencode($pq) . '&limit=6&bbox=99.55,0.85,119.35,7.45';
    $phRes = http_get_raw($phUrl, 4);
    if (!$phRes['ok']) continue;
    $phData = json_decode($phRes['body'], true);
    if (empty($phData['features']) || !is_array($phData['features'])) continue;

    foreach ($phData['features'] as $feat) {
        if (count($suggestions) >= 7) break;
        $props  = $feat['properties'] ?? [];
        $coords = $feat['geometry']['coordinates'] ?? null;
        if (!is_array($coords) || count($coords) < 2) continue;

        $cc = strtoupper((string)($props['countrycode'] ?? ''));
        if ($cc !== '' && $cc !== 'MY') continue;
        $osmVal = strtolower((string)($props['osm_value'] ?? ''));
        if (in_array($osmVal, ['sea', 'ocean', 'strait', 'bay', 'reef'], true)) continue;

        $lng  = (float)$coords[0];
        $lat  = (float)$coords[1];
        $name = trim((string)($props['name'] ?? $props['street'] ?? ''));
        if ($name === '') continue;

        $subParts = array_values(array_unique(array_filter([
            trim((string)($props['district'] ?? $props['locality'] ?? '')),
            trim((string)($props['city'] ?? $props['county'] ?? '')),
            trim((string)($props['state'] ?? '')),
        ], static fn(string $v): bool => $v !== '' && strcasecmp($v, $name) !== 0)));

        $addSuggestion($name, !empty($subParts) ? implode(', ', $subParts) : 'Malaysia', $lat, $lng);
    }
}

echo json_encode([
    'ok'          => true,
    'query'       => $rawQ,
    'suggestions' => array_slice($suggestions, 0, 7),
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
