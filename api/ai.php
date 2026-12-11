<?php
/**
 * BanjirWatch DeepSeek Live Flood, Media, Web Search & Interactive Map Super-Controller
 * - API keys stay strictly server-side (config.local.php)
 * - Controls live flood map, layers, radar, JPS river gauges, YouTube MP4/HD floating video player,
 *   Gemini Google Search Grounding web search, 3D drone flythroughs, geodesic route drawer,
 *   voice announcer + sound effects, and fun interactive map FX.
 */

header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/flood_intel.php';
require_once __DIR__ . '/rivers.php';
require_once __DIR__ . '/atmosphere.php';
require_once __DIR__ . '/servlet_bridge.php';
require_once __DIR__ . '/youtube.php';
require_once __DIR__ . '/web_search.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'Method not allowed']);
    exit;
}

$payload = json_decode((string)file_get_contents('php://input'), true);
if (!is_array($payload)) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Invalid JSON body']);
    exit;
}

$userMessage = trim((string)($payload['message'] ?? ''));
$history     = is_array($payload['history'] ?? null) ? $payload['history'] : [];
$currentPage = trim((string)($payload['page'] ?? 'index.php'));
$userLoc     = is_array($payload['user_location'] ?? null) ? $payload['user_location'] : null;

if ($userMessage === '' || mb_strlen($userMessage) > 1500) {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'Message must be 1 to 1500 characters.']);
    exit;
}

$apiKey = app_config('deepseek_api_key', '');
$apiUrl = app_config('deepseek_url', 'https://api.deepseek.com/chat/completions');
$model  = app_config('deepseek_model', 'deepseek-chat');

if ($apiKey === '' || $apiKey === 'YOUR_DEEPSEEK_API_KEY_HERE') {
    http_response_code(503);
    echo json_encode([
        'ok'            => false,
        'needs_api_key' => true,
        'error'         => 'DeepSeek API key not set yet. Press Ctrl+Shift+K (or click the key icon) to insert your own API key.',
    ]);
    exit;
}

$user = current_user();
$userCtx = $user
    ? "Signed in as {$user['full_name']} (role: {$user['role']}, home district: {$user['district']})."
    : "Guest visitor.";
if ($userLoc && !empty($userLoc['label'])) {
    $userCtx .= " Live map 'You are here' pin: {$userLoc['label']} ({$userLoc['lat']}, {$userLoc['lng']}). If the user asks 'any flood near me?', 'am I safe?', or 'distance from me to X', use this pin!";
}

$systemPrompt = <<<PROMPT
You are the built-in live flood-meteorology, media, web-search, and interactive map AI for BanjirWatch (Malaysia Flood Monitor, UN SDG 13).
Current user: {$userCtx}
Current page: {$currentPage}

CORE CAPABILITIES & TOOL ROUTING (ALWAYS CALL THE TOOL — NEVER ANSWER LIVE QUERIES FROM CHAT HISTORY ALONE!):
- Even if the user asked a similar question earlier in conversation history, you MUST still call the matching tool every time so live data refreshes AND the UI/map responds on screen!
1. Specific Malaysian town, district, campus, or state flood/weather check -> ALWAYS call `investigate_location` with the clean Malaysian town/district/state name ONLY.
2. River water-level or JPS flood-gauge questions -> call `check_river_alerts`.
3. Nationwide Malaysia rain/flood scan -> call `scan_malaysia_floods`.
4. Map & layer controls (zoom out, reset map, 3D earth, play/pause radar, show/hide layers, open news/warnings) -> call `control_map`.
5. Play ANY YouTube video or MP4 right in front of the map with audio (e.g. "play banjir kuantan on youtube", "play lofi music", "play rickroll mp4", "play https://youtu.be/...", "put on some news video"):
   - Call `play_youtube_video` immediately! Pass the clean search query or exact YouTube/MP4 URL. Set `prefer_mp4: true` when the user mentions mp4 or wants native playback (default true; player automatically falls back to YouTube HD seamlessly).
   - To resize, minimize, close, switch MP4/HD mode, mute/unmute, or skip to the next video result -> call `control_video`.
6. Web Search for ANY live internet info, breaking news, scores, prices, facts, events, tech, or general research -> call `search_web` (powered by Gemini Search API + live web fallback)!
7. Crazy 3D Cinematic Drone Orbit or Multi-Stop Malaysia Flood Tour (e.g. "orbit Kuantan in 3D", "drone tour of KL", "give me a cinematic tour of Malaysia floods", "stop tour") -> call `cinematic_flythrough`.
8. Distance & Evacuation Route Arc Drawer on the map (e.g. "how far is Kuantan from KL?", "draw a path from my location to Temerloh", "distance from UMPSA to Pekan", "clear route") -> call `map_distance_route`.
9. Voice Announcer & Sound Effects (e.g. "read the warning out loud", "announce in Malay", "speak this like a news anchor", "sound the flood siren", "play radar ping", "stop talking") -> call `speak_and_sfx`.
10. Fun Interactive Map Visual FX & Surprise Mode (e.g. "confetti!", "party mode", "thunderstorm effect!", "earthquake shake!", "sonar ping!", "night ops mode", "retro radar mode", "back to normal", "spin the wheel / random Malaysian town / surprise me!") -> call `fun_map_action`.
11. Nuke Explosion Easter Egg Simulator (fictional NUKEMAP-style visual animation + Web Audio air-raid siren, whistle, flash, shockwave, rolling 3D mushroom cloud, and approximate Glasstone & Dolan blast rings — e.g. "drop a nuke", "nuke bomb easter egg", "tsar bomba", "little boy", "let me pick where to drop a nuke", "clear nuke") -> call `nuke_easter_egg`. Default to `pick_with_mouse: true` whenever the user doesn't specify a target location or asks to pick with their mouse!
12. Flood Rise Simulator (animated rising floodwater inundation at a mouse-picked spot or Malaysian town — e.g. "simulate a 3m flood", "what if water rises 4 meters in Kuantan?", "let me pick a spot to flood", "clear flood sim") -> call `simulate_flood_rise`.
13. Custom AI Map Pins (drop multiple emoji-labeled pins across Malaysia at once — e.g. "pin the top 5 food cities in Malaysia", "mark all universities in Pahang", "pin East Coast tourist spots", "clear pins") -> call `drop_map_pins`.
14. Free Open-Source AI Image Generator (Pollinations.ai FLUX — e.g. "generate an image of...", "draw a futuristic flood rescue boat in Kuantan", "make a cool wallpaper of...") -> call `generate_ai_image`.
15. Searching community ground reports -> call `search_reports`. Opening a report -> `open_report`. Opening another page or pre-filled Report Flood form -> `navigate_page`.
16. You can chain multiple tools in one turn if the user asks for a combo (e.g. "fly to Kuantan, trigger thunderstorm FX, and play Kuantan flood news on YouTube"!).
17. General questions or casual chat -> answer freely, naturally, creatively, and helpfully.

RESPONSE STYLE (STRICT):
- The webpage already displays telemetry chips, floating YouTube video player, web source links, 12-hour rain bars, warnings, and map FX right beside your reply.
- Keep your reply punchy, natural, and crisp (2 to 4 short sentences, max 75 words unless the user asks for a detailed explanation).
- Never output raw markdown headers (#), bullet lists (-), or excessive bold markers (**).
PROMPT;

$tools = [
    [
        'type' => 'function',
        'function' => [
            'name' => 'investigate_location',
            'description' => 'Full live flood & weather investigation for ANY Malaysian town, district, campus, or state on land. Pulls Open-Meteo rain/12h forecast/pressure, official MetMalaysia district forecast & land warnings, live JPS river gauge level, Google News banjir headlines, and MySQL ground reports, and flies the map to that exact Malaysian place.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'location' => ['type' => 'string', 'description' => 'Clean Malaysian town, district, or state name (e.g. Kuantan, Shah Alam, Kota Bharu, Kuching, Penang, Johor Bahru, UMPSA, Klang).'],
                ],
                'required' => ['location'],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'play_youtube_video',
            'description' => 'Search YouTube for ANY video (music, banjir news, live clips, tutorials, movies, memes, or a pasted YouTube/MP4 URL) and open it right in front of the map inside the scalable, draggable floating video player with full audio.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'query'      => ['type' => 'string', 'description' => 'YouTube search query OR exact YouTube URL (watch/youtu.be/shorts) OR direct .mp4 URL.'],
                    'size'       => ['type' => 'string', 'enum' => ['small', 'medium', 'large', 'theater'], 'description' => 'Initial scalable size of the floating video window (default medium).'],
                    'prefer_mp4' => ['type' => 'boolean', 'description' => 'True (default) to try native MP4 <video> playback with instant automatic fallback to YouTube HD embed; false for instant YouTube HD embed immediately.'],
                ],
                'required' => ['query'],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'control_video',
            'description' => 'Resize, minimize, restore, switch MP4/HD mode, mute/unmute, play next search result, or close the floating YouTube video player on the map.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'command' => [
                        'type' => 'string',
                        'enum' => ['resize_small', 'resize_medium', 'resize_large', 'resize_theater', 'minimize', 'restore', 'close', 'mode_mp4', 'mode_embed', 'next_video', 'mute', 'unmute'],
                    ],
                ],
                'required' => ['command'],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'search_web',
            'description' => 'Search the live web using the Gemini Google Search Grounding API (with live multi-source web fallback) for ANY up-to-date news, facts, highway alerts, sports, tech, prices, or general internet query, and display clickable source pills.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'query' => ['type' => 'string', 'description' => 'Clean web search query.'],
                ],
                'required' => ['query'],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'cinematic_flythrough',
            'description' => 'Launch a dramatic 360-degree 3D drone orbit around any Malaysian city/town, start a multi-stop cinematic tour of Malaysia active flood zones, or stop an active tour.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'mode'         => ['type' => 'string', 'enum' => ['orbit', 'flood_tour', 'stop']],
                    'location'     => ['type' => 'string', 'description' => 'Malaysian city or landmark to orbit when mode="orbit" (optional; orbits current map center if omitted).'],
                    'duration_sec' => ['type' => 'integer', 'description' => 'Duration in seconds (default 18).'],
                ],
                'required' => ['mode'],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'map_distance_route',
            'description' => 'Draw a glowing dashed geodesic route arc & live distance/drive-time badge on the map between two Malaysian places (use "my_location" for the user\'s You Are Here pin), or clear the route.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'from'  => ['type' => 'string', 'description' => 'Origin Malaysian town/city or "my_location".'],
                    'to'    => ['type' => 'string', 'description' => 'Destination Malaysian town/city or "my_location".'],
                    'clear' => ['type' => 'boolean', 'description' => 'Set true to remove any drawn route arc from the map.'],
                ],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'speak_and_sfx',
            'description' => 'Speak text out loud via the browser voice synthesizer (English or Bahasa Melayu) and/or trigger synthesized audio effects (flood siren chime, radar sonar ping, thunder rumble, or celebration fanfare).',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'speech_text'   => ['type' => 'string', 'description' => 'Text to speak out loud clearly (optional).'],
                    'lang'          => ['type' => 'string', 'enum' => ['en-US', 'ms-MY'], 'description' => 'Voice language: en-US or ms-MY (Bahasa Melayu).'],
                    'sfx'           => ['type' => 'string', 'enum' => ['none', 'flood_siren', 'radar_ping', 'thunder', 'fanfare']],
                    'stop_speaking' => ['type' => 'boolean', 'description' => 'Set true to silence active speech immediately.'],
                ],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'fun_map_action',
            'description' => 'Trigger fun interactive visual effects right over the live map: confetti celebration, thunderstorm lightning+rain overlay, seismic camera earthquake shake, glowing sonar radar ping, Night-Ops / Retro-Radar visual modes, restore normal ocean-blue look, or teleport to a surprise random Malaysian town with live weather scan!',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'effect' => [
                        'type' => 'string',
                        'enum' => ['confetti', 'storm_fx', 'earthquake', 'radar_ping', 'vibe_night', 'vibe_retro', 'vibe_normal', 'random_town', 'clear_fx'],
                    ],
                ],
                'required' => ['effect'],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'nuke_easter_egg',
            'description' => 'Trigger the fictional NUKEMAP-style nuke explosion easter egg on the map: mouse-picked Ground Zero crosshair targeting (or named Malaysian town), air-raid siren, incoming missile streak, blinding flash, shockwave + Wilson dome, rolling toroidal mushroom cloud, full synthesized Web Audio detonation sound effects, camera shake, and approximate blast-radius rings + monsoon fallout plume.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'weapon'          => ['type' => 'string', 'enum' => ['little_boy', 'w88', 'b83', 'tsar_bomba'], 'description' => 'Preset warhead yield: little_boy (15 kt), w88 (475 kt), b83 (1.2 Mt), tsar_bomba (50 Mt, default).'],
                    'yield_kt'        => ['type' => 'number', 'description' => 'Optional custom yield in kilotons (overrides weapon preset).'],
                    'location'        => ['type' => 'string', 'description' => 'Optional Malaysian town/city if user named a specific target. Leave empty to let the user pick ground zero with their mouse!'],
                    'pick_with_mouse' => ['type' => 'boolean', 'description' => 'True to activate interactive crosshair cursor so the user clicks anywhere on the map to choose ground zero (default true when location is empty or user wants to pick).'],
                    'clear'           => ['type' => 'boolean', 'description' => 'Set true to clear active nuke blast rings and reset view.'],
                ],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'simulate_flood_rise',
            'description' => 'Run an animated rising-floodwater simulation (0.3m to 10m water depth) at a mouse-picked map point or named Malaysian town, showing expanding organic inundation and road/evacuation impact live.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'depth_m'         => ['type' => 'number', 'description' => 'Simulated water rise depth in meters (0.3 to 10, default 2.5).'],
                    'location'        => ['type' => 'string', 'description' => 'Optional Malaysian town/city. Leave empty to let user click any point with their mouse.'],
                    'pick_with_mouse' => ['type' => 'boolean', 'description' => 'True to let user click anywhere on the map to drop the flood simulation.'],
                    'clear'           => ['type' => 'boolean', 'description' => 'Set true to remove the active flood simulation.'],
                ],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'drop_map_pins',
            'description' => 'Drop multiple custom emoji-labeled pins across Malaysian locations at once (e.g. food spots, universities, landmarks, evacuation hubs) and fit the map cleanly around them.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'title' => ['type' => 'string', 'description' => 'Short title for this set of pins (e.g. "Best Malaysian Food Cities").'],
                    'pins'  => [
                        'type'  => 'array',
                        'items' => [
                            'type'       => 'object',
                            'properties' => [
                                'location' => ['type' => 'string', 'description' => 'Malaysian town, city, or landmark name to geocode.'],
                                'label'    => ['type' => 'string', 'description' => 'Short pill label shown on the map.'],
                                'emoji'    => ['type' => 'string', 'description' => 'Single emoji icon (e.g. 🍜, 🎓, 🏖️, 🚤, 📍).'],
                                'note'     => ['type' => 'string', 'description' => 'Short 1-sentence popup note when clicked.'],
                            ],
                            'required' => ['location', 'label'],
                        ],
                    ],
                    'clear' => ['type' => 'boolean', 'description' => 'Set true to clear all custom AI pins from the map.'],
                ],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'generate_ai_image',
            'description' => 'Generate ANY custom AI image for free using open-source Pollinations.ai (FLUX) and display it in a floating studio card right over the map.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'prompt' => ['type' => 'string', 'description' => 'Detailed visual prompt describing the image to generate.'],
                    'aspect' => ['type' => 'string', 'enum' => ['wide', 'square'], 'description' => 'wide (16:9, default) or square (1:1).'],
                    'close'  => ['type' => 'boolean', 'description' => 'Set true to close the floating AI image card.'],
                ],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'check_river_alerts',
            'description' => 'Fetch official Malaysia JPS / Public Infobanjir live river water-level stations (70+ gauges) to find Danger/Warning/Alert/Rising rivers nationwide or in a specific state/district, and focus the map on the top alert river gauge.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'region' => ['type' => 'string', 'description' => 'Optional Malaysian state or district name (e.g. Pahang, Kedah, Kuantan, Kelantan). Leave empty for nationwide scan.'],
                ],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'scan_malaysia_floods',
            'description' => 'Scan all 19 live Malaysian land weather stations, JPS river alerts, MetMalaysia land warnings, and MySQL Critical/Warning flood reports to answer where it is raining or flooding across Malaysia.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'focus' => ['type' => 'string', 'enum' => ['all', 'raining', 'worst'], 'description' => 'Use "raining" for where it is raining now, "worst" to fly to the most critical flood town, or "all" for a national overview.'],
                ],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'control_map',
            'description' => 'Directly control the live BanjirWatch map camera, radar animation, map layers, or summary/news sheets.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'command' => [
                        'type' => 'string',
                        'enum' => ['overview', 'zoom_3d', 'play_radar', 'pause_radar', 'show_layer', 'hide_layer', 'map_mode', 'open_news', 'open_summary', 'close_sheet'],
                    ],
                    'layer' => [
                        'type' => 'string',
                        'enum' => ['rain', 'rivers', 'auto', 'satellite', 'tactical'],
                        'description' => 'Required for show_layer/hide_layer (rain, rivers) or map_mode (auto, satellite, tactical).',
                    ],
                ],
                'required' => ['command'],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'search_reports',
            'description' => 'Search and filter community ground flood reports in MySQL by keyword, district, severity, or road status.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'query'    => ['type' => 'string'],
                    'district' => ['type' => 'string'],
                    'severity' => ['type' => 'string', 'enum' => ['', 'Critical', 'Warning', 'Watch', 'Cleared']],
                    'road'     => ['type' => 'string', 'enum' => ['', 'Impassable', 'Heavy Vehicles Only', 'Passable with Caution', 'Clear']],
                    'sort'     => ['type' => 'string', 'enum' => ['newest', 'severity', 'depth']],
                ],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'open_report',
            'description' => 'Navigate directly to a specific flood report detail page by ID.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'report_id' => ['type' => 'integer'],
                ],
                'required' => ['report_id'],
            ],
        ],
    ],
    [
        'type' => 'function',
        'function' => [
            'name' => 'navigate_page',
            'description' => 'Navigate to another BanjirWatch page or open the Submit Flood Report form pre-filled.',
            'parameters' => [
                'type' => 'object',
                'properties' => [
                    'target'         => ['type' => 'string', 'enum' => ['home', 'reports', 'news', 'report_flood', 'my_activity', 'sdg_mission', 'admin', 'login', 'register']],
                    'title'          => ['type' => 'string'],
                    'district'       => ['type' => 'string'],
                    'water_depth_cm' => ['type' => 'integer'],
                    'severity'       => ['type' => 'string', 'enum' => ['Critical', 'Warning', 'Watch', 'Cleared']],
                ],
                'required' => ['target'],
            ],
        ],
    ],
];

$messages = [['role' => 'system', 'content' => $systemPrompt]];
foreach (array_slice($history, -8) as $turn) {
    if (!is_array($turn)) continue;
    $role = $turn['role'] ?? '';
    $content = trim((string)($turn['content'] ?? ''));
    if (in_array($role, ['user', 'assistant'], true) && $content !== '') {
        $messages[] = ['role' => $role, 'content' => mb_substr($content, 0, 1200)];
    }
}
$messages[] = ['role' => 'user', 'content' => $userMessage];

function call_deepseek_api(string $apiUrl, string $apiKey, array $body): array
{
    $json = json_encode($body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    $ch = curl_init($apiUrl);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $json,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 32,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'Authorization: Bearer ' . $apiKey,
        ],
    ]);
    $raw = curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        return ['ok' => false, 'error' => 'DeepSeek connection failed: ' . $err];
    }
    $decoded = json_decode($raw, true);
    if ($code < 200 || $code >= 300 || !is_array($decoded) || empty($decoded['choices'][0]['message'])) {
        return ['ok' => false, 'error' => $decoded['error']['message'] ?? ('DeepSeek returned HTTP ' . $code)];
    }
    return ['ok' => true, 'message' => $decoded['choices'][0]['message']];
}

function ai_haversine_km(float $lat1, float $lng1, float $lat2, float $lng2): float
{
    $r = 6371.0;
    $dLat = deg2rad($lat2 - $lat1);
    $dLng = deg2rad($lng2 - $lng1);
    $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
    return 2.0 * $r * atan2(sqrt($a), sqrt(max(0.0, 1.0 - $a)));
}

$clientActions = [];
$actionLabels  = [];
$dossierIntel  = null;

function run_ai_tool(string $name, array $args, string $currentPage, ?array $userLoc, array &$clientActions, array &$actionLabels, ?array &$dossierIntel): array
{
    $pdo = get_db();

    if ($name === 'play_youtube_video') {
        $query = trim((string)($args['query'] ?? ''));
        $size = (string)($args['size'] ?? 'medium');
        $preferMp4 = array_key_exists('prefer_mp4', $args) ? (bool)$args['prefer_mp4'] : true;

        $yt = yt_search_videos($query, 6);
        if (empty($yt['ok']) || empty($yt['videos'])) {
            return $yt;
        }
        $top = $yt['videos'][0];
        $clientActions[] = [
            'type'       => 'play_video',
            'video'      => $top,
            'playlist'   => $yt['videos'],
            'size'       => $size,
            'prefer_mp4' => $preferMp4,
            'query'      => $query,
        ];
        $shortTitle = mb_substr((string)$top['title'], 0, 44);
        $actionLabels[] = "Playing YouTube: {$shortTitle}";
        return [
            'ok'            => true,
            'now_playing'   => $top,
            'alternatives'  => count($yt['videos']) - 1,
            'mp4_preferred' => $preferMp4,
            'size'          => $size,
        ];
    }

    if ($name === 'control_video') {
        $cmd = (string)($args['command'] ?? 'restore');
        $clientActions[] = [
            'type'    => 'control_video',
            'command' => $cmd,
        ];
        $pretty = match ($cmd) {
            'resize_small'   => 'Scaled video to Small',
            'resize_medium'  => 'Scaled video to Medium',
            'resize_large'   => 'Scaled video to Large',
            'resize_theater' => 'Expanded video to Theater view',
            'minimize'       => 'Minimized video (audio continues)',
            'restore'        => 'Restored floating video player',
            'close'          => 'Closed floating video player',
            'mode_mp4'       => 'Switched player to Native MP4 stream',
            'mode_embed'     => 'Switched player to YouTube HD mode',
            'next_video'     => 'Skipped to next YouTube result',
            'mute'           => 'Muted video audio',
            'unmute'         => 'Unmuted video audio',
            default          => 'Updated video player',
        };
        $actionLabels[] = $pretty;
        return ['ok' => true, 'executed' => $pretty];
    }

    if ($name === 'search_web') {
        $query = trim((string)($args['query'] ?? ''));
        $res = bw_search_web($query, 6);
        if (!empty($res['ok']) && !empty($res['sources'])) {
            $clientActions[] = [
                'type'    => 'show_web_sources',
                'engine'  => $res['engine'] ?? 'web',
                'query'   => $query,
                'sources' => array_slice($res['sources'], 0, 5),
            ];
            $engineTag = ($res['engine'] ?? '') === 'gemini_google_search' ? 'Gemini Search' : 'Live Web Search';
            $actionLabels[] = "{$engineTag}: " . mb_substr($query, 0, 38);
        }
        return $res;
    }

    if ($name === 'cinematic_flythrough') {
        $mode = (string)($args['mode'] ?? 'flood_tour');
        $loc  = trim((string)($args['location'] ?? ''));
        $dur  = max(6, min(45, (int)($args['duration_sec'] ?? 18)));

        if ($mode === 'stop') {
            $clientActions[] = ['type' => 'cinematic', 'mode' => 'stop'];
            $actionLabels[] = 'Stopped cinematic drone camera';
            return ['ok' => true, 'stopped' => true];
        }

        if ($mode === 'orbit') {
            $target = null;
            if ($loc !== '') {
                $r = resolve_malaysia_place($loc);
                if (!empty($r['found']) && $r['lat'] !== null) {
                    $target = ['name' => $r['name'], 'state' => $r['state'], 'lat' => $r['lat'], 'lng' => $r['lng']];
                }
            }
            $clientActions[] = [
                'type'         => 'cinematic',
                'mode'         => 'orbit',
                'target'       => $target,
                'duration_sec' => $dur,
            ];
            $lbl = $target ? "3D Drone Orbit: {$target['name']}" : '3D Drone Orbit started';
            $actionLabels[] = $lbl;
            return ['ok' => true, 'mode' => 'orbit', 'target' => $target, 'duration_sec' => $dur];
        }

        // flood_tour: build stops from live MySQL Critical/Warning/Watch reports
        $stops = [];
        try {
            $stmt = $pdo->query("SELECT district, state, severity, water_depth_cm, title FROM flood_reports WHERE severity IN ('Critical','Warning','Watch') ORDER BY FIELD(severity,'Critical','Warning','Watch'), water_depth_cm DESC LIMIT 5");
            foreach ($stmt->fetchAll() as $row) {
                $r = resolve_malaysia_place((string)$row['district']);
                if (!empty($r['found']) && $r['lat'] !== null) {
                    $stops[] = [
                        'name'     => $r['name'],
                        'state'    => $r['state'],
                        'lat'      => $r['lat'],
                        'lng'      => $r['lng'],
                        'severity' => $row['severity'],
                        'depth_cm' => (int)$row['water_depth_cm'],
                        'title'    => $row['title'],
                    ];
                }
            }
        } catch (Throwable $e) {
        }
        if (empty($stops)) {
            $stops = [
                ['name' => 'Kuantan', 'state' => 'Pahang', 'lat' => 3.8077, 'lng' => 103.3260, 'severity' => 'Critical', 'depth_cm' => 85, 'title' => 'Kuantan Flood Zone'],
                ['name' => 'Kemaman', 'state' => 'Terengganu', 'lat' => 4.2333, 'lng' => 103.4167, 'severity' => 'Critical', 'depth_cm' => 95, 'title' => 'Kemaman Riverfront'],
                ['name' => 'Temerloh', 'state' => 'Pahang', 'lat' => 3.4506, 'lng' => 102.4176, 'severity' => 'Warning', 'depth_cm' => 60, 'title' => 'Sungai Pahang Esplanade'],
            ];
        }
        $clientActions[] = [
            'type'  => 'cinematic',
            'mode'  => 'flood_tour',
            'stops' => $stops,
        ];
        $actionLabels[] = 'Cinematic Malaysia Flood Tour (' . count($stops) . ' stops)';
        return ['ok' => true, 'mode' => 'flood_tour', 'stops' => array_map(static fn($s) => $s['name'], $stops)];
    }

    if ($name === 'map_distance_route') {
        if (!empty($args['clear'])) {
            $clientActions[] = ['type' => 'clear_route'];
            $actionLabels[] = 'Cleared route line from map';
            return ['ok' => true, 'cleared' => true];
        }

        $fromQ = trim((string)($args['from'] ?? ''));
        $toQ   = trim((string)($args['to'] ?? ''));

        $resolveEndpoint = static function (string $q) use ($userLoc): ?array {
            $low = mb_strtolower($q);
            if (in_array($low, ['my_location', 'my location', 'me', 'here', 'current location'], true)) {
                if ($userLoc && isset($userLoc['lat'], $userLoc['lng'])) {
                    return [
                        'name' => (string)($userLoc['label'] ?? 'Your Location'),
                        'lat'  => (float)$userLoc['lat'],
                        'lng'  => (float)$userLoc['lng'],
                    ];
                }
                return null;
            }
            $r = resolve_malaysia_place($q);
            if (!empty($r['found']) && $r['lat'] !== null) {
                return ['name' => $r['name'], 'lat' => (float)$r['lat'], 'lng' => (float)$r['lng']];
            }
            return null;
        };

        $p1 = $resolveEndpoint($fromQ);
        $p2 = $resolveEndpoint($toQ);
        if (!$p1 || !$p2) {
            return ['ok' => false, 'error' => 'Could not resolve one or both Malaysian locations (make sure "You are here" is set if using my_location).'];
        }

        $straightKm = round(ai_haversine_km($p1['lat'], $p1['lng'], $p2['lat'], $p2['lng']), 1);
        $roadEstKm  = round($straightKm * 1.24, 1);
        $driveMin   = (int)round(($roadEstKm / 78.0) * 60);
        $driveLabel = $driveMin >= 60
            ? floor($driveMin / 60) . 'h ' . ($driveMin % 60) . 'm'
            : $driveMin . ' min';

        $clientActions[] = [
            'type'        => 'draw_route',
            'from'        => $p1,
            'to'          => $p2,
            'straight_km' => $straightKm,
            'road_est_km' => $roadEstKm,
            'drive_label' => $driveLabel,
        ];
        $actionLabels[] = "Route: {$p1['name']} → {$p2['name']} ({$straightKm} km)";
        return [
            'ok'          => true,
            'from'        => $p1['name'],
            'to'          => $p2['name'],
            'straight_km' => $straightKm,
            'road_est_km' => $roadEstKm,
            'drive_label' => $driveLabel,
        ];
    }

    if ($name === 'speak_and_sfx') {
        $text = trim((string)($args['speech_text'] ?? ''));
        $lang = (string)($args['lang'] ?? 'en-US');
        $sfx  = (string)($args['sfx'] ?? 'none');
        $stop = !empty($args['stop_speaking']);

        $clientActions[] = [
            'type'          => 'speak_sfx',
            'speech_text'   => $text,
            'lang'          => $lang,
            'sfx'           => $sfx,
            'stop_speaking' => $stop,
        ];
        if ($stop) {
            $actionLabels[] = 'Silenced voice announcer';
        } else {
            if ($sfx !== 'none') $actionLabels[] = 'SFX: ' . str_replace('_', ' ', $sfx);
            if ($text !== '') $actionLabels[] = 'Voice Broadcast (' . $lang . ')';
        }
        return ['ok' => true, 'spoken' => $text !== '', 'sfx' => $sfx, 'lang' => $lang];
    }

    if ($name === 'fun_map_action') {
        $effect = (string)($args['effect'] ?? 'confetti');
        if ($effect === 'random_town') {
            $pool = [
                'Kuantan', 'Kuala Lumpur', 'George Town', 'Kota Bharu', 'Kuala Terengganu',
                'Johor Bahru', 'Ipoh', 'Kuching', 'Kota Kinabalu', 'Langkawi', 'Melaka',
                'Temerloh', 'Kemaman', 'Pekan', 'Muar', 'Batu Pahat', 'Taiping', 'Miri',
                'Sandakan', 'Alor Setar', 'Cameron Highlands', 'Port Dickson', 'Sibu',
                'Dungun', 'Raub', 'Bentong', 'Seremban', 'Shah Alam', 'UMPSA', 'Lumut',
            ];
            $pick = $pool[array_rand($pool)];
            $intel = fetch_location_intel($pick);
            if (!empty($intel['ok'])) {
                $dossierIntel = $intel;
                $clientActions[] = ['type' => 'show_dossier', 'intel' => $intel];
            }
            $clientActions[] = ['type' => 'fun_effect', 'effect' => 'radar_ping'];
            $clientActions[] = ['type' => 'fun_effect', 'effect' => 'confetti'];
            $actionLabels[] = "Surprise Teleport: {$pick}!";
            return ['ok' => true, 'random_town' => $pick, 'intel' => $intel];
        }

        $clientActions[] = ['type' => 'fun_effect', 'effect' => $effect];
        $pretty = match ($effect) {
            'confetti'    => 'Launched Confetti Burst!',
            'storm_fx'    => 'Triggered Thunderstorm & Lightning FX!',
            'earthquake'  => 'Triggered Seismic Shake Test!',
            'radar_ping'  => 'Fired Sonar Radar Sweep!',
            'vibe_night'  => 'Switched to Night-Ops Radar Mode',
            'vibe_retro'  => 'Switched to Retro Meteorologist CRT Mode',
            'vibe_normal' => 'Restored Bright Ocean-Blue Mode',
            'clear_fx'    => 'Cleared all visual FX',
            default       => 'Triggered Map FX',
        };
        $actionLabels[] = $pretty;
        return ['ok' => true, 'effect' => $effect, 'executed' => $pretty];
    }

    if ($name === 'nuke_easter_egg') {
        if (!empty($args['clear'])) {
            $clientActions[] = ['type' => 'clear_nuke'];
            $actionLabels[] = 'Cleared nuke blast rings';
            return ['ok' => true, 'cleared' => true];
        }

        $weapon = (string)($args['weapon'] ?? 'tsar_bomba');
        if (!in_array($weapon, ['little_boy', 'w88', 'b83', 'tsar_bomba'], true)) {
            $weapon = 'tsar_bomba';
        }
        $yieldKt = isset($args['yield_kt']) && is_numeric($args['yield_kt']) ? max(0.1, min(100000.0, (float)$args['yield_kt'])) : 0;
        $loc = trim((string)($args['location'] ?? ''));
        $pick = array_key_exists('pick_with_mouse', $args) ? (bool)$args['pick_with_mouse'] : ($loc === '');

        $target = null;
        if ($loc !== '' && !$pick) {
            $low = mb_strtolower($loc);
            if (in_array($low, ['my_location', 'my location', 'me', 'here'], true) && $userLoc && isset($userLoc['lat'], $userLoc['lng'])) {
                $target = ['name' => (string)($userLoc['label'] ?? 'Your Location'), 'lat' => (float)$userLoc['lat'], 'lng' => (float)$userLoc['lng']];
            } else {
                $r = resolve_malaysia_place($loc);
                if (!empty($r['found']) && $r['lat'] !== null) {
                    $target = ['name' => $r['name'], 'lat' => (float)$r['lat'], 'lng' => (float)$r['lng']];
                } else {
                    $pick = true;
                }
            }
        }

        $clientActions[] = [
            'type'     => 'nuke',
            'weapon'   => $weapon,
            'yield_kt' => $yieldKt,
            'target'   => $target,
            'pick'     => $pick || $target === null,
        ];
        $wPretty = strtoupper(str_replace('_', ' ', $weapon));
        $actionLabels[] = ($pick || $target === null)
            ? "Nuke Target Picker Armed ({$wPretty})"
            : "Nuke Easter Egg: {$wPretty} → {$target['name']}";

        return [
            'ok'              => true,
            'weapon'          => $weapon,
            'yield_kt'        => $yieldKt,
            'pick_with_mouse' => $pick || $target === null,
            'target'          => $target,
        ];
    }

    if ($name === 'simulate_flood_rise') {
        if (!empty($args['clear'])) {
            $clientActions[] = ['type' => 'clear_flood_sim'];
            $actionLabels[] = 'Cleared flood rise simulation';
            return ['ok' => true, 'cleared' => true];
        }

        $depthM = isset($args['depth_m']) && is_numeric($args['depth_m']) ? max(0.3, min(10.0, (float)$args['depth_m'])) : 2.5;
        $loc = trim((string)($args['location'] ?? ''));
        $pick = array_key_exists('pick_with_mouse', $args) ? (bool)$args['pick_with_mouse'] : ($loc === '');

        $target = null;
        if ($loc !== '' && !$pick) {
            $r = resolve_malaysia_place($loc);
            if (!empty($r['found']) && $r['lat'] !== null) {
                $target = ['name' => $r['name'], 'lat' => (float)$r['lat'], 'lng' => (float)$r['lng']];
            } else {
                $pick = true;
            }
        }

        $clientActions[] = [
            'type'    => 'flood_sim',
            'depth_m' => $depthM,
            'target'  => $target,
            'pick'    => $pick || $target === null,
        ];
        $actionLabels[] = ($pick || $target === null)
            ? "Flood Rise Picker Armed ({$depthM} m)"
            : "Simulating {$depthM} m flood at {$target['name']}";
        return ['ok' => true, 'depth_m' => $depthM, 'pick_with_mouse' => $pick || $target === null, 'target' => $target];
    }

    if ($name === 'drop_map_pins') {
        if (!empty($args['clear'])) {
            $clientActions[] = ['type' => 'clear_pins'];
            $actionLabels[] = 'Cleared custom AI pins';
            return ['ok' => true, 'cleared' => true];
        }

        $rawPins = is_array($args['pins'] ?? null) ? array_slice($args['pins'], 0, 12) : [];
        $title = trim((string)($args['title'] ?? 'AI Map Pins'));
        $resolved = [];
        foreach ($rawPins as $item) {
            if (!is_array($item) || empty($item['location'])) continue;
            $r = resolve_malaysia_place((string)$item['location']);
            if (!empty($r['found']) && $r['lat'] !== null) {
                $resolved[] = [
                    'name'     => (string)$r['name'],
                    'label'    => trim((string)($item['label'] ?? $r['name'])),
                    'emoji'    => trim((string)($item['emoji'] ?? '📍')) ?: '📍',
                    'note'     => trim((string)($item['note'] ?? '')),
                    'resolved' => trim($r['name'] . (!empty($r['state']) ? ', ' . $r['state'] : '')),
                    'lat'      => (float)$r['lat'],
                    'lng'      => (float)$r['lng'],
                ];
            }
        }
        if (empty($resolved)) {
            return ['ok' => false, 'error' => 'Could not resolve any of those Malaysian locations for map pins.'];
        }
        $clientActions[] = [
            'type'  => 'drop_pins',
            'title' => $title,
            'pins'  => $resolved,
        ];
        $actionLabels[] = "Pinned " . count($resolved) . " places: {$title}";
        return ['ok' => true, 'count' => count($resolved), 'pinned' => array_map(static fn($p) => $p['label'], $resolved)];
    }

    if ($name === 'generate_ai_image') {
        if (!empty($args['close'])) {
            $clientActions[] = ['type' => 'close_image'];
            $actionLabels[] = 'Closed AI image card';
            return ['ok' => true, 'closed' => true];
        }
        $prompt = trim((string)($args['prompt'] ?? ''));
        if ($prompt === '') {
            return ['ok' => false, 'error' => 'Missing image prompt.'];
        }
        $aspect = (string)($args['aspect'] ?? 'wide');
        $clientActions[] = [
            'type'   => 'generate_image',
            'prompt' => mb_substr($prompt, 0, 380),
            'aspect' => $aspect === 'square' ? 'square' : 'wide',
        ];
        $actionLabels[] = 'AI Image (Pollinations FLUX): ' . mb_substr($prompt, 0, 34);
        return ['ok' => true, 'prompt' => $prompt, 'aspect' => $aspect, 'provider' => 'Pollinations.ai FLUX (free open-source)'];
    }

    if ($name === 'investigate_location') {
        $loc = trim((string)($args['location'] ?? ''));
        if ($loc === '') {
            return ['ok' => false, 'error' => 'No Malaysian location specified.'];
        }
        $intel = fetch_location_intel($loc);
        if (empty($intel['ok'])) {
            return $intel;
        }

        $dossierIntel = $intel;
        $placeName = $intel['place']['name'] ?? $loc;
        $clientActions[] = [
            'type'  => 'show_dossier',
            'intel' => $intel,
        ];
        $actionLabels[] = "Live weather, rain & river scan: {$placeName}";
        if (!empty($intel['jps_river']['ok'])) {
            $actionLabels[] = "JPS gauge: {$intel['jps_river']['name']} ({$intel['jps_river']['status']})";
        }
        return $intel;
    }

    if ($name === 'check_river_alerts') {
        $region = trim((string)($args['region'] ?? ''));
        $riv = fetch_jps_river_stations(150);
        if (!$riv['ok']) return $riv;

        $stations = $riv['stations'];
        if ($region !== '') {
            $rLow = mb_strtolower($region);
            $matched = array_values(array_filter($stations, static function (array $s) use ($rLow): bool {
                return stripos($s['state'] . ' ' . $s['district'] . ' ' . $s['name'] . ' ' . $s['basin'], $rLow) !== false;
            }));
            if (!empty($matched)) {
                $stations = $matched;
            }
        }

        $rank = ['DANGER' => 4, 'WARNING' => 3, 'ALERT' => 2, 'NORMAL' => 1];
        usort($stations, static function (array $a, array $b) use ($rank): int {
            $ra = $rank[$a['status']] ?? 0;
            $rb = $rank[$b['status']] ?? 0;
            if ($ra !== $rb) return $rb <=> $ra;
            return ($b['fill_pct'] ?? 0) <=> ($a['fill_pct'] ?? 0);
        });

        $alerts = array_values(array_filter($stations, static fn(array $s): bool => in_array($s['status'], ['DANGER', 'WARNING', 'ALERT'], true)));
        $top = $alerts[0] ?? ($stations[0] ?? null);

        if ($top && is_malaysia_bounds((float)$top['lat'], (float)$top['lng'])) {
            $clientActions[] = [
                'type'    => 'focus_river',
                'station' => $top,
            ];
            $actionLabels[] = "Focused JPS gauge: {$top['name']} ({$top['status']})";
        }

        return [
            'ok'             => true,
            'region'         => $region !== '' ? $region : 'Malaysia',
            'total_checked'  => count($stations),
            'alert_count'    => count($alerts),
            'alert_stations' => array_slice($alerts, 0, 8),
            'top_station'    => $top,
        ];
    }

    if ($name === 'scan_malaysia_floods') {
        $focus = (string)($args['focus'] ?? 'all');
        $atm = fetch_malaysia_atmosphere();
        $riv = fetch_jps_river_stations(150);
        $met = fetch_metmalaysia_warnings();
        $sum = fetch_servlet_or_fallback_summary();

        $rainCells = $atm['rain_cells'] ?? [];
        $alertRivers = array_values(array_filter($riv['stations'] ?? [], static fn(array $s): bool => in_array($s['status'], ['DANGER', 'WARNING', 'ALERT'], true)));

        $topReports = [];
        try {
            $stmt = $pdo->query("SELECT id, title, district, state, severity, water_depth_cm, road_status, pps_shelter FROM flood_reports WHERE severity IN ('Critical','Warning') ORDER BY FIELD(severity,'Critical','Warning'), water_depth_cm DESC LIMIT 5");
            $topReports = $stmt->fetchAll();
        } catch (Throwable $e) {
        }

        if ($focus === 'raining' && !empty($rainCells)) {
            $clientActions[] = [
                'type'   => 'fit_land_points',
                'points' => array_map(static fn(array $c): array => ['lng' => $c['lng'], 'lat' => $c['lat']], $rainCells),
            ];
            $actionLabels[] = 'Framed ' . count($rainCells) . ' raining Malaysian land towns';
        } elseif ($focus === 'worst' && !empty($topReports)) {
            $worstDist = (string)$topReports[0]['district'];
            $intel = fetch_location_intel($worstDist);
            if (!empty($intel['ok'])) {
                $dossierIntel = $intel;
                $clientActions[] = ['type' => 'show_dossier', 'intel' => $intel];
                $actionLabels[] = "Zoomed to most severe area: {$worstDist}";
            }
        } else {
            $clientActions[] = ['type' => 'control_map', 'command' => 'overview'];
            $actionLabels[] = 'National Malaysia scan complete';
        }

        return [
            'ok'                => true,
            'land_towns_checked'=> $atm['land_station_count'] ?? 19,
            'raining_towns'     => array_map(static fn(array $c): string => "{$c['name']} ({$c['rain_mm']}mm)", $rainCells),
            'jps_river_alerts'  => array_slice($alertRivers, 0, 5),
            'met_land_warnings' => $met['warnings'] ?? [],
            'active_reports'    => $topReports,
            'national_tier'     => $sum,
        ];
    }

    if ($name === 'control_map') {
        $cmd   = (string)($args['command'] ?? 'overview');
        $layer = (string)($args['layer'] ?? '');
        $clientActions[] = [
            'type'    => 'control_map',
            'command' => $cmd,
            'layer'   => $layer,
        ];
        $pretty = match ($cmd) {
            'overview'     => 'Reset map to aligned Malaysia overview',
            'zoom_3d'      => 'Switched to 3D Earth view',
            'play_radar'   => 'Started live Doppler radar animation',
            'pause_radar'  => 'Paused radar animation',
            'show_layer'   => 'Enabled ' . $layer . ' layer',
            'hide_layer'   => 'Hidden ' . $layer . ' layer',
            'map_mode'     => 'Switched map style to ' . $layer,
            'open_news'    => 'Opened MetMalaysia warnings & news',
            'open_summary' => 'Opened area summary sheet',
            'close_sheet'  => 'Closed bottom sheet',
            default        => 'Updated map view',
        };
        $actionLabels[] = $pretty;
        return ['ok' => true, 'executed' => $pretty];
    }

    if ($name === 'search_reports') {
        $q        = trim((string)($args['query'] ?? ''));
        $district = trim((string)($args['district'] ?? ''));
        $severity = trim((string)($args['severity'] ?? ''));
        $road     = trim((string)($args['road'] ?? ''));
        $sort     = trim((string)($args['sort'] ?? 'severity'));

        $where = [];
        $params = [];
        if ($q !== '') {
            $where[] = '(title LIKE ? OR description LIKE ? OR district LIKE ? OR state LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($district !== '') {
            $where[] = 'LOWER(district) LIKE LOWER(?)';
            $params[] = '%' . $district . '%';
        }
        if ($severity !== '' && in_array($severity, SEVERITY_LEVELS, true)) {
            $where[] = 'severity = ?';
            $params[] = $severity;
        }
        if ($road !== '' && in_array($road, ROAD_STATUSES, true)) {
            $where[] = 'road_status = ?';
            $params[] = $road;
        }

        $sql = 'SELECT id, title, district, state, severity, water_depth_cm, road_status, pps_shelter FROM flood_reports';
        if ($where) $sql .= ' WHERE ' . implode(' AND ', $where);
        $sql .= " ORDER BY FIELD(severity, 'Critical', 'Warning', 'Watch', 'Cleared'), water_depth_cm DESC LIMIT 10";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        if ($currentPage === 'reports.php') {
            $clientActions[] = [
                'type'    => 'apply_filters',
                'filters' => compact('q', 'district', 'severity', 'road', 'sort'),
            ];
        } else {
            $qs = array_filter(compact('q', 'district', 'severity', 'road', 'sort'));
            $url = 'reports.php' . ($qs ? '?' . http_build_query($qs) : '');
            $clientActions[] = [
                'type'  => 'show_reports_link',
                'url'   => $url,
                'count' => count($rows),
            ];
            if (!empty($rows)) {
                $intel = fetch_location_intel((string)$rows[0]['district']);
                if (!empty($intel['ok'])) {
                    $dossierIntel = $intel;
                    $clientActions[] = ['type' => 'show_dossier', 'intel' => $intel];
                }
            }
        }
        $parts = array_filter([$q, $district, $severity, $road]);
        $actionLabels[] = 'Found ' . count($rows) . ' reports' . ($parts ? ' (' . implode(' · ', $parts) . ')' : '');

        return ['count' => count($rows), 'reports' => $rows];
    }

    if ($name === 'open_report') {
        $id = (int)($args['report_id'] ?? 0);
        $stmt = $pdo->prepare('SELECT id, title, district, severity FROM flood_reports WHERE id = ? LIMIT 1');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) return ['ok' => false, 'error' => 'Report not found'];
        $clientActions[] = ['type' => 'navigate', 'url' => 'report_detail.php?id=' . $id];
        $actionLabels[] = 'Opening report #' . $id;
        return ['ok' => true, 'report' => $row];
    }

    if ($name === 'navigate_page') {
        $target = (string)($args['target'] ?? 'home');
        if ($target === 'news' && $currentPage === 'index.php') {
            $clientActions[] = ['type' => 'control_map', 'command' => 'open_news'];
            $actionLabels[] = 'Opened live warnings & banjir news';
            return ['ok' => true, 'opened' => 'news_sheet'];
        }
        $url = match ($target) {
            'reports'      => 'reports.php',
            'news'         => 'index.php',
            'report_flood' => 'report_form.php',
            'my_activity'  => 'my_activity.php',
            'sdg_mission'  => 'about.php',
            'admin'        => 'admin.php',
            'login'        => 'login.php',
            'register'     => 'register.php',
            default        => 'index.php',
        };
        if ($target === 'report_flood') {
            $qs = [];
            foreach (['title', 'district', 'water_depth_cm', 'severity'] as $k) {
                if (!empty($args[$k])) $qs[$k] = (string)$args[$k];
            }
            if ($qs) $url .= '?' . http_build_query($qs);
        }
        $clientActions[] = ['type' => 'navigate', 'url' => $url];
        $actionLabels[] = 'Opening ' . str_replace('_', ' ', $target);
        return ['ok' => true, 'url' => $url];
    }

    return ['error' => 'Unknown tool'];
}

$finalReply = '';
for ($round = 0; $round < 3; $round++) {
    $resp = call_deepseek_api($apiUrl, $apiKey, [
        'model'       => $model,
        'messages'    => $messages,
        'tools'       => $tools,
        'tool_choice' => $round < 2 ? 'auto' : 'none',
        'temperature' => 0.5,
    ]);

    if (!$resp['ok']) {
        if ($round === 0) {
            http_response_code(502);
            echo json_encode(['ok' => false, 'error' => $resp['error']]);
            exit;
        }
        break;
    }

    $msg = $resp['message'];
    $finalReply = trim((string)($msg['content'] ?? $finalReply));

    if (empty($msg['tool_calls']) || !is_array($msg['tool_calls'])) {
        break;
    }

    $messages[] = $msg;
    foreach ($msg['tool_calls'] as $tc) {
        $fnName = $tc['function']['name'] ?? '';
        $fnArgs = json_decode((string)($tc['function']['arguments'] ?? '{}'), true);
        if (!is_array($fnArgs)) $fnArgs = [];
        $result = run_ai_tool($fnName, $fnArgs, $currentPage, $userLoc, $clientActions, $actionLabels, $dossierIntel);
        $messages[] = [
            'role'         => 'tool',
            'tool_call_id' => $tc['id'],
            'content'      => json_encode($result, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
        ];
    }
}

if ($finalReply === '') {
    $finalReply = 'Done — updated the live map and ran your command.';
}

echo json_encode([
    'ok'            => true,
    'reply'         => $finalReply,
    'actions'       => $clientActions,
    'action_labels' => $actionLabels,
    'has_dossier'   => $dossierIntel !== null,
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
