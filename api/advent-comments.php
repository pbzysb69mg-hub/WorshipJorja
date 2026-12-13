<?php
// Public, anonymous read-only feed of Advent comments the owner has APPROVED. Pending/rejected comments are never returned.
// Only day, redacted text and a date are exposed: no names, handles, emails, ids or IP data. Locked days return nothing.
declare(strict_types=1);
require __DIR__ . '/../private/lib.php';
require __DIR__ . '/../private/advent_submissions.php';

header('Cache-Control: no-store');
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') { header('Allow: GET'); json_out(405, ['ok' => false, 'error' => 'Method not allowed.']); }

$day = filter_var($_GET['day'] ?? null, FILTER_VALIDATE_INT);
if ($day === false || $day === null || $day < ADVENT_FIRST || $day > ADVENT_LAST) { json_out(404, ['ok' => false, 'error' => 'unknown_day']); }
if (!advent_is_open($day)) { json_out(403, ['ok' => false, 'error' => 'locked']); }
try {
    $comments = advent_sub_public_comments($day, 100);
} catch (Throwable $ex) {
    error_log('advent comments error: ' . $ex->getMessage());
    json_out(500, ['ok' => false, 'error' => 'Could not load comments right now.']);
}
json_out(200, ['ok' => true, 'day' => $day, 'author' => ADVENT_ANON_LABEL, 'comments' => array_map(static fn(array $c): array => ['text' => $c['text'], 'when' => $c['when']], $comments)]);
