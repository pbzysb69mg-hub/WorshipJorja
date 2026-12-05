<?php
// Members-only anonymous confession wall. member_id is stored for moderation only and never shown.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';

const CONFESSION_MAX = 500;
const CONFESSION_PER_DAY = 3;

function confessions_schema(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    db()->exec("CREATE TABLE IF NOT EXISTS confessions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        alias_num SMALLINT UNSIGNED NOT NULL,
        body VARCHAR(500) NOT NULL,
        status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        created_at DATETIME NOT NULL,
        decided_at DATETIME NULL,
        reported_at DATETIME NULL,
        report_count INT UNSIGNED NOT NULL DEFAULT 0,
        KEY idx_status_created (status, created_at),
        KEY idx_member (member_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function confession_blocked(string $s): ?string {
    if (preg_match('~https?://|www\.|//~i', $s)) { return 'Please don’t include links.'; }
    if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $s)) { return 'Please don’t include contact details.'; }
    if (preg_match('/(?:\+|00)?\d[\d\s().\-]{8,}\d/', $s)) { return 'Please don’t include phone numbers or contact details.'; }
    if (preg_match('/(?:^|[\s])@[A-Za-z0-9_]{2,}/u', $s)) { return 'Please don’t include @handles.'; }
    if (preg_match('/\b(?:t(?:elegram)?\.me|wa\.me|bit\.ly|tinyurl|discord(?:\.gg|app)?|snapchat|kik|onlyfans|instagram)\b/i', $s)) {
        return 'Please don’t include links or contact details.';
    }
    if (preg_match('/\b[a-z0-9-]+\.(?:com|net|org|co|uk|io|me|gg|app|info|biz)\b/i', $s)) { return 'Please don’t include links.'; }
    return null;
}

function rel_time(string $utc): string {
    $t = strtotime($utc . ' UTC');
    if ($t === false) { return ''; }
    $d = max(0, time() - $t);
    if ($d < 45) { return 'just now'; }
    if ($d < 90) { return 'a minute ago'; }
    if ($d < 3600) { return (string)intdiv($d, 60) . ' minutes ago'; }
    if ($d < 5400) { return 'an hour ago'; }
    if ($d < 86400) { return (string)intdiv($d, 3600) . ' hours ago'; }
    if ($d < 172800) { return 'yesterday'; }
    if ($d < 86400 * 40) { return (string)intdiv($d, 86400) . ' days ago'; }
    return gmdate('j M Y', $t);
}

function confession_public_row(array $r, bool $mine = false): array {
    $out = [
        'id' => (int)$r['id'],
        'alias' => 'Anonymous sub #' . str_pad((string)$r['alias_num'], 4, '0', STR_PAD_LEFT),
        'body' => (string)$r['body'],
        'when' => rel_time((string)$r['created_at']),
        'status' => (string)$r['status'],
        'mine' => $mine,
        'reported' => $mine ? false : ((int)($r['report_count'] ?? 0) > 0 && false), // placeholder, set by caller if needed
    ];
    return $out;
}

function confessions_delete_for_member(int $memberId): void {
    confessions_schema();
    db()->prepare('DELETE FROM confessions WHERE member_id = ?')->execute([$memberId]);
}
