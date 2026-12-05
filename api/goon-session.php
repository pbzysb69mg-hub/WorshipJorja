<?php
// Save or read a logged-in member's Goon Chamber stats.
declare(strict_types=1);
require __DIR__ . '/../private/members.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

try {
    $m = member_current();
    if (!$m) { json_out(401, ['ok' => false, 'error' => 'Please log in to save your stats.']); }
    $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
    if ($method === 'GET') {
        json_out(200, ['ok' => true, 'stats' => goon_summary((int)$m['id'])]);
    }
    if ($method !== 'POST') { json_out(405, ['ok' => false, 'error' => 'Method not allowed.']); }
    if (!csrf_ok()) { json_out(403, ['ok' => false, 'error' => 'Your session timed out. Please refresh and try again.']); }

    $eh = email_hash((string)$m['email']);
    if (rate_count('gonsave', 3600, $eh) >= 30 || rate_count('gonsave', 3600) >= 400) {
        json_out(429, ['ok' => false, 'error' => 'Too many saves just now. Give it a little while.']);
    }

    goon_stats_schema();
    $key = strtolower(trim((string)($_POST['key'] ?? '')));
    $duration = (int)($_POST['duration'] ?? 0);
    $edges = (int)($_POST['edges'] ?? 0);
    $melt = (int)($_POST['melt'] ?? 0);
    try {
        // Count only a brand-new session key toward the rate limit.
        $st = db()->prepare('SELECT 1 FROM goon_sessions WHERE member_id = ? AND client_key = ?');
        $st->execute([(int)$m['id'], $key]);
        $isNew = !$st->fetch();
        $stats = goon_save_session((int)$m['id'], $key, $duration, $edges, $melt);
        if ($isNew) { rate_record_for('gonsave', $eh); }
        json_out(200, ['ok' => true, 'stats' => $stats]);
    } catch (InvalidArgumentException $ex) {
        $why = $ex->getMessage();
        if ($why === 'too_short') { json_out(400, ['ok' => false, 'error' => 'That session was too short to save.']); }
        json_out(400, ['ok' => false, 'error' => 'Those numbers didn’t look right.']);
    }
} catch (Throwable $ex) {
    error_log('goon-session error: ' . $ex->getMessage());
    json_out(500, ['ok' => false, 'error' => 'Something went wrong on our side.']);
}
