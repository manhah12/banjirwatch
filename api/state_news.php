<?php
/**
 * Live Negeri (Malaysian State) Banjir News API
 * Returns fresh Google News Malaysia banjir headlines strictly for the specific Malaysian negeri
 * the user is currently zoomed into on the map, with 5-minute server-side caching per negeri.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/flood_intel.php';

$rawState = trim((string)($_GET['state'] ?? ''));
if ($rawState === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Missing Malaysian state (negeri) parameter.', 'articles' => []]);
    exit;
}

// Canonicalize GeoJSON / common Malaysian negeri names
$canonicalMap = [
    'malacca'                        => 'Melaka',
    'melaka'                         => 'Melaka',
    'pulau pinang'                   => 'Penang',
    'penang'                         => 'Penang',
    'wilayah persekutuan kuala lumpur' => 'Kuala Lumpur',
    'kuala lumpur'                   => 'Kuala Lumpur',
    'wilayah persekutuan putrajaya'  => 'Putrajaya',
    'putrajaya'                      => 'Putrajaya',
    'wilayah persekutuan labuan'     => 'Labuan',
    'labuan'                         => 'Labuan',
    'trengganu'                      => 'Terengganu',
    'terengganu'                     => 'Terengganu',
    'pahang'                         => 'Pahang',
    'kelantan'                       => 'Kelantan',
    'johor'                          => 'Johor',
    'selangor'                       => 'Selangor',
    'perak'                          => 'Perak',
    'kedah'                          => 'Kedah',
    'perlis'                         => 'Perlis',
    'negeri sembilan'                => 'Negeri Sembilan',
    'sabah'                          => 'Sabah',
    'sarawak'                        => 'Sarawak',
];

$low = mb_strtolower($rawState);
if (!isset($canonicalMap[$low])) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Not a recognized Malaysian negeri.', 'articles' => []]);
    exit;
}

$negeri = $canonicalMap[$low];
$slug = preg_replace('/[^a-z0-9]+/', '_', strtolower($negeri));
$cacheFile = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . "banjirwatch_negeri_news_{$slug}_v1.json";

if (is_file($cacheFile) && (time() - filemtime($cacheFile)) < 300) {
    $cached = @file_get_contents($cacheFile);
    if (is_string($cached) && $cached !== '') {
        echo $cached;
        exit;
    }
}

$queryTerm = match ($negeri) {
    'Penang' => 'Pulau Pinang OR Penang',
    'Melaka' => 'Melaka',
    default  => $negeri,
};

$news = fetch_banjir_news($queryTerm);
$articles = $news['articles'] ?? [];

// Fallback: pull state ground report thumbnail if available, else curated flood/weather image
$thumb = '';
try {
    $pdo = get_db();
    $stmt = $pdo->prepare("SELECT image_url FROM flood_reports WHERE LOWER(state) = LOWER(?) AND image_url <> '' ORDER BY FIELD(severity,'Critical','Warning','Watch','Cleared'), created_at DESC LIMIT 1");
    $stmt->execute([$negeri]);
    $row = $stmt->fetch();
    if ($row && !empty($row['image_url'])) {
        $thumb = (string)$row['image_url'];
    }
} catch (Throwable $e) {
}

if ($thumb === '') {
    $fallbackPhotos = [
        'https://images.unsplash.com/photo-1642473479959-ee612e94f13e?auto=format&fit=crop&w=320&q=80',
        'https://images.unsplash.com/photo-1664848191103-84147f4e3f88?auto=format&fit=crop&w=320&q=80',
        'https://images.unsplash.com/photo-1503899036084-c55cdd92da26?auto=format&fit=crop&w=320&q=80',
        'https://images.unsplash.com/photo-1633376235689-59a1b2c57249?auto=format&fit=crop&w=320&q=80',
    ];
    $thumb = $fallbackPhotos[abs(crc32($negeri)) % count($fallbackPhotos)];
}

$payload = json_encode([
    'ok'       => true,
    'state'    => $negeri,
    'count'    => count($articles),
    'thumb'    => $thumb,
    'articles' => $articles,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

if (!empty($articles)) {
    @file_put_contents($cacheFile, $payload);
}

echo $payload;
