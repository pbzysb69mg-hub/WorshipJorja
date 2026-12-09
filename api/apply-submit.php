<?php
// Accepts a sub / slave application. GET returns a fresh CSRF token. JSON in, JSON out. No emails are sent.
declare(strict_types=1);
require __DIR__ . '/../private/lib.php';
require __DIR__ . '/../private/applications.php';
require_once __DIR__ . '/../private/members.php';

header('X-Content-Type-Options: nosniff');
$OK = ['ok' => true, 'message' => 'Your application has been received.'];

function bad(string $m, int $code = 400): never { json_out($code, ['ok' => false, 'error' => $m]); }

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    if ($method === 'GET') {
        member_session_start();
        json_out(200, ['ok' => true, 'csrf' => csrf_token()]);
    }
    if ($method !== 'POST') { header('Allow: GET, POST'); bad('Method not allowed.', 405); }
    if (!same_origin_ok()) { bad('Not allowed.', 403); }
    if (!csrf_ok()) { bad('Your session timed out. Please refresh the page and try again.', 403); }

    // Honeypot: real people never fill this hidden field. Pretend it worked.
    if (trim((string)($_POST['website'] ?? '')) !== '') { json_out(200, $OK); }

    $name = app_clean((string)($_POST['name'] ?? ''));
    $contact = app_clean((string)($_POST['contact'] ?? ''));
    $country = app_clean((string)($_POST['country'] ?? ''));
    $why = app_clean((string)($_POST['why'] ?? ''));
    $other = app_clean((string)($_POST['other'] ?? ''));
    $limits = app_clean((string)($_POST['limits'] ?? ''));
    $safeword = app_clean((string)($_POST['safeword'] ?? ''));
    $exp = (string)($_POST['experience'] ?? '');
    $budget = (string)($_POST['budget'] ?? '');
    $len = static fn(string $s): int => mb_strlen($s, 'UTF-8');

    if ($name === '' || $len($name) > 60) { bad('Please give a name or handle (max 60 characters).'); }
    if ($contact === '' || $len($contact) > 100) { bad('Please give your X or other handle so Goddess can find you (max 100 characters).'); }
    if ($country === '' || $len($country) > 80) { bad('Please tell Goddess your country or timezone (max 80 characters).'); }
    if (!isset(app_experience()[$exp])) { bad('Please choose your experience level.'); }
    if (!isset(app_budgets()[$budget])) { bad('Please choose what you can realistically tribute.'); }
    if ($why === '' || $len($why) < 20) { bad('Tell Goddess why you want to serve her (at least a couple of sentences).'); }
    if ($len($why) > 2000) { bad('Please keep "why you want to serve" to 2000 characters.'); }
    if ($len($other) > 1500) { bad('Please keep "anything else you\'re into" to 1500 characters.'); }
    if ($len($limits) > 1500) { bad('Please keep your hard limits to 1500 characters.'); }
    if ($len($safeword) > 40) { bad('Please keep your safeword to 40 characters.'); }
    if (($_POST['tributed'] ?? '') !== '1') { bad('A £40 initial tribute is mandatory. No tribute, no application: please tick the box confirming you\'ve sent it.'); }
    if (($_POST['adult'] ?? '') !== '1') { bad('Please tick the box to confirm you are 18 or over.'); }
    if (($_POST['agree'] ?? '') !== '1') { bad('Please tick the box to confirm you understand this is consensual fantasy play and you can stop anytime.'); }

    // Fetishes: only known keys.
    $fmap = app_fetishes();
    $fet = [];
    foreach ((array)($_POST['fetishes'] ?? []) as $k) { if (is_string($k) && isset($fmap[$k]) && !in_array($k, $fet, true)) { $fet[] = $k; } }

    // Device monitoring is opt-in.
    $mon = ($_POST['monitoring'] ?? '') === '1';
    $monOpts = [];
    $device = null;
    if ($mon) {
        $mmap = app_monitor_options();
        foreach ((array)($_POST['mon_opts'] ?? []) as $k) { if (is_string($k) && isset($mmap[$k]) && !in_array($k, $monOpts, true)) { $monOpts[] = $k; } }
        $d = (string)($_POST['device'] ?? '');
        $device = in_array($d, ['iphone', 'android', 'other'], true) ? $d : null;
        if (($_POST['mon_consent'] ?? '') !== '1') { bad('To opt in to device monitoring, please tick the box confirming you understand it is your choice and you can revoke it.'); }
        if (!$monOpts) { bad('You opted in to device monitoring: please choose at least one thing you would accept, or untick the opt-in.'); }
    }
    $tributed = ($_POST['tributed'] ?? '') === '1' ? 1 : 0;

    $h = ip_hash();
    app_schema();
    // The proxy in front of the site can hide the real visitor IP, so also count this visitor's own rows and this session's sends.
    $st = db()->prepare('SELECT COUNT(*) FROM sub_applications WHERE ip_hash = ? AND created_at > (UTC_TIMESTAMP() - INTERVAL 1 HOUR)');
    $st->execute([$h]);
    $ownRows = (int)$st->fetchColumn();
    $sess = array_filter((array)($_SESSION['app_sub_times'] ?? []), static fn($t): bool => (int)$t > time() - 3600);
    if ($ownRows >= APP_PER_HOUR || count($sess) >= APP_PER_HOUR || rate_count('sub_app', 3600, $h) >= APP_PER_HOUR || rate_count('sub_app', 3600) >= APP_SITE_PER_HOUR) {
        bad('Too many applications for now. Please try again later.', 429);
    }

    db()->prepare('INSERT INTO sub_applications (name, contact, country, experience, budget, why_serve, fetishes, other_interests, hard_limits, safeword, monitoring_opt_in, monitoring_options, device_type, tributed, status, ip_hash, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,UTC_TIMESTAMP())')
        ->execute([$name, $contact, $country, $exp, $budget, $why, json_encode($fet), $other !== '' ? $other : null, $limits !== '' ? $limits : null,
                   $safeword !== '' ? $safeword : null, $mon ? 1 : 0, $mon ? json_encode($monOpts) : null, $device, $tributed, 'new', $h]);
    rate_record('sub_app');
    $sess[] = time();
    $_SESSION['app_sub_times'] = array_values($sess);
    json_out(200, $OK);
} catch (Throwable $ex) {
    error_log('apply submit error: ' . $ex->getMessage());
    json_out(500, ['ok' => false, 'error' => 'Something went wrong. Please try again in a moment.']);
}
