<?php
// TEST MODE ONLY. Simulated payment: needs the site to be in test mode AND the secret test key.
// The public cannot unlock anything for free. In production mode this endpoint refuses everything.
declare(strict_types=1);
require __DIR__ . '/../private/lib.php';

function out(int $code, array $p): never { json_out($code, $p); }

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { out(405, ['ok' => false, 'message' => 'Method not allowed.']); }
$origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
if ($origin !== '' && !in_array(parse_url($origin, PHP_URL_HOST) ?: '', SITE_HOSTS, true)) { out(403, ['ok' => false, 'message' => 'Not allowed.']); }

try {
    $keyHash = (string)(cfg()['test_key_hash'] ?? '');
    if (pay_mode() !== 'test' || $keyHash === '') { out(403, ['ok' => false, 'message' => 'Test payments are not available.']); }

    // The proxy hides visitor IPs, so wrong-key attempts are limited site-wide.
    if (rate_count('testkeyfail', 900) >= 10) { out(429, ['ok' => false, 'message' => 'Too many attempts. Try again later.']); }

    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!valid_email($email)) { out(422, ['ok' => false, 'message' => 'Please enter a valid email address.']); }
    if (($_POST['consent'] ?? '') !== '1') { out(422, ['ok' => false, 'message' => 'Please tick the box to confirm immediate access.']); }
    $video = video_find((string)($_POST['video'] ?? ''));
    if (!$video) { out(404, ['ok' => false, 'message' => 'Video not found.']); }

    $given = (string)($_POST['test_key'] ?? '');
    if ($given === '' || !hash_equals($keyHash, hash('sha256', $given))) {
        rate_record('testkeyfail');
        out(403, ['ok' => false, 'message' => 'Payment declined (test key missing or wrong).']);
    }

    $u = create_unlock($email, (string)$video['id'], 'test', 'TEST-' . gmdate('YmdHis') . '-' . bin2hex(random_bytes(4)), (float)$video['price_gbp'], true);
    out(200, ['ok' => true, 'message' => 'Test payment complete. Video unlocked.',
              'access_url' => access_url($u['token']), 'library_url' => library_url($u['lib_token'])]);
} catch (Throwable $ex) {
    error_log('test-pay error: ' . $ex->getMessage());
    out(500, ['ok' => false, 'message' => 'Something went wrong.']);
}
