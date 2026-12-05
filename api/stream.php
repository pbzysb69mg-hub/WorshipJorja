<?php
// Streams a private video, but only for a valid unlock token. Supports HTTP Range (seeking).
declare(strict_types=1);
require __DIR__ . '/../private/lib.php';
require __DIR__ . '/../private/members.php';

function deny(int $code, string $msg): never {
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $msg;
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'HEAD') { deny(405, 'Method not allowed.'); }

try {
    $unlock = unlock_by_token((string)($_GET['t'] ?? ''));
    $video = $unlock ? video_find((string)$unlock['video_id']) : null;
    if (!$video) {
        $vid = (string)($_GET['id'] ?? '');
        if ($vid !== '' && is_owner()) {
            $video = video_find($vid);
        }
    }
} catch (Throwable $ex) {
    error_log('stream db error: ' . $ex->getMessage());
    deny(500, 'Something went wrong.');
}
if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }
$path = $video ? video_path($video) : '';
if (!$video || !is_file($path)) { deny(403, 'This link is not valid.'); }

$size = filesize($path);
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = ['mp4' => 'video/mp4', 'm4v' => 'video/mp4', 'webm' => 'video/webm', 'mov' => 'video/quicktime'][$ext] ?? 'application/octet-stream';
$start = 0;
$end = $size - 1;
$status = 200;

if (isset($_SERVER['HTTP_RANGE'])) {
    if (!preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $m) || ($m[1] === '' && $m[2] === '')) {
        header('Content-Range: bytes */' . $size);
        deny(416, 'Bad range.');
    }
    if ($m[1] === '') {                       // suffix range: last N bytes
        $n = (int)$m[2];
        if ($n <= 0) { header('Content-Range: bytes */' . $size); deny(416, 'Bad range.'); }
        $start = max(0, $size - $n);
    } else {
        $start = (int)$m[1];
        if ($m[2] !== '') { $end = min($end, (int)$m[2]); }
    }
    if ($start > $end || $start >= $size) { header('Content-Range: bytes */' . $size); deny(416, 'Range not satisfiable.'); }
    $status = 206;
}

http_response_code($status);
header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
header('Content-Length: ' . ($end - $start + 1));
if ($status === 206) { header("Content-Range: bytes $start-$end/$size"); }
header('Cache-Control: private, max-age=0');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Content-Disposition: inline');
header('Referrer-Policy: no-referrer');
if ($method === 'HEAD') { exit; }

@set_time_limit(0);
$fh = fopen($path, 'rb');
if (!$fh) { exit; }
fseek($fh, $start);
$left = $end - $start + 1;
while ($left > 0 && !feof($fh) && !connection_aborted()) {
    $chunk = fread($fh, min(1048576, $left));
    if ($chunk === false || $chunk === '') { break; }
    echo $chunk;
    $left -= strlen($chunk);
    flush();
}
fclose($fh);
