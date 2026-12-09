<?php
// Page-view / click beacon. POST only, answers 204. Skips bots, admin pages and anything odd. Never errors visibly.
declare(strict_types=1);
require __DIR__ . '/../private/lib.php';
require __DIR__ . '/../private/tracking.php';
require_once __DIR__ . '/../private/members.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex');
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { http_response_code(405); exit; }
try {
    if (!same_origin_ok()) { http_response_code(204); exit; }
    if (track_is_bot((string)($_SERVER['HTTP_USER_AGENT'] ?? ''))) { http_response_code(204); exit; }
    $path = track_clean_path((string)($_POST['p'] ?? ''));
    $kind = (string)($_POST['k'] ?? 'view');
    $rid = (string)($_POST['v'] ?? '');
    if ($path === null || !in_array($kind, ['view', 'click'], true) || !preg_match('/^[A-Za-z0-9]{12,40}$/', $rid)) { http_response_code(204); exit; }
    $label = null;
    if ($kind === 'click') {
        $label = (string)($_POST['l'] ?? '');
        if (!preg_match('/^[a-z0-9_]{1,40}$/', $label)) { http_response_code(204); exit; }
    }
    $day = track_london_day();
    $vid = substr(hash('sha256', cfg()['salt'] . '|trk|' . $day . '|' . $rid), 0, 16);
    $ref = $kind === 'view' ? track_ref_host((string)($_POST['r'] ?? '')) : '';
    track_schema();
    // Light flood protection: ignore a repeat of the same thing within 3 seconds, and cap the whole site at 1500 hits a minute.
    $st = db()->prepare("SELECT COUNT(*) FROM site_hits WHERE vid = ? AND path = ? AND kind = ? AND (label <=> ?) AND created_at > (UTC_TIMESTAMP() - INTERVAL 3 SECOND)");
    $st->execute([$vid, $path, $kind, $label]);
    if ((int)$st->fetchColumn() > 0) { http_response_code(204); exit; }
    if ((int)db()->query("SELECT COUNT(*) FROM site_hits WHERE created_at > (UTC_TIMESTAMP() - INTERVAL 60 SECOND)")->fetchColumn() > 1500) { http_response_code(204); exit; }
    db()->prepare('INSERT INTO site_hits (created_at, day, kind, path, label, vid, ref) VALUES (UTC_TIMESTAMP(), ?, ?, ?, ?, ?, ?)')
        ->execute([$day, $kind, $path, $label, $vid, $ref]);
} catch (Throwable $ex) {
    error_log('track error: ' . $ex->getMessage());
}
http_response_code(204);
