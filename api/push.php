<?php
// Member push opt-in API (members only, CSRF-protected). Subscribing only ever happens from a tap in push.js.
declare(strict_types=1);
require __DIR__ . '/../private/members.php';
require_once __DIR__ . '/../private/control_test.php';

$m = control_test_impersonated() ?? member_current();   // owner test mode: subscribe the Test Toy instead
if (!$m) { json_out(401, ['ok' => false, 'error' => 'Log in first.']); }
if (!push_enabled()) { json_out(503, ['ok' => false, 'error' => 'Notifications are not switched on yet.']); }
$mid = (int)$m['id'];
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    if ($method === 'GET') {
        $ep = (string)($_GET['endpoint'] ?? '');
        json_out(200, ['ok' => true, 'subscribed' => $ep !== '' && push_has_endpoint($mid, $ep)]);
    }
    if ($method !== 'POST') { json_out(405, ['ok' => false, 'error' => 'Method not allowed']); }
    if (!same_origin_ok() || !csrf_ok()) { json_out(403, ['ok' => false, 'error' => 'Session timed out. Reload the page.']); }
    $act = (string)($_POST['action'] ?? '');
    $ep = trim((string)($_POST['endpoint'] ?? ''));
    if ($act === 'unsubscribe') {
        if ($ep !== '') { push_delete_endpoint($mid, $ep); }
        json_out(200, ['ok' => true]);
    }
    if ($act === 'subscribe') {
        $p256 = (string)($_POST['p256dh'] ?? ''); $auth = (string)($_POST['auth'] ?? '');
        if (!push_endpoint_ok($ep)) { json_out(400, ['ok' => false, 'error' => 'That browser’s push service isn’t supported.']); }
        $pk = push_unb64u($p256); $ak = push_unb64u($auth);
        if (strlen($pk) !== 65 || $pk[0] !== "\x04" || strlen($ak) < 8 || strlen($ak) > 32) { json_out(400, ['ok' => false, 'error' => 'Bad subscription keys.']); }
        push_save_subscription($mid, $ep, $p256, $auth, (string)($_SERVER['HTTP_USER_AGENT'] ?? ''));
        json_out(200, ['ok' => true]);
    }
    json_out(400, ['ok' => false, 'error' => 'Unknown action']);
} catch (Throwable $ex) {
    error_log('api/push error: ' . $ex->getMessage());
    json_out(500, ['ok' => false, 'error' => 'Something went wrong. Try again in a minute.']);
}
