<?php
// Serves a freebie file, but only to a logged-in member. ?id=<item id>[&thumb=1]  (Range supported for audio/video)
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
    error_log('freebie db error: ' . $ex->getMessage());
    deny(500, 'Something went wrong.');
}
session_write_close();

$item = freebie_find((string)($_GET['id'] ?? ''));
$thumb = ($_GET['thumb'] ?? '') === '1';
if ($item && !$thumb && freebie_locked($item)) { deny(403, 'Unlocks 13 December — 12 days before Christmas.'); }
$file = $item ? (string)($thumb ? ($item['thumb'] ?? '') : ($item['file'] ?? '')) : '';
$path = $file !== '' ? freebie_path($file, $thumb) : '';
if (!$item || $file === '' || !is_file($path)) { deny(404, 'Not found.'); }

$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = ['jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp', 'gif' => 'image/gif',
         'mp3' => 'audio/mpeg', 'm4a' => 'audio/mp4', 'wav' => 'audio/wav', 'mp4' => 'video/mp4', 'mov' => 'video/quicktime',
         'pdf' => 'application/pdf', 'zip' => 'application/zip'][$ext] ?? 'application/octet-stream';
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

$niceName = trim((string)preg_replace('/[^A-Za-z0-9]+/', '-', 'worship-jorja-' . (string)$item['title']), '-') . '.' . $ext;
http_response_code($status);
header('Content-Type: ' . $mime);
header('Accept-Ranges: bytes');
header('Content-Length: ' . ($end - $start + 1));
if ($status === 206) { header("Content-Range: bytes $start-$end/$size"); }
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header('Content-Disposition: ' . ($thumb || ($_GET['inline'] ?? '') === '1' ? 'inline' : 'attachment; filename="' . $niceName . '"'));
if ($method === 'HEAD') { exit; }

// Count downloads: the file itself (not thumbnails, not inline players), whole-file requests and the first byte-range chunk only.
$inline = ($_GET['inline'] ?? '') === '1';
if (!$thumb && !$inline && $start === 0) {
    require_once __DIR__ . '/../private/freebie_downloads.php';
    freebie_download_record((string)$item['id'], isset($member['id']) ? (int)$member['id'] : null);
}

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
