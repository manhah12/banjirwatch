<?php
/**
 * Live Multi-Source Flood Intelligence API
 * Combines:
 *   1. Open-Meteo Geocoding + Live Weather, Wind Gusts & 3-Day Rain Forecast
 *   2. Open-Meteo GloFAS Flood / River Discharge API (flood-api.open-meteo.com)
 *   3. Official Malaysia MetMalaysia Warnings & District Forecast APIs (api.data.gov.my)
 *   4. Live Google News Malaysia Banjir RSS Feed
 *   5. Matching Local Community Flood Reports from MySQL
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/db.php';

function http_get_raw(string $url, int $timeout = 6): array
{
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 4,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT      => 'BanjirWatchMY/1.0 (UMPSA Web Dev Project)',
            CURLOPT_HTTPHEADER     => ['Accept: application/json, application/xml, text/xml, */*'],
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ['ok' => ($raw !== false && $code >= 200 && $code < 300), 'code' => $code, 'body' => (string)$raw];
    }
    $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true, 'user_agent' => 'BanjirWatchMY/1.0']]);
    $raw = @file_get_contents($url, false, $ctx);
    return ['ok' => ($raw !== false), 'code' => $raw !== false ? 200 : 0, 'body' => (string)$raw];
}

function wmo_describe(int $code): array
{
    return match (true) {
        $code === 0                    => ['label' => 'Clear sky', 'heavy' => false],
        in_array($code, [1, 2, 3], true) => ['label' => 'Partly cloudy', 'heavy' => false],
        in_array($code, [45, 48], true)  => ['label' => 'Misty / foggy', 'heavy' => false],
        in_array($code, [51, 53, 55, 61, 80], true) => ['label' => 'Light rain', 'heavy' => false],
        in_array($code, [63, 65, 81, 82], true)     => ['label' => 'Heavy rain', 'heavy' => true],
        in_array($code, [95, 96, 99], true)         => ['label' => 'Thunderstorm', 'heavy' => true],
        default                        => ['label' => 'Cloudy', 'heavy' => false],
    };
}

function is_malaysia_bounds(float $lat, float $lng): bool
{
    // Peninsular Malaysia + Sabah + Sarawak + Labuan land bounding envelopes
    $inPeninsular = ($lat >= 1.15 && $lat <= 6.80 && $lng >= 99.55 && $lng <= 104.55);
    $inBorneoMY   = ($lat >= 0.85 && $lat <= 7.45 && $lng >= 109.50 && $lng <= 119.35);
    return $inPeninsular || $inBorneoMY;
}

function malaysia_gazetteer(): array
{
    return [
        // Monitored Pahang / East Coast + Popular Malaysian Cities, States & Flood Hotspots
        'kuantan'           => ['Kuantan', 'Pahang', 3.8077, 103.3260, 'Dewan Sukpa & SK Sungai Isap'],
        'sungai isap'       => ['Sungai Isap, Kuantan', 'Pahang', 3.7924, 103.2965, 'SK Sungai Isap & Dewan Sukpa'],
        'gambang'           => ['Gambang', 'Pahang', 3.7198, 103.1205, 'Dewan UMPSA Gambang'],
        'umpsa'             => ['UMPSA Gambang', 'Pahang', 3.7204, 103.1208, 'Dewan UMPSA Gambang'],
        'ump'               => ['UMPSA Gambang', 'Pahang', 3.7204, 103.1208, 'Dewan UMPSA Gambang'],
        'umpsa pekan'       => ['UMPSA Pekan', 'Pahang', 3.5437, 103.4289, 'Dewan UMPSA Pekan'],
        'pekan'             => ['Pekan', 'Pahang', 3.4836, 103.3996, 'Dewan Konvensyen Sultan Hj Ahmad Shah'],
        'temerloh'          => ['Temerloh', 'Pahang', 3.4506, 102.4176, 'Dewan Tun Razak Temerloh'],
        'bentong'           => ['Bentong', 'Pahang', 3.5223, 101.9086, 'Dewan Jubli Perak Bentong'],
        'raub'              => ['Raub', 'Pahang', 3.7899, 101.8570, 'Dewan Jubli Perak Raub'],
        'jerantut'          => ['Jerantut', 'Pahang', 3.9360, 102.3626, 'Dewan Majlis Daerah Jerantut'],
        'maran'             => ['Maran', 'Pahang', 3.5844, 102.7753, 'Dewan Arena Tengku Muda Pahang'],
        'rompin'            => ['Rompin', 'Pahang', 2.8124, 103.4875, 'Dewan Jubli Perak Kuala Rompin'],
        'lipis'             => ['Kuala Lipis', 'Pahang', 4.1842, 102.0468, 'Dewan Jubli Perak Kuala Lipis'],
        'kuala lipis'       => ['Kuala Lipis', 'Pahang', 4.1842, 102.0468, 'Dewan Jubli Perak Kuala Lipis'],
        'bera'              => ['Bera', 'Pahang', 3.2667, 102.4667, 'Dewan Konvensyen Bera'],
        'cameron highlands' => ['Cameron Highlands', 'Pahang', 4.4721, 101.3801, 'Dewan Puncak Arabella Tanah Rata'],
        'pahang'            => ['Kuantan', 'Pahang', 3.8077, 103.3260, 'Dewan Sukpa Kuantan'],
        // Terengganu
        'kemaman'           => ['Kemaman', 'Terengganu', 4.2333, 103.4167, 'Dewan Berlian MPK Chukai'],
        'chukai'            => ['Chukai, Kemaman', 'Terengganu', 4.2333, 103.4167, 'Dewan Berlian MPK Chukai'],
        'kuala terengganu'  => ['Kuala Terengganu', 'Terengganu', 5.3302, 103.1408, 'Stadium Negeri Kuala Terengganu'],
        'terengganu'        => ['Kuala Terengganu', 'Terengganu', 5.3302, 103.1408, 'Stadium Negeri Kuala Terengganu'],
        'dungun'            => ['Dungun', 'Terengganu', 4.7632, 103.4167, 'Dewan Merdeka Dungun'],
        'besut'             => ['Besut', 'Terengganu', 5.8325, 102.5567, 'Dewan Gong Kemuntong Besut'],
        'marang'            => ['Marang', 'Terengganu', 5.2056, 103.2059, 'Dewan Majlis Daerah Marang'],
        'hulu terengganu'   => ['Hulu Terengganu', 'Terengganu', 5.0725, 103.0124, 'Dewan Kuala Berang'],
        'setiu'             => ['Setiu', 'Terengganu', 5.5333, 102.7333, 'Dewan Bandar Permaisuri'],
        // Kelantan
        'kota bharu'        => ['Kota Bharu', 'Kelantan', 6.1254, 102.2381, 'SK Tapang & Dewan Jubli Perak'],
        'kelantan'          => ['Kota Bharu', 'Kelantan', 6.1254, 102.2381, 'SK Tapang & Dewan Jubli Perak'],
        'pasir mas'         => ['Pasir Mas', 'Kelantan', 6.0493, 102.1399, 'SK Sri Kiambang Pasir Mas'],
        'rantau panjang'    => ['Rantau Panjang', 'Kelantan', 6.0176, 101.9766, 'SK Gual Tinggi Rantau Panjang'],
        'tumpat'            => ['Tumpat', 'Kelantan', 6.1978, 102.1710, 'SK Pengkalan Kubor'],
        'kuala krai'        => ['Kuala Krai', 'Kelantan', 5.5311, 102.1995, 'SK Sultan Yahya Petra Kuala Krai'],
        'gua musang'        => ['Gua Musang', 'Kelantan', 4.8844, 101.9686, 'Dewan Sivik Gua Musang'],
        'machang'           => ['Machang', 'Kelantan', 5.7679, 102.2154, 'SMK Hamzah Machang'],
        'tanah merah'       => ['Tanah Merah', 'Kelantan', 5.8087, 102.1471, 'SK Sri Suria Tanah Merah'],
        'pasir puteh'       => ['Pasir Puteh', 'Kelantan', 5.8362, 102.4077, 'SK Kamil Pasir Puteh'],
        'bachok'            => ['Bachok', 'Kelantan', 6.0475, 102.3944, 'SMK Badak Bachok'],
        // Klang Valley / Selangor / KL / Putrajaya
        'kuala lumpur'      => ['Kuala Lumpur', 'W.P. Kuala Lumpur', 3.1390, 101.6869, 'Dewan Komuniti DBKL'],
        'kl'                => ['Kuala Lumpur', 'W.P. Kuala Lumpur', 3.1390, 101.6869, 'Dewan Komuniti DBKL'],
        'shah alam'         => ['Shah Alam', 'Selangor', 3.0738, 101.5183, 'Dewan MBSA Taman Sri Muda'],
        'taman sri muda'    => ['Taman Sri Muda, Shah Alam', 'Selangor', 3.0273, 101.5396, 'Dewan MBSA Taman Sri Muda'],
        'sri muda'          => ['Taman Sri Muda, Shah Alam', 'Selangor', 3.0273, 101.5396, 'Dewan MBSA Taman Sri Muda'],
        'selangor'          => ['Shah Alam', 'Selangor', 3.0738, 101.5183, 'Dewan MBSA Shah Alam'],
        'klang'             => ['Klang', 'Selangor', 3.0449, 101.4456, 'Dewan Hamzah MPK Klang'],
        'petaling jaya'     => ['Petaling Jaya', 'Selangor', 3.1073, 101.6067, 'Dewan Sivik MBPJ'],
        'pj'                => ['Petaling Jaya', 'Selangor', 3.1073, 101.6067, 'Dewan Sivik MBPJ'],
        'subang jaya'       => ['Subang Jaya', 'Selangor', 3.0565, 101.5851, 'Dewan MBSJ Subang Jaya'],
        'subang'            => ['Subang Jaya', 'Selangor', 3.0565, 101.5851, 'Dewan MBSJ Subang Jaya'],
        'puchong'           => ['Puchong', 'Selangor', 3.0327, 101.6188, 'Dewan Serbaguna MBSJ Puchong'],
        'kajang'            => ['Kajang', 'Selangor', 2.9935, 101.7874, 'Stadium Kajang / Dewan MPKj'],
        'bangi'             => ['Bangi', 'Selangor', 2.9571, 101.7556, 'Dewan Kompleks PKNS Bangi'],
        'ampang'            => ['Ampang', 'Selangor', 3.1490, 101.7625, 'Dewan MPAJ Ampang'],
        'gombak'            => ['Gombak', 'Selangor', 3.2535, 101.6533, 'Dewan Beringin MPS Gombak'],
        'sepang'            => ['Sepang', 'Selangor', 2.6914, 101.7505, 'Dewan Orang Ramai Salak Tinggi'],
        'cyberjaya'         => ['Cyberjaya', 'Selangor', 2.9213, 101.6559, 'Dewan Komuniti Cyberjaya'],
        'putrajaya'         => ['Putrajaya', 'W.P. Putrajaya', 2.9264, 101.6964, 'Dewan Seri Siantan PPj'],
        'rawang'            => ['Rawang', 'Selangor', 3.3213, 101.5767, 'Dewan Komuniti Rawang'],
        'kuala selangor'    => ['Kuala Selangor', 'Selangor', 3.3402, 101.2498, 'Stadium Tertutup Kuala Selangor'],
        // Southern (Negeri Sembilan, Melaka, Johor)
        'seremban'          => ['Seremban', 'Negeri Sembilan', 2.7297, 101.9381, 'Dewan MPS Seremban'],
        'negeri sembilan'   => ['Seremban', 'Negeri Sembilan', 2.7297, 101.9381, 'Dewan MPS Seremban'],
        'port dickson'      => ['Port Dickson', 'Negeri Sembilan', 2.5225, 101.7963, 'Dewan MPPD Port Dickson'],
        'melaka'            => ['Melaka', 'Melaka', 2.1896, 102.2501, 'Dewan Tun Ali Bukit Katil'],
        'malacca'           => ['Melaka', 'Melaka', 2.1896, 102.2501, 'Dewan Tun Ali Bukit Katil'],
        'johor bahru'       => ['Johor Bahru', 'Johor', 1.4927, 103.7414, 'Dewan Raya Skudai / MBJB'],
        'jb'                => ['Johor Bahru', 'Johor', 1.4927, 103.7414, 'Dewan Raya Skudai / MBJB'],
        'johor'             => ['Johor Bahru', 'Johor', 1.4927, 103.7414, 'Dewan Raya MBJB'],
        'muar'              => ['Muar', 'Johor', 2.0442, 102.5689, 'Dewan Jubli Intan Muar'],
        'batu pahat'        => ['Batu Pahat', 'Johor', 1.8548, 102.9325, 'Dewan Jubli Intan Batu Pahat'],
        'segamat'           => ['Segamat', 'Johor', 2.5148, 102.8158, 'Dewan Serbaguna Segamat'],
        'kluang'            => ['Kluang', 'Johor', 2.0301, 103.3185, 'Dewan Tunku Ibrahim Ismail Kluang'],
        'mersing'           => ['Mersing', 'Johor', 2.4312, 103.8405, 'Dewan Jubli Intan Mersing'],
        'kota tinggi'       => ['Kota Tinggi', 'Johor', 1.7381, 103.8999, 'Dewan Jubli Intan Kota Tinggi'],
        'kulai'             => ['Kulai', 'Johor', 1.6561, 103.6032, 'Dewan Raya Putra Kulai'],
        'pontian'           => ['Pontian', 'Johor', 1.4866, 103.3896, 'Dewan Jubli Intan Pontian'],
        // Northern (Perak, Penang, Kedah, Perlis)
        'ipoh'              => ['Ipoh', 'Perak', 4.5975, 101.0901, 'Stadium Indera Mulia Ipoh'],
        'perak'             => ['Ipoh', 'Perak', 4.5975, 101.0901, 'Stadium Indera Mulia Ipoh'],
        'taiping'           => ['Taiping', 'Perak', 4.8500, 100.7333, 'Dewan Perbandaran Taiping'],
        'teluk intan'       => ['Teluk Intan', 'Perak', 4.0224, 101.0213, 'Dewan Bandaran Teluk Intan'],
        'penang'            => ['George Town, Penang', 'Penang', 5.4141, 100.3288, 'Dewan Sri Pinang'],
        'pulau pinang'      => ['George Town, Penang', 'Penang', 5.4141, 100.3288, 'Dewan Sri Pinang'],
        'george town'       => ['George Town, Penang', 'Penang', 5.4141, 100.3288, 'Dewan Sri Pinang'],
        'butterworth'       => ['Butterworth', 'Penang', 5.3991, 100.3638, 'Dewan Dato Haji Ahmad Badawi'],
        'alor setar'        => ['Alor Setar', 'Kedah', 6.1248, 100.3678, 'Stadium Sultan Abdul Halim'],
        'kedah'             => ['Alor Setar', 'Kedah', 6.1248, 100.3678, 'Stadium Sultan Abdul Halim'],
        'sungai petani'     => ['Sungai Petani', 'Kedah', 5.6470, 100.4877, 'Dewan Kenangan MPSP'],
        'kulim'             => ['Kulim', 'Kedah', 5.3649, 100.5618, 'Dewan Bandaran Kulim'],
        'baling'            => ['Baling', 'Kedah', 5.6761, 100.9178, 'Dewan Tun Abdul Razak Baling'],
        'sik'               => ['Sik', 'Kedah', 5.8167, 100.7433, 'Dewan Al-Hana Sik'],
        'langkawi'          => ['Langkawi', 'Kedah', 6.3500, 99.8000, 'Dewan Kompleks Sukan Langkawi'],
        'kangar'            => ['Kangar', 'Perlis', 6.4414, 100.1986, 'Dewan 2020 Kangar'],
        'perlis'            => ['Kangar', 'Perlis', 6.4414, 100.1986, 'Dewan 2020 Kangar'],
        // East Malaysia (Sarawak, Sabah, Labuan)
        'kuching'           => ['Kuching', 'Sarawak', 1.5533, 110.3592, 'Dewan Suarah Kuching'],
        'sarawak'           => ['Kuching', 'Sarawak', 1.5533, 110.3592, 'Dewan Suarah Kuching'],
        'sibu'              => ['Sibu', 'Sarawak', 2.2873, 111.8305, 'Dewan Suarah Sibu'],
        'bintulu'           => ['Bintulu', 'Sarawak', 3.1667, 113.0333, 'Dewan Suarah Bintulu'],
        'miri'              => ['Miri', 'Sarawak', 4.3995, 113.9914, 'Dewan Suarah Miri'],
        'kapit'             => ['Kapit', 'Sarawak', 2.0167, 112.9333, 'Dewan Suarah Kapit'],
        'sri aman'          => ['Sri Aman', 'Sarawak', 1.2376, 111.4621, 'Dewan Suarah Sri Aman'],
        'betong'            => ['Betong', 'Sarawak', 1.4119, 111.5256, 'Dewan Tan Sri Datuk Amar Stephen Kalong Ningkan'],
        'limbang'           => ['Limbang', 'Sarawak', 4.7500, 115.0000, 'Dewan Suarah Limbang'],
        'kota kinabalu'     => ['Kota Kinabalu', 'Sabah', 5.9804, 116.0735, 'Dewan Masyarakat Kota Kinabalu'],
        'kk'                => ['Kota Kinabalu', 'Sabah', 5.9804, 116.0735, 'Dewan Masyarakat Kota Kinabalu'],
        'sabah'             => ['Kota Kinabalu', 'Sabah', 5.9804, 116.0735, 'Dewan Masyarakat Kota Kinabalu'],
        'sandakan'          => ['Sandakan', 'Sabah', 5.8402, 118.1179, 'Dewan Masyarakat Sandakan'],
        'tawau'             => ['Tawau', 'Sabah', 4.2447, 117.8912, 'Dewan Masyarakat Tawau'],
        'lahad datu'        => ['Lahad Datu', 'Sabah', 5.0268, 118.3270, 'Dewan Tun Mustapha Lahad Datu'],
        'beaufort'          => ['Beaufort', 'Sabah', 5.3473, 115.7455, 'Dewan DSP Mohd Dun Banir Beaufort'],
        'keningau'          => ['Keningau', 'Sabah', 5.3378, 116.1602, 'Dewan Masyarakat Keningau'],
        'kudat'             => ['Kudat', 'Sabah', 6.8831, 116.8466, 'Dewan Tun Mustapha Kudat'],
        'labuan'            => ['Labuan', 'W.P. Labuan', 5.2831, 115.2308, 'Dewan Konvensyen Ujana Kewangan'],
    ];
}

function resolve_malaysia_place(string $query): array
{
    $clean = trim(preg_replace('/\s+/', ' ', $query));
    if ($clean === '') {
        $clean = 'Kuantan';
    }

    // Tier 0: Direct Google Maps URL or raw "lat, lng" coordinates pasted by user
    if (preg_match('/@?(-?\d+\.\d{3,})\s*,\s*(-?\d+\.\d{3,})/', $clean, $m)) {
        $pLat = (float)$m[1];
        $pLng = (float)$m[2];
        if (is_malaysia_bounds($pLat, $pLng)) {
            return [
                'found' => true,
                'name'  => sprintf('Pinned Spot (%.4f°N, %.4f°E)', $pLat, $pLng),
                'state' => 'Malaysia',
                'lat'   => round($pLat, 5),
                'lng'   => round($pLng, 5),
                'pps'   => 'Nearest District PPS Shelter',
            ];
        }
    }

    $cleanNoMy = trim(preg_replace('/,?\s*(malaysia|mys)$/i', '', $clean));
    if ($cleanNoMy === '') $cleanNoMy = $clean;
    // Strip leading Malaysian house/lot prefixes ("No 9 Lorong BKP 17" -> "Lorong BKP 17")
    $streetClean = trim(preg_replace('/^(no\.?\s*\d+[a-z]?|lot\s*\d+[a-z]?|pt\s*\d+|unit\s*[\w\-]+|blok\s*\w+)\s*,?\s*/iu', '', $cleanNoMy));
    if ($streetClean === '') $streetClean = $cleanNoMy;
    $lower = mb_strtolower($streetClean);

    // Tier 1: Exact match in comprehensive Malaysia Gazetteer (do NOT let street addresses prematurely match city substring!)
    $gaz = malaysia_gazetteer();
    if (isset($gaz[$lower])) {
        [$n, $st, $lat, $lng, $pps] = $gaz[$lower];
        return ['found' => true, 'name' => $n, 'state' => $st, 'lat' => $lat, 'lng' => $lng, 'pps' => $pps];
    }

    // Tier 1b: If the query looks like a specific street/taman/lorong/jalan/postcode, resolve street-level via ArcGIS + Photon FIRST!
    $isStreetLike = (bool)preg_match('/\b(lorong|jalan|jln|taman|kg|kampung|persiaran|lebuh|bandar|desa|seksyen|section|bkp|\d{5})\b/iu', $streetClean);
    if ($isStreetLike) {
        $arcSugUrl = 'https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/suggest?f=json&text=' . rawurlencode($streetClean) . '&countryCode=MYS&maxSuggestions=1';
        $arcSugRes = http_get_raw($arcSugUrl, 4);
        if ($arcSugRes['ok']) {
            $sg = json_decode($arcSugRes['body'], true)['suggestions'][0] ?? null;
            if (is_array($sg) && !empty($sg['magicKey']) && !empty($sg['text'])) {
                $arcFinUrl = 'https://geocode.arcgis.com/arcgis/rest/services/World/GeocodeServer/findAddressCandidates?f=json&SingleLine='
                           . rawurlencode((string)$sg['text']) . '&magicKey=' . rawurlencode((string)$sg['magicKey'])
                           . '&countryCode=MYS&maxLocations=1&outFields=Region';
                $arcFinRes = http_get_raw($arcFinUrl, 4);
                if ($arcFinRes['ok']) {
                    $cand = json_decode($arcFinRes['body'], true)['candidates'][0] ?? null;
                    if (is_array($cand) && isset($cand['location']['y'], $cand['location']['x'])) {
                        $lat = (float)$cand['location']['y'];
                        $lng = (float)$cand['location']['x'];
                        if (is_malaysia_bounds($lat, $lng)) {
                            $parts = array_map('trim', explode(',', (string)($cand['address'] ?? $sg['text'])));
                            return [
                                'found' => true,
                                'name'  => $parts[0] ?: $streetClean,
                                'state' => trim((string)($cand['attributes']['Region'] ?? ($parts[2] ?? 'Malaysia'))),
                                'lat'   => round($lat, 5),
                                'lng'   => round($lng, 5),
                                'pps'   => 'Nearest District PPS Shelter',
                            ];
                        }
                    }
                }
            }
        }
    }

    // Longest word-boundary key match (e.g. "Sungai Isap Kuantan" matches "sungai isap" first)
    $keys = array_keys($gaz);
    usort($keys, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
    foreach ($keys as $key) {
        if (strlen($key) < 4) continue; // keep short codes like "kl", "jb", "kk", "pj" exact-only
        if (preg_match('/\b' . preg_quote($key, '/') . '\b/iu', $lower)) {
            [$n, $st, $lat, $lng, $pps] = $gaz[$key];
            return ['found' => true, 'name' => $n, 'state' => $st, 'lat' => $lat, 'lng' => $lng, 'pps' => $pps];
        }
    }

    // Tier 2: Open-Meteo Geocoding STRICTLY locked to Malaysia (countryCode=MY)
    $geoUrl = 'https://geocoding-api.open-meteo.com/v1/search?name=' . rawurlencode($cleanNoMy) . '&count=10&language=en&format=json&countryCode=MY';
    $res = http_get_raw($geoUrl, 5);
    if ($res['ok']) {
        $data = json_decode($res['body'], true);
        if (!empty($data['results']) && is_array($data['results'])) {
            foreach ($data['results'] as $cand) {
                $cc = strtoupper((string)($cand['country_code'] ?? ''));
                $lat = (float)($cand['latitude'] ?? 0);
                $lng = (float)($cand['longitude'] ?? 0);
                if ($cc === 'MY' && is_malaysia_bounds($lat, $lng)) {
                    return [
                        'found' => true,
                        'name'  => (string)($cand['name'] ?? $cleanNoMy),
                        'state' => (string)($cand['admin1'] ?? 'Malaysia'),
                        'lat'   => $lat,
                        'lng'   => $lng,
                        'pps'   => 'Nearest District PPS Shelter',
                    ];
                }
            }
        }
    }

    // Tier 3: OpenStreetMap Nominatim Malaysia Geocoder (great for Malaysian taman, kampung, roads & campuses!)
    $nomUrl = 'https://nominatim.openstreetmap.org/search?q=' . rawurlencode($cleanNoMy . ', Malaysia') . '&countrycodes=my&format=json&limit=5&addressdetails=1';
    $nomRes = http_get_raw($nomUrl, 5);
    if ($nomRes['ok']) {
        $rows = json_decode($nomRes['body'], true);
        if (is_array($rows) && !empty($rows)) {
            foreach ($rows as $row) {
                $lat = (float)($row['lat'] ?? 0);
                $lng = (float)($row['lon'] ?? 0);
                $cls = strtolower((string)($row['class'] ?? ''));
                $type = strtolower((string)($row['type'] ?? ''));
                if (!is_malaysia_bounds($lat, $lng)) continue;
                // Skip open-sea / ocean / strait polygons
                if (in_array($type, ['sea', 'ocean', 'strait', 'bay', 'reef'], true)) continue;
                if ($cls === 'natural' && in_array($type, ['water', 'strait', 'bay'], true)) continue;

                $addr = is_array($row['address'] ?? null) ? $row['address'] : [];
                $placeName = $row['name'] ?? $addr['town'] ?? $addr['city'] ?? $addr['suburb'] ?? $addr['village'] ?? $cleanNoMy;
                $stateName = $addr['state'] ?? $addr['region'] ?? 'Malaysia';
                return [
                    'found' => true,
                    'name'  => (string)$placeName,
                    'state' => (string)$stateName,
                    'lat'   => round($lat, 5),
                    'lng'   => round($lng, 5),
                    'pps'   => 'Nearest District PPS Shelter',
                ];
            }
        }
    }

    // Tier 4: Not found on Malaysian land — NEVER silently jump to Kuantan or the sea!
    return [
        'found' => false,
        'name'  => $cleanNoMy,
        'state' => 'Malaysia',
        'lat'   => null,
        'lng'   => null,
        'pps'   => '',
    ];
}

function fetch_metmalaysia_warnings(): array
{
    $cacheFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'banjirwatch_met_warnings_v3.json';
    if (is_file($cacheFile) && (time() - (int)@filemtime($cacheFile)) < 90) {
        $cached = json_decode((string)@file_get_contents($cacheFile), true);
        if (is_array($cached) && !empty($cached['ok'])) {
            return $cached;
        }
    }

    $res = http_get_raw('https://api.data.gov.my/weather/warning', 6);
    if (!$res['ok']) {
        if (is_file($cacheFile)) {
            $stale = json_decode((string)@file_get_contents($cacheFile), true);
            if (is_array($stale) && !empty($stale['ok'])) return $stale;
        }
        return ['ok' => false, 'warnings' => [], 'error' => 'MetMalaysia API temporarily unavailable.'];
    }
    $data = json_decode($res['body'], true);
    if (!is_array($data)) {
        return ['ok' => false, 'warnings' => [], 'error' => 'Invalid response from MetMalaysia API.'];
    }

    $allStates = ['Perlis', 'Kedah', 'Penang', 'Pulau Pinang', 'Perak', 'Kelantan', 'Terengganu', 'Pahang', 'Selangor', 'Kuala Lumpur', 'Putrajaya', 'Negeri Sembilan', 'Melaka', 'Johor', 'Sarawak', 'Sabah', 'Labuan'];

    // Handle both array root (data.gov.my live format) and wrapped {warnings: [...]}
    $items = isset($data['warnings']) && is_array($data['warnings']) ? $data['warnings'] : $data;
    $landOut = [];
    foreach ($items as $w) {
        if (!is_array($w)) continue;
        $rawTitle = trim((string)($w['heading_en'] ?? $w['title_en'] ?? $w['heading_bm'] ?? $w['title_bm'] ?? ''));
        $rawText  = trim(preg_replace('/\s+/', ' ', (string)($w['text_en'] ?? $w['text_bm'] ?? '')));
        $issued = (string)($w['warning_issue']['issued'] ?? ($w['issued'] ?? ''));
        $validTo = (string)($w['valid_to'] ?? '');
        if ($rawTitle === '' && $rawText === '') continue;

        // Filter out offshore / open-sea shipping warnings so BanjirWatch focuses strictly on Malaysian LAND warnings!
        $blob = mb_strtolower($rawTitle . ' ' . $rawText);
        $isMarineOnly = (
            strpos($blob, 'rough seas') !== false ||
            strpos($blob, 'malaysian waters') !== false ||
            strpos($blob, 'for shipping') !== false ||
            strpos($blob, 'nautical miles') !== false ||
            strpos($blob, 'laut bergelora') !== false ||
            strpos($blob, 'perairan') !== false ||
            (strpos($blob, 'cyclonic') !== false && strpos($blob, 'no tropical cyclone') !== false)
        );
        $isNoAlert = (
            strpos($blob, 'no tropical cyclone') !== false ||
            strpos($blob, 'tiada amaran') !== false
        );
        if ($isMarineOnly || $isNoAlert) continue;

        // Clean title case (avoid shouting ALL-CAPS)
        $cleanTitle = ucwords(mb_strtolower($rawTitle !== '' ? $rawTitle : 'MetMalaysia Weather Advisory'));
        $cleanTitle = str_replace(['(alert)', '(severe)', '(danger)'], ['(Alert)', '(Severe)', '(Danger)'], $cleanTitle);

        // Extract affected Malaysian states for crisp scannable pills
        $states = [];
        foreach ($allStates as $st) {
            if (stripos($rawText, $st) !== false) {
                $norm = $st === 'Pulau Pinang' ? 'Penang' : $st;
                if (!in_array($norm, $states, true)) $states[] = $norm;
            }
        }

        // Extract clean validity phrase (e.g. "until 9:00 PM; Friday, 11 December 2026")
        $until = '';
        if (preg_match('/until\s+([^.;]+)/i', $rawText, $m)) {
            $until = 'Until ' . trim($m[1]);
        } elseif ($validTo !== '') {
            $ts = strtotime($validTo);
            if ($ts) $until = 'Until ' . date('H:i, d M', $ts);
        }

        // Clean concise summary (never chop mid-word!)
        $shortText = $rawText;
        if (mb_strlen($shortText) > 190) {
            $cut = mb_substr($shortText, 0, 190);
            $lastSpace = mb_strrpos($cut, ' ');
            $shortText = ($lastSpace ? mb_substr($cut, 0, $lastSpace) : $cut) . '…';
        }

        $level = stripos($blob, 'danger') !== false || stripos($blob, 'severe') !== false ? 'severe'
            : (stripos($blob, 'thunderstorm') !== false ? 'storm' : 'rain');

        $landOut[] = [
            'title'     => $cleanTitle,
            'text'      => $shortText,
            'full_text' => $rawText,
            'states'    => array_slice($states, 0, 8),
            'until'     => $until,
            'level'     => $level,
            'issued'    => $issued,
        ];
        if (count($landOut) >= 5) break;
    }

    $result = ['ok' => true, 'count' => count($landOut), 'warnings' => $landOut];
    @file_put_contents($cacheFile, json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
    return $result;
}

function fetch_metmalaysia_forecast(string $location): array
{
    $loc = trim($location);
    if ($loc === '') return ['ok' => false];

    $url = 'https://api.data.gov.my/weather/forecast?contains=' . rawurlencode($loc) . '@location__location_name&limit=7';
    $res = http_get_raw($url, 5);
    if (!$res['ok']) return ['ok' => false];

    $rows = json_decode($res['body'], true);
    if (!is_array($rows) || empty($rows)) return ['ok' => false];

    $tz = new DateTimeZone('Asia/Kuala_Lumpur');
    $now = new DateTimeImmutable('now', $tz);
    $today = $now->format('Y-m-d');
    $hour = (int)$now->format('G');

    // MetMalaysia returns newest-future-first; pick exact today if available, else last (nearest) entry
    $picked = $rows[count($rows) - 1];
    foreach ($rows as $row) {
        if (is_array($row) && ($row['date'] ?? '') === $today) {
            $picked = $row;
            break;
        }
    }
    if (!is_array($picked)) return ['ok' => false];

    $periodKey = $hour < 12 ? 'morning_forecast' : ($hour < 19 ? 'afternoon_forecast' : 'night_forecast');
    $periodLabel = $hour < 12 ? 'Morning' : ($hour < 19 ? 'Afternoon' : 'Night');
    $currentText = trim((string)($picked[$periodKey] ?? $picked['summary_forecast'] ?? ''));
    $summaryText = trim((string)($picked['summary_forecast'] ?? $currentText));

    $lc = mb_strtolower($currentText);
    $isRaining = ($lc !== '' && strpos($lc, 'tiada hujan') === false && (strpos($lc, 'hujan') !== false || strpos($lc, 'ribut') !== false));

    return [
        'ok'           => true,
        'date'         => (string)($picked['date'] ?? $today),
        'period'       => $periodLabel,
        'current_text' => $currentText,
        'summary_text' => $summaryText,
        'min_temp'     => $picked['min_temp'] ?? null,
        'max_temp'     => $picked['max_temp'] ?? null,
        'is_raining'   => $isRaining,
    ];
}

function fetch_banjir_news(string $location): array
{
    $query = trim("banjir {$location} Malaysia");
    $rssUrl = 'https://news.google.com/rss/search?q=' . rawurlencode($query) . '&hl=ms&gl=MY&ceid=MY:ms';
    $res = http_get_raw($rssUrl, 6);
    if (!$res['ok'] || trim($res['body']) === '') {
        return ['ok' => false, 'articles' => [], 'error' => 'Live news feed temporarily unavailable.'];
    }

    if (!function_exists('simplexml_load_string')) {
        return ['ok' => false, 'articles' => [], 'error' => 'XML parser unavailable on server.'];
    }
    libxml_use_internal_errors(true);
    $xml = @simplexml_load_string($res['body']);
    libxml_clear_errors();
    if (!$xml || empty($xml->channel->item)) {
        return ['ok' => true, 'articles' => []];
    }

    $articles = [];
    $count = 0;
    foreach ($xml->channel->item as $item) {
        if ($count >= 5) break;
        $title = trim((string)$item->title);
        $link  = trim((string)$item->link);
        $pub   = trim((string)$item->pubDate);
        $src   = trim((string)$item->source);

        if ($title === '') continue;
        // Strip duplicate " - Source" suffix if present
        if ($src !== '' && str_ends_with($title, ' - ' . $src)) {
            $title = substr($title, 0, -strlen(' - ' . $src));
        }

        $pubTs = $pub !== '' ? strtotime($pub) : false;
        $prettyDate = $pubTs !== false ? date('d M Y, H:i', $pubTs) : 'Recent';
        $articles[] = [
            'title'     => $title,
            'source'    => $src !== '' ? $src : 'Malaysia News',
            'published' => $prettyDate,
            'link'      => $link,
        ];
        $count++;
    }

    return ['ok' => true, 'articles' => $articles];
}

function fetch_district_jps_river(string $district): array
{ $source = 'JPS / data.gov.my Flood Warning API';
    $clean = trim(explode(',', $district)[0]);
    if ($clean === '') {
        return [
            'ok'     => false,
            'source' => $source,
            'error'  => 'District name is empty.',
        ];
    }
    $url = 'https://api.data.gov.my/flood-warning?contains=' . rawurlencode($clean) . '@district&limit=8';
    $res = http_get_raw($url, 4);
    if (!$res['ok']) {
        return [
            'ok'     => false,
            'source' => $source,
            'error'  => 'Unable to reach the JPS Flood Warning API.',
        ];
    }
    $rows = json_decode($res['body'], true);
   if (!is_array($rows) || empty($rows)) {
        return [
            'ok'     => false,
            'source' => $source,
            'error'  => 'No river gauge data returned for this district.',
        ];
    }

    $rank = ['DANGER' => 4, 'WARNING' => 3, 'ALERT' => 2, 'NORMAL' => 1];
    $best = null;
    $bestScore = -1;
    foreach ($rows as $r) {
        if (!is_array($r)) continue;
        $lvl = $r['water_level_current'] ?? null;
        $ind = strtoupper(trim((string)($r['water_level_indicator'] ?? 'NORMAL')));
        if ($lvl === null || $ind === 'ERROR') continue;
        $sc = ($rank[$ind] ?? 0) * 100 + (float)$lvl * 0.01;
        if ($sc > $bestScore) {
            $bestScore = $sc;
            $best = [
                'ok'       => true,
                'name'     => trim((string)($r['station_name'] ?? 'River Gauge')),
                'district' => trim((string)($r['district'] ?? $clean)),
                'state'    => trim((string)($r['state'] ?? '')),
                'level_m'  => round((float)$lvl, 2),
                'danger_m' => isset($r['water_level_danger_level']) && is_numeric($r['water_level_danger_level']) ? round((float)$r['water_level_danger_level'], 2) : null,
                'status'   => $ind,
                'trend'    => strtoupper(trim((string)($r['water_level_trend'] ?? 'STEADY'))),
                'lat'      => isset($r['latitude']) ? (float)$r['latitude'] : null,
                'lng'      => isset($r['longitude']) ? (float)$r['longitude'] : null,
            ];
        }
    }
    if ($best === null) {
        return [
            'ok'     => false,
            'source' => 'JPS / data.gov.my Flood Warning API',
            'error'  => 'No active JPS river station found for this district.',
        ];
    }
    $best['source'] = 'JPS / data.gov.my Flood Warning API';
    return $best;
    
}

function fetch_location_intel(string $locationQuery, ?float $overrideLat = null, ?float $overrideLng = null, ?string $overrideState = null): array
{
    $place = ($overrideLat !== null && $overrideLng !== null)
        ? [
            'found' => is_malaysia_bounds($overrideLat, $overrideLng),
            'name'  => trim($locationQuery) !== '' ? trim($locationQuery) : sprintf('%.2f°N, %.2f°E', $overrideLat, $overrideLng),
            'state' => ($overrideState !== null && trim($overrideState) !== '') ? trim($overrideState) : 'Malaysia',
            'lat'   => $overrideLat,
            'lng'   => $overrideLng,
            'pps'   => 'Nearest District PPS Shelter',
        ]
        : resolve_malaysia_place($locationQuery);

    if (empty($place['found']) || $place['lat'] === null || $place['lng'] === null) {
        return [
            'ok'        => false,
            'not_found' => true,
            'place'     => $place,
            'error'     => "Could not locate '{$locationQuery}' on Malaysian land. Try a Malaysian town, district, or state name (e.g. Kuantan, Shah Alam, Kota Bharu, Kuching).",
        ];
    }

    $lat = (float)$place['lat'];
    $lng = (float)$place['lng'];

    // 1. Live Weather, Pressure, Wind, Gusts & 3-day / 12-hour rain forecast (Open-Meteo Weather API)
    $wUrl = sprintf(
        'https://api.open-meteo.com/v1/forecast?latitude=%s&longitude=%s&current=temperature_2m,relative_humidity_2m,surface_pressure,precipitation,rain,showers,weather_code,wind_speed_10m,wind_direction_10m,wind_gusts_10m,cloud_cover&hourly=precipitation,precipitation_probability&daily=precipitation_sum,precipitation_probability_max&forecast_days=3&timezone=Asia%%2FKuala_Lumpur',
        rawurlencode((string)$lat),
        rawurlencode((string)$lng)
    );
    $wRes = http_get_raw($wUrl, 6);
    $metForecast = fetch_metmalaysia_forecast($place['name']);

    $weather = ['ok' => false];
    $hourlyRain = [];
    if ($wRes['ok']) {
        $wData = json_decode($wRes['body'], true);
        if (!empty($wData['current'])) {
            $c = $wData['current'];
            $wCode = (int)($c['weather_code'] ?? 2);
            $wmo = wmo_describe($wCode);
            $rain3d = isset($wData['daily']['precipitation_sum']) && is_array($wData['daily']['precipitation_sum'])
                ? round(array_sum($wData['daily']['precipitation_sum']), 1)
                : 0.0;
            $rainProb = (int)($wData['daily']['precipitation_probability_max'][0] ?? 0);

            // Check current hour + build next 12-hour rain timeline for the meteorological bar chart
            $tz = new DateTimeZone('Asia/Kuala_Lumpur');
            $curHourKey = (new DateTimeImmutable('now', $tz))->format('Y-m-d\TH:00');
            $hourlyRainNow = 0.0;
            $hourlyProb = $rainProb;
            if (!empty($wData['hourly']['time']) && is_array($wData['hourly']['time'])) {
                $idx = array_search($curHourKey, $wData['hourly']['time'], true);
                if ($idx === false) $idx = 0;
                $hourlyRainNow = (float)($wData['hourly']['precipitation'][$idx] ?? 0);
                if (isset($wData['hourly']['precipitation_probability'][$idx])) {
                    $hourlyProb = (int)$wData['hourly']['precipitation_probability'][$idx];
                }
                for ($h = 0; $h < 12; $h++) {
                    $hi = $idx + $h;
                    if (!isset($wData['hourly']['time'][$hi])) break;
                    $tStr = (string)$wData['hourly']['time'][$hi];
                    $hh = substr($tStr, 11, 2) . 'h';
                    $hourlyRain[] = [
                        'hour' => $h === 0 ? 'Now' : $hh,
                        'mm'   => round((float)($wData['hourly']['precipitation'][$hi] ?? 0), 1),
                        'prob' => (int)($wData['hourly']['precipitation_probability'][$hi] ?? 0),
                    ];
                }
            }

            $rawPrecip = max(
                (float)($c['precipitation'] ?? 0),
                (float)($c['rain'] ?? 0) + (float)($c['showers'] ?? 0),
                $hourlyRainNow
            );
            $rainNow = ($rawPrecip > 0 && $rawPrecip < 0.1) ? round($rawPrecip, 2) : round($rawPrecip, 1);

            $isRaining = ($rawPrecip > 0) || ($wCode >= 51) || !empty($metForecast['is_raining']);
            $conditionLabel = $wmo['label'];
            if ($wCode < 51 && !empty($metForecast['is_raining'])) {
                $conditionLabel = 'Rain reported (MetMalaysia)';
            }

            if ($rainNow >= 0.1) {
                $rainLabel = "Raining · {$rainNow} mm/h";
            } elseif ($isRaining) {
                $rainLabel = "Raining · {$conditionLabel}";
            } else {
                $rainLabel = "No active rain · {$hourlyProb}% chance";
            }

            $wDeg = (float)($c['wind_direction_10m'] ?? 0);
            $dirs = ['N', 'NE', 'E', 'SE', 'S', 'SW', 'W', 'NW'];
            $wNorm = ((((int)round($wDeg)) % 360) + 360) % 360;
            $wCompass = $dirs[(int)round($wNorm / 45) % 8];

            $weather = [
                'ok'            => true,
                'temperature_c' => round((float)($c['temperature_2m'] ?? 0), 1),
                'humidity'      => (int)($c['relative_humidity_2m'] ?? 0),
                'pressure_hpa'  => isset($c['surface_pressure']) ? round((float)$c['surface_pressure']) : null,
                'rain_now_mm'   => $rainNow,
                'rain_3day_mm'  => $rain3d,
                'rain_prob_pct' => $hourlyProb,
                'is_raining'    => $isRaining,
                'rain_label'    => $rainLabel,
                'wind_kmh'      => round((float)($c['wind_speed_10m'] ?? 0), 1),
                'wind_gust_kmh' => round((float)($c['wind_gusts_10m'] ?? ($c['wind_speed_10m'] ?? 0)), 1),
                'wind_dir_deg'  => round($wDeg),
                'wind_compass'  => $wCompass,
                'cloud_pct'     => (int)($c['cloud_cover'] ?? 0),
                'weather_code'  => $wCode,
                'condition'     => $conditionLabel,
                'heavy_weather' => $wmo['heavy'] || (!empty($metForecast['current_text']) && stripos($metForecast['current_text'], 'ribut') !== false),
                'hourly_rain'   => $hourlyRain,
            ];
        }
    }

    // 1b. Live Coastal Marine / Ocean Wave Height (Open-Meteo Marine API)
    $mLat = $lat;
    $mLng = ($lng >= 102.0 && $lng <= 104.2 && $lat < 6.5) ? $lng + 0.32 : $lng;
    $mUrl = sprintf(
        'https://marine-api.open-meteo.com/v1/marine?latitude=%s&longitude=%s&current=wave_height,wave_period,sea_surface_temperature&timezone=Asia%%2FKuala_Lumpur',
        rawurlencode((string)$mLat),
        rawurlencode((string)$mLng)
    );
    $mRes = http_get_raw($mUrl, 5);
    $marine = ['ok' => false];
    if ($mRes['ok']) {
        $mData = json_decode($mRes['body'], true);
        $mc = $mData['current'] ?? null;
        if (is_array($mc) && ($mc['wave_height'] ?? null) !== null) {
            $marine = [
                'ok'            => true,
                'wave_height_m' => round((float)$mc['wave_height'], 2),
                'wave_period_s' => round((float)($mc['wave_period'] ?? 0), 1),
                'sea_temp_c'    => isset($mc['sea_surface_temperature']) && $mc['sea_surface_temperature'] !== null ? round((float)$mc['sea_surface_temperature'], 1) : null,
            ];
        }
    }

    // 2. Live River Discharge / Flood Forecast (Open-Meteo GloFAS Flood API)
    $fUrl = sprintf(
        'https://flood-api.open-meteo.com/v1/flood?latitude=%s&longitude=%s&daily=river_discharge,river_discharge_max&forecast_days=5',
        rawurlencode((string)$lat),
        rawurlencode((string)$lng)
    );
    $fRes = http_get_raw($fUrl, 6);
    $flood = ['ok' => false];
    if ($fRes['ok']) {
        $fData = json_decode($fRes['body'], true);
        $series = $fData['daily']['river_discharge'] ?? [];
        $maxSeries = $fData['daily']['river_discharge_max'] ?? [];
        if (!empty($series) && is_array($series)) {
            $todayFlow = $series[0] !== null ? round((float)$series[0], 1) : 0.0;
            $peakFlow  = 0.0;
            foreach ($series as $v) {
                if ($v !== null && (float)$v > $peakFlow) $peakFlow = round((float)$v, 1);
            }
            $peakMax = !empty($maxSeries) && $maxSeries[0] !== null ? round((float)$maxSeries[0], 1) : $peakFlow;
            $trend = (count($series) >= 3 && (float)$series[2] > (float)$series[0] * 1.15) ? 'Rising' : 'Steady';

            $flood = [
                'ok'                 => true,
                'river_discharge_m3s'=> $todayFlow,
                'peak_5day_m3s'      => $peakFlow,
                'max_estimate_m3s'   => $peakMax,
                'trend'              => $trend,
            ];
        }
    }

    // 3. Official MetMalaysia Live Land Warnings & Local JPS River Gauge (api.data.gov.my)
    $met = fetch_metmalaysia_warnings();
    $jpsRiver = fetch_district_jps_river($place['name']);

    // 4. Live Google News Malaysia Banjir Headlines
    $news = fetch_banjir_news($place['name']);

    // 5. Matching Local Community Ground Reports from MySQL
    $groundReports = [];
    $maxDepth = 0;
    $hasCritical = false;
    $hasWarning = false;
    try {
        $pdo = get_db();
        $stmt = $pdo->prepare(
            "SELECT id, title, district, state, severity, water_depth_cm, road_status, pps_shelter
             FROM flood_reports
             WHERE LOWER(district) LIKE LOWER(?) OR LOWER(state) LIKE LOWER(?) OR LOWER(title) LIKE LOWER(?)
             ORDER BY FIELD(severity, 'Critical', 'Warning', 'Watch', 'Cleared'), water_depth_cm DESC
             LIMIT 6"
        );
        $like = '%' . $place['name'] . '%';
        $stmt->execute([$like, $like, $like]);
        $groundReports = $stmt->fetchAll();
        foreach ($groundReports as $gr) {
            if ((int)$gr['water_depth_cm'] > $maxDepth) $maxDepth = (int)$gr['water_depth_cm'];
            if ($gr['severity'] === 'Critical') $hasCritical = true;
            if ($gr['severity'] === 'Warning') $hasWarning = true;
        }
    } catch (Throwable $e) {
        // Keep external intel working even if DB fails
    }

    // Compute Combined Flood Risk Level
    $rainNow = (float)($weather['rain_now_mm'] ?? 0);
    $rain3d  = (float)($weather['rain_3day_mm'] ?? 0);
    $flow    = (float)($flood['river_discharge_m3s'] ?? 0);

    $jpsStatus = strtoupper((string)($jpsRiver['status'] ?? ''));
    if ($hasCritical || $maxDepth >= 70 || $rainNow >= 15 || $jpsStatus === 'DANGER') {
        $risk = 'Critical';
        $advice = 'Active severe flooding reported. Avoid low-lying roads and prepare to evacuate to PPS if instructed.';
    } elseif ($hasWarning || $maxDepth >= 30 || $rain3d >= 60 || $flow >= 120 || !empty($weather['heavy_weather']) || $jpsStatus === 'WARNING') {
        $risk = 'Warning';
        $advice = 'Elevated flood risk. Monitor water levels closely and avoid driving small cars through flooded dips.';
    } elseif ($rainNow > 0.5 || $rain3d >= 20 || ($met['count'] ?? 0) > 0 || $jpsStatus === 'ALERT') {
        $risk = 'Watch';
        $advice = 'Wet monsoon conditions detected. Stay alert for sudden flash floods in low-lying areas.';
    } else {
        $risk = 'Low';
        $advice = 'No severe flood indicators detected right now. Normal monsoon precautions apply.';
    }

    return [
        'ok'             => true,
        'place'          => $place,
        'risk_level'     => $risk,
        'advice'         => $advice,
        'weather'        => $weather,
        'met_forecast'   => $metForecast,
        'jps_river'      => $jpsRiver,
        'marine'         => $marine,
        'flood'          => $flood,
        'met_warnings'   => $met,
        'news'           => $news,
        'ground_reports' => $groundReports,
    ];
}

if (basename($_SERVER['SCRIPT_FILENAME'] ?? '') === 'flood_intel.php') {
    $latParam = $_GET['lat'] ?? null;
    $lngParam = $_GET['lng'] ?? null;
    if (is_numeric($latParam) && is_numeric($lngParam)) {
        $stateParam = trim((string)($_GET['state'] ?? ''));
        $label = trim((string)($_GET['label'] ?? ($stateParam !== '' ? $stateParam : sprintf('%.2f°N, %.2f°E', (float)$latParam, (float)$lngParam))));
        echo json_encode(fetch_location_intel($label, (float)$latParam, (float)$lngParam, $stateParam !== '' ? $stateParam : null), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
    $loc = trim((string)($_GET['location'] ?? 'Kuantan'));
    echo json_encode(fetch_location_intel($loc), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
}
