<?php
/**
 * BanjirWatch HTTP 206 Byte-Range MP4 Streamer
 * Streams cached YouTube MP4 files cleanly to native HTML5 <video controls autoplay> with full seeking & audio.
 */

$videoId = trim((string)($_GET['v'] ?? ''));
if (!preg_match('/^[a-zA-Z0-9_-]{11}$/', $videoId)) {
    http_response_code(400);
    header('Content-Type: text/plain');
    echo 'Invalid video ID';
    exit;
}

$file = rtrim(sys_get_temp_dir(), '/\\') . DIRECTORY_SEPARATOR . 'banjirwatch_yt_mp4' . DIRECTORY_SEPARATOR . $videoId . '.mp4';
if (!is_file($file)) {
    require_once __DIR__ . '/youtube.php';
    $res = yt_cache_mp4($videoId);
    if (empty($res['ok']) || !is_file($file)) {
        http_response_code(404);
        header('Content-Type: text/plain');
        echo 'MP4 stream unavailable';
        exit;
    }
}

$size = filesize($file);
if ($size === false || $size <= 0) {
    http_response_code(404);
    exit;
}

$start = 0;
$end = $size - 1;
$length = $size;

header('Content-Type: video/mp4');
header('Accept-Ranges: bytes');
header('Cache-Control: public, max-age=1800');

if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/i', (string)$_SERVER['HTTP_RANGE'], $m)) {
    if ($m[1] === '' && $m[2] !== '') {
        $suffix = (int)$m[2];
        $start = max(0, $size - $suffix);
        $end = $size - 1;
    } else {
        if ($m[1] !== '') {
            $start = (int)$m[1];
        }
        if ($m[2] !== '') {
            $end = (int)$m[2];
        }
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header("Content-Range: bytes */{$size}");
        exit;
    }
    $end = min($end, $size - 1);
    $length = $end - $start + 1;
    http_response_code(206);
    header("Content-Range: bytes {$start}-{$end}/{$size}");
}

header("Content-Length: {$length}");

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'HEAD') {
    exit;
}

$fp = fopen($file, 'rb');
if ($fp === false) {
    http_response_code(500);
    exit;
}

@set_time_limit(0);
fseek($fp, $start);
$remaining = $length;
$chunkSize = 65536;
while ($remaining > 0 && !feof($fp) && !connection_aborted()) {
    $read = min($chunkSize, $remaining);
    $buf = fread($fp, $read);
    if ($buf === false || $buf === '') {
        break;
    }
    echo $buf;
    flush();
    $remaining -= strlen($buf);
}
fclose($fp);
