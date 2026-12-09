<?php
// Accepts an Advent "I did it, tell Goddess Jorja" submission. GET returns a fresh CSRF token (so advent.php itself stays cacheable).
// JSON in, JSON out. No emails are sent.
declare(strict_types=1);
require __DIR__ . '/../private/lib.php';
require __DIR__ . '/../private/advent_submissions.php';
require_once __DIR__ . '/../private/members.php';

header('X-Content-Type-Options: nosniff');
$OK = ['ok' => true, 'message' => 'Goddess Jorja has received your devotion ✨'];

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
try {
    if ($method === 'GET') {
        member_session_start();
        json_out(200, ['ok' => true, 'csrf' => csrf_token()]);
    }
    if ($method === 'POST' && empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        json_out(413, ['ok' => false, 'error' => 'That image is too big (max 8MB). Please choose a smaller one.']);
    }
    if ($method !== 'POST') { header('Allow: GET, POST'); json_out(405, ['ok' => false, 'error' => 'Method not allowed.']); }
    if (!same_origin_ok()) { json_out(403, ['ok' => false, 'error' => 'Not allowed.']); }
    if (!csrf_ok()) { json_out(403, ['ok' => false, 'error' => 'Your session timed out. Please close and reopen the door, then try again.']); }

    // Honeypot: real people never fill this hidden field. Pretend it worked.
    if (trim((string)($_POST['website'] ?? '')) !== '') { json_out(200, $OK); }

    $day = filter_var($_POST['day'] ?? null, FILTER_VALIDATE_INT);
    if ($day === false || $day === null || $day < ADVENT_FIRST || $day > ADVENT_LAST) { json_out(400, ['ok' => false, 'error' => 'Unknown day.']); }
    if (!advent_is_open($day)) { json_out(403, ['ok' => false, 'error' => 'That door is still locked, cheeky.']); }

    $name = advent_sub_clean((string)($_POST['name'] ?? ''));
    $message = advent_sub_clean((string)($_POST['message'] ?? ''));
    if ($name === '') { json_out(400, ['ok' => false, 'error' => 'Tell Goddess your name or handle first.']); }
    if (mb_strlen($name, 'UTF-8') > 60) { json_out(400, ['ok' => false, 'error' => 'Please keep your name or handle to 60 characters.']); }
    if ($message === '') { json_out(400, ['ok' => false, 'error' => 'Write a message or confession for Goddess Jorja.']); }
    if (mb_strlen($message, 'UTF-8') > 1000) { json_out(400, ['ok' => false, 'error' => 'Please keep your message to 1000 characters.']); }
    if (($_POST['adult'] ?? '') !== '1') { json_out(400, ['ok' => false, 'error' => 'Please tick the box to confirm you are 18 or over.']); }

    $h = ip_hash();
    advent_sub_schema();
    // The proxy in front of the site can hide the real visitor IP, so also count this visitor's own rows and this session's sends.
    $st = db()->prepare('SELECT COUNT(*) FROM advent_submissions WHERE ip_hash = ? AND created_at > (UTC_TIMESTAMP() - INTERVAL 1 HOUR)');
    $st->execute([$h]);
    $ownRows = (int)$st->fetchColumn();
    $sess = array_filter((array)($_SESSION['advent_sub_times'] ?? []), static fn($t): bool => (int)$t > time() - 3600);
    if ($ownRows >= ADVENT_SUB_PER_HOUR || count($sess) >= ADVENT_SUB_PER_HOUR || rate_count('advent_sub', 3600, $h) >= ADVENT_SUB_PER_HOUR || rate_count('advent_sub', 3600) >= ADVENT_SUB_SITE_PER_HOUR) {
        json_out(429, ['ok' => false, 'error' => 'Too many messages for now, little elf. Please try again later.']);
    }

    $shotData = $shotMime = $shotName = null;
    if (isset($_FILES['screenshot']) && (int)($_FILES['screenshot']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
        try {
            [$shotData, $shotMime, $shotName] = advent_shot_read($_FILES['screenshot']);
        } catch (RuntimeException $ex) {
            json_out(400, ['ok' => false, 'error' => $ex->getMessage()]);
        }
    }

    $ins = db()->prepare('INSERT INTO advent_submissions (day, name, message, ip_hash, shot_data, shot_mime, shot_name, created_at) VALUES (?,?,?,?,?,?,?,UTC_TIMESTAMP())');
    $ins->bindValue(1, $day, PDO::PARAM_INT);
    $ins->bindValue(2, $name);
    $ins->bindValue(3, $message);
    $ins->bindValue(4, $h);
    $ins->bindValue(5, $shotData, $shotData === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $ins->bindValue(6, $shotMime, $shotMime === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $ins->bindValue(7, $shotName, $shotName === null ? PDO::PARAM_NULL : PDO::PARAM_STR);
    $ins->execute();
    rate_record('advent_sub');
    $sess[] = time();
    $_SESSION['advent_sub_times'] = array_values($sess);
    json_out(200, $OK);
} catch (Throwable $ex) {
    error_log('advent submit error: ' . $ex->getMessage());
    json_out(500, ['ok' => false, 'error' => 'Something went wrong. Please try again in a moment.']);
}
