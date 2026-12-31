<?php
/**
 * BanjirWatch Application Configuration
 * UN SDG 13 (Climate Action) & UN SDG 11 (Sustainable Cities & Communities)
 */

$localConfig = [];
$localPath = __DIR__ . '/config.local.php';
if (file_exists($localPath)) {
    $loaded = require $localPath;
    if (is_array($loaded)) {
        $localConfig = $loaded;
    }
}

function app_config(string $key, string $default = ''): string
{
    global $localConfig;
    $envVal = getenv(strtoupper($key));
    if ($envVal !== false && $envVal !== '') {
        return (string)$envVal;
    }
    if (isset($localConfig[$key]) && $localConfig[$key] !== '') {
        return (string)$localConfig[$key];
    }
    return $default;
}

// Guarded UTF-8 string fallbacks for PHP environments where mbstring is not enabled
if (!function_exists('mb_strlen')) {
    function mb_strlen(string $string, ?string $encoding = null): int
    {
        return preg_match_all('/./us', $string, $m) !== false ? count($m[0]) : strlen($string);
    }
}
if (!function_exists('mb_substr')) {
    function mb_substr(string $string, int $start, ?int $length = null, ?string $encoding = null): string
    {
        if (preg_match_all('/./us', $string, $m) === false) {
            return $length === null ? substr($string, $start) : substr($string, $start, $length);
        }
        return implode('', array_slice($m[0], $start, $length));
    }
}
if (!function_exists('mb_strtolower')) {
    function mb_strtolower(string $string, ?string $encoding = null): string
    {
        return strtolower($string);
    }
}
if (!function_exists('mb_strrpos')) {
    function mb_strrpos(string $haystack, string $needle, int $offset = 0, ?string $encoding = null): int|false
    {
        return strrpos($haystack, $needle, $offset);
    }
}

function is_valid_phone(string $phone): bool
{
    $clean = trim($phone);
    if (!preg_match('/^[0-9\-\+\s]{8,20}$/', $clean)) {
        return false;
    }
    $digits = preg_replace('/\D/', '', $clean);
    $len = strlen((string)$digits);
    return $len >= 7 && $len <= 15;
}

define('APP_NAME', 'BanjirWatch');
define('APP_TAGLINE', 'Malaysia Flood Warning & Relief Hub');

// Key flood-prone districts (JARVIS also dynamically geocodes ANY town in Malaysia!)
const MONITORED_DISTRICTS = [
    'Kuantan' => [
        'state' => 'Pahang',
        'lat'   => 3.8077,
        'lng'   => 103.3260,
        'pps'   => 'Dewan Sukpa & SK Sungai Isap',
    ],
    'Gambang' => [
        'state' => 'Pahang',
        'lat'   => 3.7198,
        'lng'   => 103.1205,
        'pps'   => 'Dewan UMPSA Gambang',
    ],
    'Pekan' => [
        'state' => 'Pahang',
        'lat'   => 3.4836,
        'lng'   => 103.3996,
        'pps'   => 'Dewan Konvensyen Sultan Hj Ahmad Shah',
    ],
    'Temerloh' => [
        'state' => 'Pahang',
        'lat'   => 3.4506,
        'lng'   => 102.4176,
        'pps'   => 'Dewan Tun Razak Temerloh',
    ],
    'Kemaman' => [
        'state' => 'Terengganu',
        'lat'   => 4.2333,
        'lng'   => 103.4167,
        'pps'   => 'Dewan Berlian MPK Chukai',
    ],
    'Kota Bharu' => [
        'state' => 'Kelantan',
        'lat'   => 6.1254,
        'lng'   => 102.2381,
        'pps'   => 'SK Tapang & Dewan Jubli Perak',
    ],
    'Shah Alam' => [
        'state' => 'Selangor',
        'lat'   => 3.0738,
        'lng'   => 101.5183,
        'pps'   => 'Dewan MBSA Taman Sri Muda',
    ],
];

const SEVERITY_LEVELS = ['Critical', 'Warning', 'Watch', 'Cleared'];

const ROAD_STATUSES = ['Impassable', 'Heavy Vehicles Only', 'Passable with Caution', 'Clear'];

const AID_TYPES = ['Boat Evacuation', 'Food & Drinking Water', 'PPS Shelter Space', 'Medical Aid'];

// Verified real weather/flood photographs
const FLOOD_PHOTO_PRESETS = [
    'Flooded Street'  => 'https://images.unsplash.com/photo-1642473479959-ee612e94f13e?auto=format&fit=crop&w=1000&q=80',
    'Rising River'    => 'https://images.unsplash.com/photo-1664848191103-84147f4e3f88?auto=format&fit=crop&w=1000&q=80',
    'Storm Clouds'    => 'https://images.unsplash.com/photo-1633376235689-59a1b2c57249?auto=format&fit=crop&w=1000&q=80',
    'Heavy Downpour'  => 'https://images.unsplash.com/photo-1503899036084-c55cdd92da26?auto=format&fit=crop&w=1000&q=80',
    'Monsoon Rain'    => 'https://images.unsplash.com/photo-1527277199115-b43f3dcf8a8a?auto=format&fit=crop&w=1000&q=80',
];
