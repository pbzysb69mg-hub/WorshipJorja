<?php
// Kneeling Wall images. ?f=<random key>. Approved photos are public (no login needed); pending ones are only
// served to the owner or to the member who uploaded them (everyone else gets 403). Nothing is web-reachable
// directly: the image bytes live in the database.
declare(strict_types=1);
require __DIR__ . '/../private/members.php';

function kw_deny(int $code, string $msg): never {
    http_response_code($code);
    header('Content-Type: text/plain; charset=utf-8');
    header('Cache-Control: no-store');
    echo $msg;
    exit;
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if ($method !== 'GET' && $method !== 'HEAD') { kw_deny(405, 'Method not allowed.'); }
$key = (string)($_GET['f'] ?? '');
if (!preg_match('/^[a-f0-9]{32}$/', $key)) { kw_deny(404, 'Not found.'); }

try {
    $st = db()->prepare('SELECT id, member_id, status, file, thumb FROM kneeling_wall WHERE file = ? OR thumb = ?');
    $st->execute([$key, $key]);
    $row = $st->fetch();
    if (!$row) { kw_deny(404, 'Not found.'); }
    $isThumb = hash_equals((string)$row['thumb'], $key);
    if ($row['status'] === 'approved') {
        if ($method === 'HEAD') { header('Content-Type: image/jpeg'); exit; }
        kneeling_send_image((int)$row['id'], $isThumb, 'private, max-age=600');   // no session needed
    }
    // Pending: owner (or the uploader) only.
    $m = member_current();
    if (!$m || !(is_owner($m) || (int)$m['id'] === (int)$row['member_id'])) { kw_deny(403, 'Not available.'); }
    session_write_close();
    if ($method === 'HEAD') { header('Content-Type: image/jpeg'); exit; }
    kneeling_send_image((int)$row['id'], $isThumb, 'private, no-store');
} catch (Throwable $ex) {
    error_log('kneeling-img error: ' . $ex->getMessage());
    kw_deny(500, 'Something went wrong.');
}
