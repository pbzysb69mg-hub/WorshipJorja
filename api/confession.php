<?php
// Post, delete or report a confession. Never returns emails or display names.
declare(strict_types=1);
require __DIR__ . '/../private/members.php';

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

try {
    $m = member_current();
    if (!$m) { json_out(401, ['ok' => false, 'error' => 'Please log in.']); }
    if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { json_out(405, ['ok' => false, 'error' => 'Method not allowed.']); }
    if (!csrf_ok()) { json_out(403, ['ok' => false, 'error' => 'Your session timed out. Please refresh and try again.']); }

    $act = (string)($_POST['action'] ?? 'create');
    $mid = (int)$m['id'];
    $eh = email_hash((string)$m['email']);
    confessions_schema();
    $pdo = db();

    if ($act === 'create') {
        if (trim((string)($_POST['website'] ?? '')) !== '') {
            json_out(200, ['ok' => true, 'pending' => true]); // honeypot
        }
        if (rate_count('confess', 86400, $eh) >= CONFESSION_PER_DAY) {
            json_out(429, ['ok' => false, 'error' => 'You can post up to 3 confessions a day. Come back tomorrow.']);
        }
        $body = trim((string)($_POST['body'] ?? ''));
        $body = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $body) ?? '';
        $body = trim(strip_tags($body));
        if ($body === '') { json_out(400, ['ok' => false, 'error' => 'Write a confession first.']); }
        if (mb_strlen($body, 'UTF-8') > CONFESSION_MAX) { json_out(400, ['ok' => false, 'error' => 'Please keep it to 500 characters.']); }
        $block = confession_blocked($body);
        if ($block !== null) { json_out(400, ['ok' => false, 'error' => $block]); }
        $alias = random_int(1000, 9999);
        $pdo->prepare('INSERT INTO confessions (member_id, alias_num, body, status, created_at) VALUES (?,?,?,?,?)')
            ->execute([$mid, $alias, $body, 'pending', now_utc()]);
        rate_record_for('confess', $eh);
        json_out(200, ['ok' => true, 'pending' => true, 'message' => 'Sent. It’s waiting for the Queen’s approval.']);
    }

    $id = (int)($_POST['id'] ?? 0);
    if ($id < 1) { json_out(400, ['ok' => false, 'error' => 'Missing post.']); }

    if ($act === 'delete') {
        $st = $pdo->prepare('DELETE FROM confessions WHERE id = ? AND member_id = ?');
        $st->execute([$id, $mid]);
        if ($st->rowCount() < 1) { json_out(403, ['ok' => false, 'error' => 'You can only delete your own confessions.']); }
        json_out(200, ['ok' => true]);
    }

    if ($act === 'report') {
        if (rate_count('confrep', 86400, $eh) >= 10) {
            json_out(429, ['ok' => false, 'error' => 'Too many reports just now.']);
        }
        $st = $pdo->prepare('SELECT id, member_id, status FROM confessions WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if (!$row || $row['status'] !== 'approved') { json_out(404, ['ok' => false, 'error' => 'That confession isn’t here.']); }
        if ((int)$row['member_id'] === $mid) { json_out(400, ['ok' => false, 'error' => 'You can’t report your own confession.']); }
        $pdo->prepare('UPDATE confessions SET report_count = report_count + 1, reported_at = COALESCE(reported_at, ?) WHERE id = ?')
            ->execute([now_utc(), $id]);
        rate_record_for('confrep', $eh);
        json_out(200, ['ok' => true, 'message' => 'Flagged for the Queen to review. Thank you.']);
    }

    json_out(400, ['ok' => false, 'error' => 'Unknown action.']);
} catch (Throwable $ex) {
    error_log('confession api error: ' . $ex->getMessage());
    json_out(500, ['ok' => false, 'error' => 'Something went wrong on our side.']);
}
