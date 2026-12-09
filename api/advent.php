<?php
// Releases one Advent task, and only once its day has unlocked (00:00 Europe/London). Locked days get a 403 and no task text.
declare(strict_types=1);
require __DIR__ . '/../private/advent.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$day = filter_var($_GET['day'] ?? null, FILTER_VALIDATE_INT);
if ($day === false || $day === null || $day < ADVENT_FIRST || $day > ADVENT_LAST) {
    http_response_code(404);
    echo json_encode(['error' => 'unknown_day']);
    exit;
}
if (!advent_is_open($day)) {
    http_response_code(403);
    echo json_encode(['error' => 'locked', 'day' => $day, 'opens' => advent_unlock_label($day), 'opens_at' => advent_unlock_ts($day)]);
    exit;
}
$t = advent_tasks()[$day];
echo json_encode([
    'day' => $day,
    'title' => $t[0],
    'task' => $t[1],
    'amount' => $t[2],
    'big' => $day >= 24,
], JSON_UNESCAPED_UNICODE);
