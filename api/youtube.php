<?php
/**
 * BanjirWatch YouTube Search & Direct MP4 Resolver API
 * - Searches ANY YouTube video via fast server-side YouTube ytInitialData parsing (zero API key needed)
 * - Accepts direct YouTube URLs (watch, youtu.be, shorts, live, embed) or direct .mp4 URLs
 * - Resolves real progressive H.264+AAC MP4 streams via local yt-dlp (with automatic instant fallback to YouTube HD embed)
 */

require_once __DIR__ . '/../config.php';

if (!function_exists('extract_youtube_id')) {
    function extract_youtube_id(string $input): ?string
    {
        $s = trim($input);
        if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $s)) {
            return $s;
        }
        $patterns = [
            '/(?:youtube\.com\/watch\?[^#]*v=)([a-zA-Z0-9_-]{11})/i',
            '/(?:youtu\.be\/)([a-zA-Z0-9_-]{11})/i',
            '/(?:youtube\.com\/shorts\/)([a-zA-Z0-9_-]{11})/i',
            '/(?:youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/i',
            '/(?:youtube\.com\/live\/)([a-zA-Z0-9_-]{11})/i',
        ];
        foreach ($patterns as $rx) {
            if (preg_match($rx, $s, $m)) {
                return $m[1];
            }
        }
        return null;
    }

    function yt_shell_available(): bool
    {
        if (!function_exists('shell_exec')) {
            return false;
        }
        $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
        return !in_array('shell_exec', $disabled, true);
    }

    function yt_find_binary(string $name): ?string
    {
        if (!yt_shell_available()) {
            return null;
        }
        $isWin = PHP_OS_FAMILY === 'Windows';
        $candidates = [];
        if ($name === 'yt-dlp') {
            if ($isWin) {
                $candidates = [
                    'C:\\ProgramData\\chocolatey\\bin\\yt-dlp.exe',
                ];
                $userProfile = getenv('USERPROFILE') ?: '';
                if ($userProfile !== '') {
                    foreach (glob($userProfile . '\\AppData\\Local\\Python\\*\\Scripts\\yt-dlp.exe') ?: [] as $p) {
                        array_unshift($candidates, $p);
                    }
                    foreach (glob($userProfile . '\\AppData\\Local\\Programs\\Python\\*\\Scripts\\yt-dlp.exe') ?: [] as $p) {
                        array_unshift($candidates, $p);
                    }
                }
            } else {
                $candidates = ['/usr/local/bin/yt-dlp', '/usr/bin/yt-dlp'];
            }
        }
        foreach ($candidates as $path) {
            if (is_file($path)) {
                return $path;
            }
        }
        $lookupCmd = $isWin
            ? ('where ' . escapeshellarg($name) . ' 2>NUL')
            : ('command -v ' . escapeshellarg($name) . ' 2>/dev/null');
        $which = @shell_exec($lookupCmd);
        if (is_string($which) && trim($which) !== '') {
            $first = trim(explode("\n", str_replace("\r", '', $which))[0]);
            if (is_file($first)) {
                return $first;
            }
        }
        return null;
    }

    function yt_curl_get(string $url, int $timeout = 10): ?string
    {
        if (!function_exists('curl_init')) {
            $ctx = stream_context_create(['http' => ['timeout' => $timeout, 'ignore_errors' => true, 'user_agent' => 'BanjirWatchMY/1.0']]);
            $raw = @file_get_contents($url, false, $ctx);
            return is_string($raw) ? $raw : null;
        }
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_ENCODING       => '',
            CURLOPT_HTTPHEADER     => [
                'User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36',
                'Accept-Language: en-US,en;q=0.9',
            ],
        ]);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($raw === false || $code < 200 || $code >= 400) {
            return null;
        }
        return $raw;
    }

    function yt_collect_video_renderers(mixed $node, array &$out, int $limit = 6): void
    {
        if (count($out) >= $limit || !is_array($node)) {
            return;
        }
        if (isset($node['videoRenderer']) && is_array($node['videoRenderer'])) {
            $vr = $node['videoRenderer'];
            $vid = (string)($vr['videoId'] ?? '');
            if ($vid !== '' && preg_match('/^[a-zA-Z0-9_-]{11}$/', $vid) && !isset($out[$vid])) {
                $title = '';
                if (!empty($vr['title']['runs'][0]['text'])) {
                    $title = (string)$vr['title']['runs'][0]['text'];
                } elseif (!empty($vr['title']['simpleText'])) {
                    $title = (string)$vr['title']['simpleText'];
                }
                $channel = (string)($vr['ownerText']['runs'][0]['text']
                    ?? $vr['longBylineText']['runs'][0]['text']
                    ?? 'YouTube');
                $duration = (string)($vr['lengthText']['simpleText'] ?? 'LIVE');
                $views = (string)($vr['shortViewCountText']['simpleText']
                    ?? $vr['viewCountText']['simpleText']
                    ?? '');
                $out[$vid] = [
                    'video_id'  => $vid,
                    'title'     => $title !== '' ? $title : 'YouTube Video',
                    'channel'   => $channel,
                    'duration'  => $duration,
                    'views'     => $views,
                    'thumbnail' => "https://i.ytimg.com/vi/{$vid}/hqdefault.jpg",
                    'watch_url' => "https://www.youtube.com/watch?v={$vid}",
                    'embed_url' => "https://www.youtube.com/embed/{$vid}?autoplay=1&rel=0&modestbranding=1&enablejsapi=1",
                ];
            }
            return;
        }
        foreach ($node as $child) {
            if (is_array($child)) {
                yt_collect_video_renderers($child, $out, $limit);
                if (count($out) >= $limit) {
                    return;
                }
            }
        }
    }

    function yt_fetch_oembed(string $videoId): array
    {
        $url = 'https://www.youtube.com/oembed?format=json&url=' . rawurlencode("https://www.youtube.com/watch?v={$videoId}");
        $raw = yt_curl_get($url, 6);
        $d = $raw ? json_decode($raw, true) : null;
        return [
            'video_id'  => $videoId,
            'title'     => is_array($d) && !empty($d['title']) ? (string)$d['title'] : 'YouTube Video',
            'channel'   => is_array($d) && !empty($d['author_name']) ? (string)$d['author_name'] : 'YouTube',
            'duration'  => '',
            'views'     => '',
            'thumbnail' => "https://i.ytimg.com/vi/{$videoId}/hqdefault.jpg",
            'watch_url' => "https://www.youtube.com/watch?v={$videoId}",
            'embed_url' => "https://www.youtube.com/embed/{$videoId}?autoplay=1&rel=0&modestbranding=1&enablejsapi=1",
        ];
    }

    function yt_search_videos(string $query, int $limit = 6): array
    {
        $q = trim($query);
        if ($q === '') {
            return ['ok' => false, 'error' => 'Empty YouTube query', 'videos' => []];
        }

        // Direct MP4 URL support!
        if (preg_match('/^https?:\/\/.+\.(mp4|webm|ogg)(\?.*)?$/i', $q)) {
            $pathName = basename((string)(parse_url($q, PHP_URL_PATH) ?: 'Direct Video'));
            return [
                'ok'        => true,
                'source'    => 'direct_mp4',
                'query'     => $q,
                'direct_mp4'=> $q,
                'videos'    => [[
                    'video_id'  => 'direct',
                    'title'     => urldecode($pathName),
                    'channel'   => parse_url($q, PHP_URL_HOST) ?: 'Direct MP4',
                    'duration'  => 'MP4',
                    'views'     => '',
                    'thumbnail' => '',
                    'watch_url' => $q,
                    'embed_url' => '',
                    'mp4_url'   => $q,
                ]],
            ];
        }

        // Direct YouTube URL / Video ID support!
        $directId = extract_youtube_id($q);
        if ($directId !== null) {
            $meta = yt_fetch_oembed($directId);
            return [
                'ok'     => true,
                'source' => 'youtube_url',
                'query'  => $q,
                'videos' => [$meta],
            ];
        }

        // Fast live YouTube HTML search (ytInitialData)
        $searchUrl = 'https://www.youtube.com/results?search_query=' . rawurlencode($q);
        $html = yt_curl_get($searchUrl, 10);
        $videos = [];

        if ($html !== null) {
            if (preg_match('/var\s+ytInitialData\s*=\s*(\{.+?\});\s*<\/script>/s', $html, $m)
                || preg_match('/window\["ytInitialData"\]\s*=\s*(\{.+?\});/s', $html, $m)) {
                $json = json_decode($m[1], true);
                if (is_array($json)) {
                    yt_collect_video_renderers($json, $videos, $limit);
                }
            }
            // Lightweight regex fallback if ytInitialData layout shifts
            if (empty($videos) && preg_match_all('/"videoRenderer":\{"videoId":"([a-zA-Z0-9_-]{11})".*?"title":\{"runs":\[\{"text":"([^"]{1,160})"/s', $html, $matches, PREG_SET_ORDER)) {
                foreach (array_slice($matches, 0, $limit) as $row) {
                    $vid = $row[1];
                    if (isset($videos[$vid])) continue;
                    $title = json_decode('"' . $row[2] . '"') ?: $row[2];
                    $videos[$vid] = [
                        'video_id'  => $vid,
                        'title'     => (string)$title,
                        'channel'   => 'YouTube',
                        'duration'  => '',
                        'views'     => '',
                        'thumbnail' => "https://i.ytimg.com/vi/{$vid}/hqdefault.jpg",
                        'watch_url' => "https://www.youtube.com/watch?v={$vid}",
                        'embed_url' => "https://www.youtube.com/embed/{$vid}?autoplay=1&rel=0&modestbranding=1&enablejsapi=1",
                    ];
                }
            }
        }

        // Secondary fallback via yt-dlp flat search if HTML blocked
        if (empty($videos)) {
            $ytdlp = yt_find_binary('yt-dlp');
            if ($ytdlp !== null && yt_shell_available()) {
                $nullSink = PHP_OS_FAMILY === 'Windows' ? '2>NUL' : '2>/dev/null';
                $cmd = '"' . $ytdlp . '" --flat-playlist --no-warnings --print "%(id)s|||%(title)s|||%(channel)s|||%(duration_string)s" '
                    . escapeshellarg("ytsearch{$limit}:{$q}") . ' ' . $nullSink;
                $out = @shell_exec($cmd);
                if (is_string($out) && trim($out) !== '') {
                    foreach (explode("\n", str_replace("\r", '', trim($out))) as $line) {
                        $parts = explode('|||', $line);
                        $vid = trim($parts[0] ?? '');
                        if (preg_match('/^[a-zA-Z0-9_-]{11}$/', $vid) && !isset($videos[$vid])) {
                            $videos[$vid] = [
                                'video_id'  => $vid,
                                'title'     => trim($parts[1] ?? 'YouTube Video'),
                                'channel'   => trim($parts[2] ?? 'YouTube') ?: 'YouTube',
                                'duration'  => trim($parts[3] ?? ''),
                                'views'     => '',
                                'thumbnail' => "https://i.ytimg.com/vi/{$vid}/hqdefault.jpg",
                                'watch_url' => "https://www.youtube.com/watch?v={$vid}",
                                'embed_url' => "https://www.youtube.com/embed/{$vid}?autoplay=1&rel=0&modestbranding=1&enablejsapi=1",
                            ];
                        }
                    }
                }
            }
        }

        $list = array_values($videos);
        if (empty($list)) {
            return ['ok' => false, 'error' => "No YouTube videos found for \"{$q}\".", 'videos' => []];
        }

        return [
            'ok'     => true,
            'source' => 'youtube_search',
            'query'  => $q,
            'videos' => $list,
        ];
    }

    function yt_cache_mp4(string $videoId): array
    {
        if (!preg_match('/^[a-zA-Z0-9_-]{11}$/', $videoId)) {
            return ['ok' => false, 'error' => 'Invalid YouTube video ID'];
        }

        $cacheDir = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'banjirwatch_yt_mp4';
        if (!is_dir($cacheDir)) {
            @mkdir($cacheDir, 0777, true);
        }

        // Prune old cached files (> 12 files) so disk stays tiny
        $existing = glob($cacheDir . DIRECTORY_SEPARATOR . '*.mp4') ?: [];
        if (count($existing) > 12) {
            usort($existing, static fn($a, $b) => filemtime($a) <=> filemtime($b));
            foreach (array_slice($existing, 0, count($existing) - 10) as $old) {
                @unlink($old);
            }
        }

        $targetFile = $cacheDir . DIRECTORY_SEPARATOR . $videoId . '.mp4';
        if (is_file($targetFile) && filesize($targetFile) > 50000) {
            return [
                'ok'         => true,
                'cached'     => true,
                'video_id'   => $videoId,
                'size_bytes' => filesize($targetFile),
                'stream_url' => 'api/yt_stream.php?v=' . rawurlencode($videoId),
            ];
        }

        $ytdlp = yt_find_binary('yt-dlp');
        if ($ytdlp === null) {
            return ['ok' => false, 'error' => 'yt-dlp not available for direct MP4 extraction; use YouTube HD mode.'];
        }

        $watchUrl = "https://www.youtube.com/watch?v={$videoId}";
        $tmpPart = $cacheDir . DIRECTORY_SEPARATOR . $videoId . '.tmp.mp4';
        @unlink($tmpPart);

        // Try progressive H.264+AAC MP4 (format 18) via Android client — fast (~1-3s) & full audio!
        // Cap max file size at 45MB so long 2-hour streams gracefully fall back to instant YouTube HD Embed
        $cmd = '"' . $ytdlp . '" --no-playlist --no-warnings --max-filesize 45M'
            . ' --extractor-args "youtube:player_client=android"'
            . ' -f "18/best[ext=mp4][acodec!=none][vcodec!=none][filesize<45M]"'
            . ' -o ' . escapeshellarg($tmpPart)
            . ' ' . escapeshellarg($watchUrl) . ' 2>&1';

        @set_time_limit(45);
        $out = @shell_exec($cmd);

        if (is_file($tmpPart) && filesize($tmpPart) > 50000) {
            @rename($tmpPart, $targetFile);
            return [
                'ok'         => true,
                'cached'     => false,
                'video_id'   => $videoId,
                'size_bytes' => filesize($targetFile),
                'stream_url' => 'api/yt_stream.php?v=' . rawurlencode($videoId),
            ];
        }

        @unlink($tmpPart);
        return [
            'ok'       => false,
            'video_id' => $videoId,
            'error'    => 'Progressive MP4 stream unavailable for this clip — switched to instant YouTube HD player.',
            'detail'   => is_string($out) ? trim(mb_substr($out, 0, 220)) : '',
        ];
    }
}

if (basename((string)($_SERVER['SCRIPT_FILENAME'] ?? '')) === 'youtube.php') {
    header('Content-Type: application/json; charset=utf-8');
    $action = trim((string)($_GET['action'] ?? 'search'));
    if ($action === 'mp4') {
        $vid = trim((string)($_GET['v'] ?? ''));
        echo json_encode(yt_cache_mp4($vid), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        exit;
    }
    $q = trim((string)($_GET['q'] ?? ''));
    echo json_encode(yt_search_videos($q, 6), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}
