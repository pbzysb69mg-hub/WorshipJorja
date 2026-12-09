<?php
// Advent "I did it, tell Goddess Jorja" submissions. Stored in the site's MySQL DB (never web-readable).
declare(strict_types=1);
require_once __DIR__ . '/advent.php';

function advent_sub_schema(): void {
    static $done = false;
    if ($done) { return; }
    db()->exec("CREATE TABLE IF NOT EXISTS advent_submissions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        day TINYINT UNSIGNED NOT NULL,
        name VARCHAR(60) NOT NULL,
        message VARCHAR(1000) NOT NULL,
        proof_url VARCHAR(500) NULL,
        ip_hash CHAR(64) NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_day (day),
        KEY idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

const ADVENT_SUB_PER_HOUR = 5;
const ADVENT_SUB_SITE_PER_HOUR = 200;

/** Strip control chars and tags. */
function advent_sub_clean(string $s): string {
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $s) ?? '';
    return trim(strip_tags($s));
}

/** Returns null when $url is acceptable, else an error message. Only http(s) links. */
function advent_sub_url_problem(string $url): ?string {
    if ($url === '') { return null; }
    if (mb_strlen($url, 'UTF-8') > 500) { return 'That link is too long.'; }
    if (!preg_match('#^https?://[^\s<>"\']+$#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return 'Please enter a full link starting with https:// (or leave it blank).';
    }
    $host = parse_url($url, PHP_URL_HOST);
    if (!is_string($host) || $host === '' || strpos($host, '.') === false) { return 'That link doesn\'t look right.'; }
    return null;
}

/** Counts per day: day => count (only days with submissions). */
function advent_sub_counts(): array {
    advent_sub_schema();
    $out = [];
    foreach (db()->query('SELECT day, COUNT(*) AS n FROM advent_submissions GROUP BY day ORDER BY day')->fetchAll() as $r) { $out[(int)$r['day']] = (int)$r['n']; }
    return $out;
}
