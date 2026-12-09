<?php
// Members-only Goon Chamber collage videos. ?id=<id>[&poster=1]  (HTTP Range supported for the video player)
// Files live in private/goonvids/ (web-denied folder), so this endpoint is the only way to fetch them.
declare(strict_types=1);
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
    $member = member_current();
    if (!$member) { deny(403, 'Members only. Please log in.'); }
} catch (Throwable $ex) {
    error_log('goon-video db error: ' . $ex->getMessage());
    deny(500, 'Something went wrong.');
}
session_write_close();

// Only ids listed in the manifest can be served (no path tricks).
$list = json_decode((string)@file_get_contents(__DIR__ . '/../private/goon_collages.json'), true);
$id = (string)($_GET['id'] ?? '');
$found = false;
foreach (is_array($list) ? $list : [] as $it) { if (($it['id'] ?? null) === $id) { $found = true; break; } }
$poster = ($_GET['poster'] ?? '') === '1';
$path = $found ? __DIR__ . '/../private/goonvids/' . $id . ($poster ? '.jpg' : '.mp4') : '';
if (!$found || !preg_match('/^[a-z0-9-]+$/', $id) || !is_file($path)) { deny(404, 'Not found.'); }

$mime = $poster ? 'image/jpeg' : 'video/mp4';
$size = filesize($path);
$start = 0;
$end = $size - 1;
$status = 200;
if (isset($_SERVER['HTTP_RANGE']) && $size > 0) {
    if (!preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $m) || ($m[1] === '' && $m[2] === '')) {
        header('Content-Range: bytes */' . $size); deny(416, 'Bad range.');
    }
    if ($m[1] === '') { $n = (int)$m[2]; if ($n <= 0) { header('Content-Range: bytes */' . $size); deny(416, 'Bad range.'); } $start = max(0, $size - $n); }
    else { $start = (int)$m[1]; if ($m[2] !== '') { $end = min($end, (int)$m[2]); } }
    if ($start > $end || $start >= $size) { header('Content-Range: bytes */' . $size); deny(416, 'Range not satisfiable.'); }
    $status = 206;
}

http_response_code($status);
header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
header('Content-Length: ' . ($end - $start + 1));
if ($status === 206) { header("Content-Range: bytes $start-$end/$size"); }
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Content-Disposition: inline');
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
