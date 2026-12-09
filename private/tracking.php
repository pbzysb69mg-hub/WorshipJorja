<?php
// First-party, privacy-friendly traffic counting. No IPs and no full referrer URLs are stored.
// Visitor id = sha256(salt | London date | random id the browser keeps) cut to 16 hex chars, so it cannot be linked across days.
declare(strict_types=1);

function track_schema(): void {
    static $done = false;
    if ($done) { return; }
    db()->exec("CREATE TABLE IF NOT EXISTS site_hits (
        id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        created_at DATETIME NOT NULL,
        day DATE NOT NULL,
        kind VARCHAR(6) NOT NULL,
        path VARCHAR(120) NOT NULL,
        label VARCHAR(40) NULL,
        vid CHAR(16) NOT NULL,
        ref VARCHAR(80) NOT NULL DEFAULT '',
        KEY idx_day_kind_path (day, kind, path),
        KEY idx_day_vid (day, vid),
        KEY idx_vid_path (vid, path, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

function track_london_day(?int $ts = null): string {
    return (new DateTimeImmutable('@' . ($ts ?? time())))->setTimezone(new DateTimeZone('Europe/London'))->format('Y-m-d');
}

function track_is_bot(string $ua): bool {
    if ($ua === '') { return true; }
    return (bool)preg_match('/bot|crawl|spider|slurp|headless|phantom|curl|wget|python|java\/|httpclient|monitor|uptime|lighthouse|preview|facebookexternalhit|scrapy|axios|node-fetch|go-http/i', $ua);
}

/** Returns a clean URL path ("/" for the homepage) or null when the path should not be counted. */
function track_clean_path(string $p): ?string {
    $p = trim($p);
    if ($p === '' || $p[0] !== '/' || strlen($p) > 120) { return null; }
    $p = preg_replace('#/{2,}#', '/', $p) ?? $p;
    if (!preg_match('#^/[A-Za-z0-9/_.\-]*$#', $p)) { return null; }
    if (preg_match('#^/(admin|api|private|css|js|images|media)(/|$)#i', $p)) { return null; }
    if ($p === '/index.html' || $p === '/index.php') { $p = '/'; }
    return $p;
}

function track_ref_host(string $ref): string {
    $h = parse_url($ref, PHP_URL_HOST);
    if (!is_string($h) || $h === '') { return ''; }
    $h = strtolower(preg_replace('/^www\./i', '', $h) ?? $h);
    foreach (SITE_HOSTS as $s) { if ($h === preg_replace('/^www\./', '', $s)) { return ''; } }
    return substr($h, 0, 80);
}

/** Stats helpers. Ranges are London-date inclusive [from, to]. */
function track_range(string $from, string $to): array {
    track_schema();
    $q = static function (string $sql, array $a) { $st = db()->prepare($sql); $st->execute($a); return $st; };
    $views = (int)$q("SELECT COUNT(*) FROM site_hits WHERE kind='view' AND day BETWEEN ? AND ?", [$from, $to])->fetchColumn();
    // Unique visitors are counted per day (ids reset daily), so a range sums the daily uniques.
    $uniq = (int)$q("SELECT COUNT(*) FROM (SELECT day, vid FROM site_hits WHERE kind='view' AND day BETWEEN ? AND ? GROUP BY day, vid) t", [$from, $to])->fetchColumn();
    $apv = (int)$q("SELECT COUNT(*) FROM site_hits WHERE kind='view' AND path='/apply.php' AND day BETWEEN ? AND ?", [$from, $to])->fetchColumn();
    $apu = (int)$q("SELECT COUNT(*) FROM (SELECT day, vid FROM site_hits WHERE kind='view' AND path='/apply.php' AND day BETWEEN ? AND ? GROUP BY day, vid) t", [$from, $to])->fetchColumn();
    $adv = (int)$q("SELECT COUNT(*) FROM site_hits WHERE kind='view' AND path='/advent.php' AND day BETWEEN ? AND ?", [$from, $to])->fetchColumn();
    $clk = [];
    foreach ($q("SELECT label, COUNT(*) AS n FROM site_hits WHERE kind='click' AND day BETWEEN ? AND ? GROUP BY label", [$from, $to])->fetchAll() as $r) { $clk[(string)$r['label']] = (int)$r['n']; }
    return ['views' => $views, 'uniq' => $uniq, 'apply_views' => $apv, 'apply_uniq' => $apu, 'advent_views' => $adv, 'clicks' => $clk];
}

/** Counts rows of a table with a UTC created_at column whose London date is within [from, to]. */
function track_count_created(string $table, string $from, string $to): int {
    // Convert the London date range to a UTC window (handles BST/GMT).
    $tz = new DateTimeZone('Europe/London'); $utc = new DateTimeZone('UTC');
    $a = (new DateTimeImmutable($from . ' 00:00:00', $tz))->setTimezone($utc)->format('Y-m-d H:i:s');
    $b = (new DateTimeImmutable($to . ' 00:00:00', $tz))->modify('+1 day')->setTimezone($utc)->format('Y-m-d H:i:s');
    $st = db()->prepare("SELECT COUNT(*) FROM `$table` WHERE created_at >= ? AND created_at < ?");
    $st->execute([$a, $b]);
    return (int)$st->fetchColumn();
}

function dl_london_time_s(string $utc): string {
    try { return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/London'))->format('D j M Y, H:i'); } catch (Throwable $ex) { return $utc; }
}
