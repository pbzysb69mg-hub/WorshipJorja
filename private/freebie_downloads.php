<?php
// Freebie download tracking. One row per download served by api/freebie.php (members only).
// Stored in the site's MySQL database, which is never web-readable. Times are stored in UTC; the owner page shows Europe/London.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';

function freebie_downloads_schema(): void {
    static $done = false;
    if ($done) { return; }
    db()->exec("CREATE TABLE IF NOT EXISTS freebie_downloads (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        freebie_id VARCHAR(60) NOT NULL,
        member_id INT UNSIGNED NULL,
        created_at DATETIME NOT NULL,
        KEY idx_item (freebie_id, created_at),
        KEY idx_member (member_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

/** Record one download. Never throws: a tracking failure must not break the download itself. */
function freebie_download_record(string $freebieId, ?int $memberId): void {
    try {
        freebie_downloads_schema();
        db()->prepare('INSERT INTO freebie_downloads (freebie_id, member_id, created_at) VALUES (?, ?, UTC_TIMESTAMP())')->execute([$freebieId, $memberId]);
    } catch (Throwable $ex) {
        error_log('freebie download tracking error: ' . $ex->getMessage());
    }
}

function dl_london_time(?string $utc): string {
    if ($utc === null || $utc === '') { return '—'; }
    try {
        return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/London'))->format('D j M Y, H:i');
    } catch (Throwable $ex) {
        return $utc;
    }
}

/** Totals: ['total'=>int,'members'=>int,'last'=>?string(UTC),'week'=>int] */
function freebie_download_totals(): array {
    freebie_downloads_schema();
    $r = db()->query("SELECT COUNT(*) AS total, COUNT(DISTINCT member_id) AS members, MAX(created_at) AS last,
                             COALESCE(SUM(created_at > (UTC_TIMESTAMP() - INTERVAL 7 DAY)),0) AS week
                      FROM freebie_downloads")->fetch();
    return ['total' => (int)$r['total'], 'members' => (int)$r['members'], 'last' => $r['last'] !== null ? (string)$r['last'] : null, 'week' => (int)$r['week']];
}

/** Per freebie id: id => ['downloads'=>int,'members'=>int,'last'=>?string(UTC)] */
function freebie_download_by_item(): array {
    freebie_downloads_schema();
    $out = [];
    foreach (db()->query('SELECT freebie_id, COUNT(*) AS downloads, COUNT(DISTINCT member_id) AS members, MAX(created_at) AS last FROM freebie_downloads GROUP BY freebie_id')->fetchAll() as $r) {
        $out[(string)$r['freebie_id']] = ['downloads' => (int)$r['downloads'], 'members' => (int)$r['members'], 'last' => $r['last'] !== null ? (string)$r['last'] : null];
    }
    return $out;
}
