<?php
// Serves a visitor's Advent screenshot to the owner only (same admin session as /admin/advent.php). ?id=<submission id>[&thumb=1]
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';
require __DIR__ . '/../private/advent_submissions.php';

admin_boot(false);

function shot_deny(int $code, string $msg): never {
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $msg;
    exit;
}
if (!in_array($_SERVER['REQUEST_METHOD'] ?? 'GET', ['GET', 'HEAD'], true)) { shot_deny(405, 'Method not allowed.'); }
$id = filter_var($_GET['id'] ?? null, FILTER_VALIDATE_INT);
if ($id === false || $id === null || $id < 1) { shot_deny(404, 'Not found.'); }
try {
    advent_sub_schema();
    $st = db()->prepare('SELECT shot_data, shot_mime, shot_name FROM advent_submissions WHERE id = ?');
    $st->execute([$id]);
    $r = $st->fetch();
} catch (Throwable $ex) {
    error_log('admin advent shot error: ' . $ex->getMessage());
    shot_deny(500, 'Could not load the image.');
}
if (!$r || $r['shot_data'] === null || $r['shot_data'] === '') { shot_deny(404, 'Not found.'); }
$data = is_resource($r['shot_data']) ? (string)stream_get_contents($r['shot_data']) : (string)$r['shot_data'];
$mime = in_array((string)$r['shot_mime'], ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) ? (string)$r['shot_mime'] : 'application/octet-stream';

if (($_GET['thumb'] ?? '') === '1' && extension_loaded('gd') && $mime !== 'image/gif') {
    $im = @imagecreatefromstring($data);
    if ($im !== false) {
        $w = imagesx($im); $h = imagesy($im); $tw = 160; $th = max(1, (int)round($h * $tw / max(1, $w)));
        if ($th > 220) { $th = 220; $tw = max(1, (int)round($w * $th / max(1, $h))); }
        $t = imagecreatetruecolor($tw, $th);
        imagecopyresampled($t, $im, 0, 0, 0, 0, $tw, $th, $w, $h);
        ob_start(); imagejpeg($t, null, 80); $thumb = (string)ob_get_clean();
        imagedestroy($im); imagedestroy($t);
        if ($thumb !== '') { $data = $thumb; $mime = 'image/jpeg'; }
    }
}
$name = preg_replace('/[^a-z0-9.]/i', '', (string)($r['shot_name'] ?? '')) ?: 'screenshot.jpg';
header('Content-Type: ' . $mime);
header('Content-Length: ' . strlen($data));
header('Content-Disposition: inline; filename="' . $name . '"');
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; img-src 'self'; sandbox");
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'HEAD') { echo $data; }
