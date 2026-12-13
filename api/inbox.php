<?php
// In-app inbox: owner messages for the logged-in member (or the Test Toy while the owner is viewing as it).
// GET  -> unread messages (polled every ~25s by js/inbox.js while the app is open and visible)
// POST -> action=read&ids[]=.. marks them read (CSRF-protected)
declare(strict_types=1);
require __DIR__ . '/../private/members.php';
require_once __DIR__ . '/../private/control_test.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
$m = control_test_impersonated() ?? member_current();
if (!$m) { json_out(401, ['ok' => false, 'error' => 'Log in first.']); }
$mid = (int)$m['id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        if (session_status() === PHP_SESSION_ACTIVE) { session_write_close(); }   // polling must never block the page's own session
        json_out(200, ['ok' => true, 'messages' => array_map(static fn($r) => ['id' => (int)$r['id'], 'title' => $r['title'], 'body' => $r['body'], 'url' => $r['url'], 'at' => $r['created_at']], push_unread_messages($mid))]);
    }
    if ($method !== 'POST') { json_out(405, ['ok' => false, 'error' => 'Method not allowed']); }
    if (!same_origin_ok() || !csrf_ok()) { json_out(403, ['ok' => false, 'error' => 'Session timed out. Reload the page.']); }
    $ids = $_POST['ids'] ?? [];
    push_mark_read($mid, is_array($ids) ? $ids : [$ids]);
    json_out(200, ['ok' => true]);
} catch (Throwable $ex) {
    error_log('api/inbox error: ' . $ex->getMessage());
    json_out(500, ['ok' => false, 'error' => 'Something went wrong.']);
}
