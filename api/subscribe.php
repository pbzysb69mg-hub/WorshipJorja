<?php
declare(strict_types=1);
require __DIR__ . '/../private/lib.php';

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    header('Allow: POST');
    json_out(405, ['ok' => false, 'message' => 'Method not allowed.']);
}

// Same-site requests only.
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '') {
    $host = parse_url($origin, PHP_URL_HOST);
    if (!is_string($host) || !in_array(strtolower($host), SITE_HOSTS, true)) {
        json_out(403, ['ok' => false, 'message' => 'Not allowed.']);
    }
}

$OK = ['ok' => true, 'message' => "You're on the list 💖 Watch your inbox for new videos, pics & sessions."];

try {
    // Honeypot: real people never fill this hidden field. Pretend it worked.
    if (trim((string)($_POST['website'] ?? '')) !== '') { json_out(200, $OK); }
    // Too fast to be a human (milliseconds between page load and submit).
    $elapsed = (int)($_POST['elapsed'] ?? 0);
    if ($elapsed < 1500) { json_out(200, $OK); }

    // Rate limits. The host's proxy hides the visitor's real IP, so the caps that matter are
    // site-wide: 60 sign-ups an hour and 300 a day. (The per-visitor cap is a bonus.)
    $h = ip_hash();
    if (rate_count('signup', 3600, $h) >= 5 || rate_count('signup', 3600) >= 60 || rate_count('signup', 86400) >= 300) {
        json_out(429, ['ok' => false, 'message' => 'Too many attempts. Please try again a bit later.']);
    }
    rate_record('signup');

    $email = strtolower(trim((string)($_POST['email'] ?? '')));
    if (!valid_email($email)) {
        json_out(422, ['ok' => false, 'message' => 'Please enter a valid email address.']);
    }
    if (($_POST['consent'] ?? '') !== '1') {
        json_out(422, ['ok' => false, 'message' => 'Please tick the box to confirm you want emails and that you are 18+.']);
    }
    $name = clean_text((string)($_POST['name'] ?? ''), 60);

    $pdo = db();
    $st = $pdo->prepare('SELECT id, unsubscribed_at FROM subscribers WHERE email = ?');
    $st->execute([$email]);
    $row = $st->fetch();
    $now = now_utc();

    if ($row) {
        // Duplicate: don't reveal it. If they had unsubscribed and are signing up again, re-subscribe them.
        if ($row['unsubscribed_at'] !== null) {
            $pdo->prepare("UPDATE subscribers SET unsubscribed_at = NULL, consent_text = ?, consent_at = ?, name = IF(? <> '', ?, name) WHERE id = ?")
                ->execute([CONSENT_TEXT, $now, $name, $name, $row['id']]);
        }
        json_out(200, $OK);
    }

    $pdo->prepare('INSERT INTO subscribers (email, name, token, consent_text, consent_at, source, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)')
        ->execute([$email, $name, bin2hex(random_bytes(16)), CONSENT_TEXT, $now, 'website', $now]);
    json_out(200, $OK);
} catch (Throwable $ex) {
    error_log('subscribe error: ' . $ex->getMessage());
    json_out(500, ['ok' => false, 'message' => 'Something went wrong on our side. Please try again in a moment.']);
}
