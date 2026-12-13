<?php
// Control App ("toy file"). Consensual BM / control roleplay. Members enrol themselves, choose what they share, and can
// withdraw at any time. Nothing here touches the phone itself: no background tracking, everything is sent by the member.
// Images are sniffed, decoded and re-encoded (EXIF/GPS dropped) and stored in MySQL; served only via admin/control-img.php.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/kneeling_lib.php';

const CTL_CONSENT_TEXT = "I'm 18+. This is consensual BM/control roleplay. I enrol myself, I choose what I share, and I can withdraw and uninstall at any time. Nothing is shared outside this arrangement. Location and photos I submit are stored privately and deleted when I leave.";
const CTL_MAX_BYTES = 8 * 1024 * 1024;
const CTL_UPLOADS_PER_DAY = 40;
const CTL_PROOF_KINDS = ['enrol' => 'Enrolment', 'weekly' => 'Weekly fee', 'buyout' => 'Buyout', 'addon' => 'Add-on', 'owed' => 'Tribute owed'];
const CTL_LINK_HOSTS = ['throne.com', 'www.throne.com', 'loyalfans.com', 'www.loyalfans.com', 'tinylf.com', 'www.tinylf.com'];

function ctl_cfg_file(): array {
    static $c = null;
    if ($c === null) { $c = require __DIR__ . '/control_config.php'; }
    return $c;
}

function control_schema(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS control_settings (k VARCHAR(40) NOT NULL PRIMARY KEY, v TEXT NOT NULL, updated_at DATETIME NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS control_toys (
        member_id INT UNSIGNED NOT NULL PRIMARY KEY,
        handle VARCHAR(60) NOT NULL DEFAULT '',
        status ENUM('pending','active','released','withdrawn') NOT NULL DEFAULT 'pending',
        consent_text VARCHAR(400) NOT NULL,
        consent_at DATETIME NOT NULL,
        enrolled_at DATETIME NULL,
        paid_until DATETIME NULL,
        fee_dismissed_for DATETIME NULL,
        buyout_amount DECIMAL(9,2) NULL,
        buyout_deadline DATETIME NULL,
        kidslox_until DATETIME NULL,
        pin_hash VARCHAR(255) NULL,
        device_json TEXT NULL,
        notes TEXT NULL,
        withdraw_requested_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        KEY idx_status (status)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS control_proofs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        kind VARCHAR(10) NOT NULL,
        addon_key VARCHAR(20) NULL,
        amount_gbp DECIMAL(9,2) NOT NULL,
        note VARCHAR(200) NOT NULL DEFAULT '',
        media_id INT UNSIGNED NULL,
        status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        created_at DATETIME NOT NULL,
        reviewed_at DATETIME NULL,
        KEY idx_status (status, created_at), KEY idx_member (member_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS control_media (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        kind VARCHAR(10) NOT NULL,
        tw SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        th SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        img MEDIUMBLOB NOT NULL,
        thumb MEDIUMBLOB NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_member (member_id, kind)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS control_tasks (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        title VARCHAR(120) NOT NULL,
        details VARCHAR(1000) NOT NULL DEFAULT '',
        needs_photo TINYINT(1) NOT NULL DEFAULT 1,
        due_at DATETIME NOT NULL,
        status ENUM('open','submitted','approved','rejected') NOT NULL DEFAULT 'open',
        response VARCHAR(1000) NOT NULL DEFAULT '',
        media_id INT UNSIGNED NULL,
        submitted_at DATETIME NULL,
        reviewed_at DATETIME NULL,
        alert_dismissed TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        KEY idx_member (member_id), KEY idx_due (status, due_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS control_checkins (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        prompt VARCHAR(300) NOT NULL,
        needs_location TINYINT(1) NOT NULL DEFAULT 0,
        due_at DATETIME NOT NULL,
        response VARCHAR(1000) NULL,
        lat DECIMAL(9,6) NULL, lng DECIMAL(9,6) NULL, accuracy_m INT UNSIGNED NULL,
        media_id INT UNSIGNED NULL,
        answered_at DATETIME NULL,
        alert_dismissed TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        KEY idx_member (member_id), KEY idx_due (answered_at, due_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS control_locations (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        lat DECIMAL(9,6) NOT NULL, lng DECIMAL(9,6) NOT NULL, accuracy_m INT UNSIGNED NULL,
        note VARCHAR(200) NOT NULL DEFAULT '',
        source VARCHAR(12) NOT NULL DEFAULT 'manual',
        created_at DATETIME NOT NULL,
        KEY idx_member (member_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS control_lockdowns (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        reason VARCHAR(300) NOT NULL DEFAULT '',
        starts_at DATETIME NOT NULL,
        ends_at DATETIME NOT NULL,
        ended_early_at DATETIME NULL,
        obeyed_at DATETIME NULL,
        broke_at DATETIME NULL,
        alert_dismissed TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        KEY idx_member (member_id, ends_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS control_ledger (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        amount_gbp DECIMAL(9,2) NOT NULL,
        note VARCHAR(200) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        KEY idx_member (member_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS control_events (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        event VARCHAR(40) NOT NULL,
        detail VARCHAR(400) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        KEY idx_member (member_id, created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // GDPR: withdrawal requests nobody processed in time are deleted automatically.
    $days = (int)(ctl_cfg_file()['withdraw_auto_days'] ?? 7);
    if (random_int(1, 5) === 1) {
        $st = $pdo->query("SELECT member_id FROM control_toys WHERE withdraw_requested_at IS NOT NULL AND withdraw_requested_at < (UTC_TIMESTAMP() - INTERVAL " . max(1, $days) . " DAY)");
        foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $mid) { control_delete_for_member((int)$mid); }
    }
}

// ---------------- settings ----------------
function ctl_valid_link(string $u): bool {
    $p = parse_url(trim($u));
    return is_array($p) && ($p['scheme'] ?? '') === 'https' && in_array(strtolower((string)($p['host'] ?? '')), CTL_LINK_HOSTS, true);
}

/** Effective settings: control_config.php defaults, overridden by anything saved in the Owner panel. */
function control_settings(): array {
    static $s = null;
    if ($s !== null) { return $s; }
    $c = ctl_cfg_file();
    $s = ['prices' => $c['prices'], 'links' => $c['links'], 'addons' => $c['addons']];
    try {
        control_schema();
        foreach (db()->query('SELECT k, v FROM control_settings')->fetchAll() as $row) {
            $v = json_decode((string)$row['v'], true);
            if ($row['k'] === 'prices' && is_array($v)) { foreach ($v as $k => $p) { if (isset($s['prices'][$k]) && is_numeric($p)) { $s['prices'][$k] = (float)$p; } } }
            if ($row['k'] === 'links' && is_array($v)) { foreach ($v as $k => $u) { if (isset($s['links'][$k]) && is_string($u) && $u !== '' && ctl_valid_link($u)) { $s['links'][$k] = $u; } } }
            if ($row['k'] === 'addons' && is_array($v)) {
                foreach ($v as $k => $a) {
                    if (isset($s['addons'][$k]) && is_array($a)) {
                        if (isset($a['label']) && is_string($a['label']) && $a['label'] !== '') { $s['addons'][$k]['label'] = $a['label']; }
                        if (isset($a['price']) && is_numeric($a['price'])) { $s['addons'][$k]['price'] = (float)$a['price']; }
                        if (array_key_exists('enabled', $a)) { $s['addons'][$k]['enabled'] = (bool)$a['enabled']; }
                    }
                }
            }
        }
    } catch (Throwable $ex) { error_log('control_settings: ' . $ex->getMessage()); }
    foreach ($s['links'] as $k => $u) { if (!is_string($u) || !ctl_valid_link($u)) { $s['links'][$k] = (string)$c['fallback_link']; } }
    return $s;
}
function control_save_setting(string $k, array $v): void {
    db()->prepare('INSERT INTO control_settings (k, v, updated_at) VALUES (?,?,?) ON DUPLICATE KEY UPDATE v = VALUES(v), updated_at = VALUES(updated_at)')
        ->execute([$k, json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), now_utc()]);
}
function ctl_price(string $k): float { return (float)(control_settings()['prices'][$k] ?? 0); }
function ctl_link(string $k): string { return (string)(control_settings()['links'][$k] ?? ctl_cfg_file()['fallback_link']); }
function ctl_addons(): array { return array_filter(control_settings()['addons'], static fn($a) => ($a['enabled'] ?? true)); }

// ---------------- time helpers ----------------
function ctl_ts(?string $utc): int { return $utc ? (int)strtotime($utc . ' UTC') : 0; }
function ctl_plus(int $seconds, ?string $from = null): string { return gmdate('Y-m-d H:i:s', ($from ? ctl_ts($from) : time()) + $seconds); }
function ctl_uk(?string $utc, string $fmt = 'D j M, H:i'): string {
    if (!$utc) { return '—'; }
    return (new DateTimeImmutable($utc, new DateTimeZone('UTC')))->setTimezone(new DateTimeZone('Europe/London'))->format($fmt);
}
function ctl_ago(int $secs): string {
    $secs = max(0, $secs);
    if ($secs < 3600) { return max(1, intdiv($secs, 60)) . 'm'; }
    if ($secs < 86400) { return intdiv($secs, 3600) . 'h ' . intdiv($secs % 3600, 60) . 'm'; }
    return intdiv($secs, 86400) . 'd ' . intdiv($secs % 86400, 3600) . 'h';
}

// ---------------- toys ----------------
function control_toy(int $memberId): ?array {
    control_schema();
    $st = db()->prepare('SELECT * FROM control_toys WHERE member_id = ?');
    $st->execute([$memberId]);
    return $st->fetch() ?: null;
}
function control_event(int $memberId, string $event, string $detail = ''): void {
    db()->prepare('INSERT INTO control_events (member_id, event, detail, created_at) VALUES (?,?,?,?)')->execute([$memberId, mb_substr($event, 0, 40), mb_substr($detail, 0, 400), now_utc()]);
}
function control_touch(int $memberId): void { db()->prepare('UPDATE control_toys SET updated_at = ? WHERE member_id = ?')->execute([now_utc(), $memberId]); }
function control_owed(int $memberId): float {
    $st = db()->prepare('SELECT COALESCE(SUM(amount_gbp),0) FROM control_ledger WHERE member_id = ?');
    $st->execute([$memberId]);
    return (float)$st->fetchColumn();
}
function control_ledger_add(int $memberId, float $amount, string $note): void {
    db()->prepare('INSERT INTO control_ledger (member_id, amount_gbp, note, created_at) VALUES (?,?,?,?)')->execute([$memberId, number_format($amount, 2, '.', ''), mb_substr($note, 0, 200), now_utc()]);
}
function control_active_lockdown(int $memberId): ?array {
    $st = db()->prepare('SELECT * FROM control_lockdowns WHERE member_id = ? AND ended_early_at IS NULL AND starts_at <= ? AND ends_at > ? ORDER BY ends_at DESC LIMIT 1');
    $n = now_utc();
    $st->execute([$memberId, $n, $n]);
    return $st->fetch() ?: null;
}
/** A finished lockdown still waiting for "I obeyed" (within or past the grace period). */
function control_unconfirmed_lockdown(int $memberId): ?array {
    $st = db()->prepare('SELECT * FROM control_lockdowns WHERE member_id = ? AND ended_early_at IS NULL AND obeyed_at IS NULL AND broke_at IS NULL AND ends_at <= ? ORDER BY ends_at DESC LIMIT 1');
    $st->execute([$memberId, now_utc()]);
    return $st->fetch() ?: null;
}
function control_add_lockdown(int $memberId, int $hours, string $reason, int $startInHours = 0): void {
    $start = ctl_plus($startInHours * 3600);
    db()->prepare('INSERT INTO control_lockdowns (member_id, reason, starts_at, ends_at, created_at) VALUES (?,?,?,?,?)')
        ->execute([$memberId, mb_substr($reason, 0, 300), $start, ctl_plus($hours * 3600, $start), now_utc()]);
    control_event($memberId, 'lockdown_set', $hours . 'h' . ($reason !== '' ? ': ' . $reason : ''));
}
function control_add_checkin(int $memberId, string $prompt, int $dueMinutes, bool $needsLoc): void {
    db()->prepare('INSERT INTO control_checkins (member_id, prompt, needs_location, due_at, created_at) VALUES (?,?,?,?,?)')
        ->execute([$memberId, mb_substr($prompt, 0, 300), $needsLoc ? 1 : 0, ctl_plus(max(5, $dueMinutes) * 60), now_utc()]);
    control_event($memberId, 'checkin_sent', $prompt);
}
function control_add_task(int $memberId, string $title, string $details, int $dueHours, bool $needsPhoto): void {
    db()->prepare('INSERT INTO control_tasks (member_id, title, details, needs_photo, due_at, created_at) VALUES (?,?,?,?,?,?)')
        ->execute([$memberId, mb_substr($title, 0, 120), mb_substr($details, 0, 1000), $needsPhoto ? 1 : 0, ctl_plus(max(1, $dueHours) * 3600), now_utc()]);
    control_event($memberId, 'task_set', $title);
}

// ---------------- uploads ----------------
/** Strict checks, then decode + re-encode (nothing from the original bytes is kept). Throws RuntimeException (member-safe). */
function control_process_upload(?array $f, bool $required = true): ?array {
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        if ($required) { throw new RuntimeException('Attach the photo first, toy.'); }
        return null;
    }
    if (is_array($f['error'] ?? null)) { throw new RuntimeException('One photo at a time.'); }
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) { throw new RuntimeException('That photo is too big. Max 8MB.'); }
    $tmp = (string)($f['tmp_name'] ?? '');
    if ($f['error'] !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) { throw new RuntimeException('The upload didn’t work. Try again.'); }
    $size = (int)@filesize($tmp);
    if ($size <= 0 || $size > CTL_MAX_BYTES) { throw new RuntimeException('That photo is empty or too big. Max 8MB.'); }
    $sniff = kneeling_sniff($tmp);
    if (!in_array($sniff, ['jpeg', 'png', 'webp', 'heic'], true)) { throw new RuntimeException('Only JPG, PNG, WEBP or HEIC photos.'); }
    if ($sniff !== 'heic') {
        $okMime = ['jpeg' => ['image/jpeg', 'image/pjpeg'], 'png' => ['image/png'], 'webp' => ['image/webp']];
        $mime = class_exists('finfo') ? (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp) : '';
        if (!in_array($mime, $okMime[$sniff], true)) { throw new RuntimeException('Only JPG, PNG, WEBP or HEIC photos.'); }
        $info = @getimagesize($tmp);
        if (!$info || $info[0] < 16 || $info[1] < 16 || $info[0] > 12000 || $info[1] > 12000) { throw new RuntimeException("Couldn't read that photo."); }
    }
    return kneeling_process($tmp);
}
function control_uploads_today(int $memberId): int {
    $st = db()->prepare('SELECT COUNT(*) FROM control_media WHERE member_id = ? AND created_at > (UTC_TIMESTAMP() - INTERVAL 1 DAY)');
    $st->execute([$memberId]);
    return (int)$st->fetchColumn();
}
function control_store_media(int $memberId, string $kind, array $p): int {
    if (control_uploads_today($memberId) >= CTL_UPLOADS_PER_DAY) { throw new RuntimeException('Upload limit reached for today. Calm down.'); }
    $st = db()->prepare('INSERT INTO control_media (member_id, kind, tw, th, img, thumb, created_at) VALUES (?,?,?,?,?,?,?)');
    $st->bindValue(1, $memberId, PDO::PARAM_INT);
    $st->bindValue(2, $kind);
    $st->bindValue(3, (int)$p['tw'], PDO::PARAM_INT);
    $st->bindValue(4, (int)$p['th'], PDO::PARAM_INT);
    $st->bindValue(5, $p['full'], PDO::PARAM_LOB);
    $st->bindValue(6, $p['thumb'], PDO::PARAM_LOB);
    $st->bindValue(7, now_utc());
    $st->execute();
    return (int)db()->lastInsertId();
}
/** Admin only (callers check). */
function control_send_image(int $id, bool $thumb): never {
    $st = db()->prepare('SELECT ' . ($thumb ? 'thumb' : 'img') . ' FROM control_media WHERE id = ?');
    $st->execute([$id]);
    $bytes = $st->fetchColumn();
    if ($bytes === false || $bytes === null || $bytes === '') { http_response_code(404); header('Content-Type: text/plain'); header('Cache-Control: no-store'); echo 'Not found.'; exit; }
    $bytes = (string)$bytes;
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow, noimageindex');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    echo $bytes;
    exit;
}

// ---------------- proofs ----------------
function control_add_proof(int $memberId, string $kind, ?string $addon, float $amount, string $note, int $mediaId): int {
    db()->prepare('INSERT INTO control_proofs (member_id, kind, addon_key, amount_gbp, note, media_id, created_at) VALUES (?,?,?,?,?,?,?)')
        ->execute([$memberId, $kind, $addon, number_format($amount, 2, '.', ''), mb_substr($note, 0, 200), $mediaId, now_utc()]);
    $id = (int)db()->lastInsertId();
    control_event($memberId, 'proof_' . $kind, price_label($amount) . ($addon ? ' · ' . $addon : ''));
    return $id;
}
function control_pending_proof(int $memberId, string $kind): ?array {
    $st = db()->prepare("SELECT * FROM control_proofs WHERE member_id = ? AND kind = ? AND status = 'pending' ORDER BY id DESC LIMIT 1");
    $st->execute([$memberId, $kind]);
    return $st->fetch() ?: null;
}
function control_pending_count(): int {
    try { control_schema(); return (int)db()->query("SELECT COUNT(*) FROM control_proofs WHERE status = 'pending' AND member_id NOT IN (SELECT id FROM members WHERE is_test = 1)")->fetchColumn()
        + (int)db()->query("SELECT COUNT(*) FROM control_tasks WHERE status = 'submitted' AND member_id NOT IN (SELECT id FROM members WHERE is_test = 1)")->fetchColumn()
        + (int)db()->query("SELECT COUNT(*) FROM control_toys WHERE withdraw_requested_at IS NOT NULL AND member_id NOT IN (SELECT id FROM members WHERE is_test = 1)")->fetchColumn()
        + rit_pending_count(); }
    catch (Throwable $ex) { return 0; }
}

/** Owner only. Applies the effect of an approved proof. */
function control_approve_proof(int $proofId): string {
    $pdo = db();
    $st = $pdo->prepare("SELECT * FROM control_proofs WHERE id = ? AND status = 'pending'");
    $st->execute([$proofId]);
    $p = $st->fetch();
    if (!$p) { return 'That proof was already reviewed.'; }
    $mid = (int)$p['member_id'];
    $toy = control_toy($mid);
    if (!$toy) { return 'That toy no longer exists.'; }
    $now = now_utc();
    $pdo->prepare("UPDATE control_proofs SET status = 'approved', reviewed_at = ? WHERE id = ?")->execute([$now, $proofId]);
    $amt = (float)$p['amount_gbp'];
    $cfg = ctl_cfg_file();
    switch ($p['kind']) {
        case 'enrol':
            $pdo->prepare("UPDATE control_toys SET status = 'active', enrolled_at = COALESCE(enrolled_at, ?), paid_until = ?, buyout_amount = COALESCE(buyout_amount, ?), buyout_deadline = COALESCE(buyout_deadline, ?), updated_at = ? WHERE member_id = ?")
                ->execute([$now, ctl_plus(7 * 86400), number_format(ctl_price('buyout'), 2, '.', ''), ctl_plus((int)$cfg['buyout_days'] * 86400), $now, $mid]);
            control_event($mid, 'enrolled', 'Enrolment approved (' . price_label($amt) . '), first week covered');
            return 'Enrolment approved. Toy is ACTIVE, first week covered.';
        case 'weekly':
            control_extend_week($mid);
            return 'Weekly fee approved. Paid up for another week.';
        case 'buyout':
            control_event($mid, 'buyout_paid', price_label($amt) . ' buyout proof approved. Release them when you are ready.');
            return 'Buyout proof approved. Use "Release buyout" in their file when you are ready.';
        case 'owed':
            control_ledger_add($mid, -$amt, 'Paid off (proof #' . $proofId . ')');
            control_event($mid, 'owed_paid', price_label($amt));
            return 'Payment approved and taken off what they owe.';
        case 'addon':
            $k = (string)$p['addon_key'];
            if ($k === 'kidslox') {
                $base = max(time(), ctl_ts($toy['kidslox_until']));
                $pdo->prepare('UPDATE control_toys SET kidslox_until = ? WHERE member_id = ?')->execute([gmdate('Y-m-d H:i:s', $base + 7 * 86400), $mid]);
            } elseif ($k === 'lockdown') {
                control_add_lockdown($mid, 24, 'Paid add-on: extra lockdown');
            } elseif ($k === 'ping') {
                control_add_checkin($mid, 'Location ping. Send me where you are. Now.', 30, true);
            }
            control_event($mid, 'addon_approved', $k . ' (' . price_label($amt) . ')');
            return 'Add-on approved' . ($k === 'lockdown' ? ' (24h lockdown started)' : ($k === 'ping' ? ' (location ping sent, 30 min deadline)' : ($k === 'kidslox' ? ' (Kidslox tier +1 week)' : ''))) . '.';
    }
    return 'Approved.';
}
function control_extend_week(int $memberId): void {
    $toy = control_toy($memberId);
    if (!$toy) { return; }
    $base = max(time(), ctl_ts($toy['paid_until']));
    db()->prepare('UPDATE control_toys SET paid_until = ?, updated_at = ? WHERE member_id = ?')->execute([gmdate('Y-m-d H:i:s', $base + 7 * 86400), now_utc(), $memberId]);
    control_event($memberId, 'week_paid', 'Paid until ' . ctl_uk(gmdate('Y-m-d H:i:s', $base + 7 * 86400)));
}
function control_reject_proof(int $proofId): bool {
    $st = db()->prepare("UPDATE control_proofs SET status = 'rejected', reviewed_at = ? WHERE id = ? AND status = 'pending'");
    $st->execute([now_utc(), $proofId]);
    return $st->rowCount() > 0;
}

// ---------------- missed alerts (computed on page load) ----------------
/** Every missed item for active toys: type, id, member_id, handle, label, overdue (secs). */
function control_missed(?int $onlyMember = null): array {
    control_schema();
    $pdo = db();
    $w = $onlyMember ? ' AND t.member_id = ' . (int)$onlyMember : '';
    $out = [];
    $now = time();
    $N = $pdo->quote(gmdate('Y-m-d H:i:s', $now));
    $q = $pdo->query("SELECT k.id, k.member_id, k.title, k.due_at, t.handle FROM control_tasks k JOIN control_toys t ON t.member_id = k.member_id
                      WHERE t.status = 'active' AND t.member_id NOT IN (SELECT id FROM members WHERE is_test = 1) AND k.status = 'open' AND k.alert_dismissed = 0 AND k.due_at < $N$w ORDER BY k.due_at");
    foreach ($q as $r) { $out[] = ['type' => 'task', 'id' => (int)$r['id'], 'member_id' => (int)$r['member_id'], 'handle' => $r['handle'], 'label' => 'Task not done: ' . $r['title'], 'overdue' => $now - ctl_ts($r['due_at'])]; }
    $q = $pdo->query("SELECT c.id, c.member_id, c.prompt, c.due_at, t.handle FROM control_checkins c JOIN control_toys t ON t.member_id = c.member_id
                      WHERE t.status = 'active' AND t.member_id NOT IN (SELECT id FROM members WHERE is_test = 1) AND c.answered_at IS NULL AND c.alert_dismissed = 0 AND c.due_at < $N$w ORDER BY c.due_at");
    foreach ($q as $r) { $out[] = ['type' => 'checkin', 'id' => (int)$r['id'], 'member_id' => (int)$r['member_id'], 'handle' => $r['handle'], 'label' => 'Missed check-in: ' . $r['prompt'], 'overdue' => $now - ctl_ts($r['due_at'])]; }
    $q = $pdo->query("SELECT member_id, handle, paid_until FROM control_toys t WHERE status = 'active' AND t.member_id NOT IN (SELECT id FROM members WHERE is_test = 1) AND paid_until < $N AND (fee_dismissed_for IS NULL OR fee_dismissed_for <> paid_until)$w");
    foreach ($q as $r) { $out[] = ['type' => 'fee', 'id' => (int)$r['member_id'], 'member_id' => (int)$r['member_id'], 'handle' => $r['handle'], 'label' => 'Weekly fee overdue (' . price_label(ctl_price('weekly')) . ')', 'overdue' => $now - ctl_ts($r['paid_until'])]; }
    $grace = (int)(ctl_cfg_file()['lock_grace_h'] ?? 2);
    $q = $pdo->query("SELECT l.id, l.member_id, l.ends_at, l.broke_at, t.handle FROM control_lockdowns l JOIN control_toys t ON t.member_id = l.member_id
                      WHERE t.status = 'active' AND t.member_id NOT IN (SELECT id FROM members WHERE is_test = 1) AND l.alert_dismissed = 0 AND l.ended_early_at IS NULL AND l.obeyed_at IS NULL
                      AND (l.broke_at IS NOT NULL OR l.ends_at < ($N - INTERVAL $grace HOUR))$w");
    foreach ($q as $r) {
        $broke = $r['broke_at'] !== null;
        $out[] = ['type' => 'lockdown', 'id' => (int)$r['id'], 'member_id' => (int)$r['member_id'], 'handle' => $r['handle'],
                  'label' => $broke ? 'Confessed to breaking lockdown' : 'Never confirmed obeying lockdown', 'overdue' => $now - ($broke ? ctl_ts($r['broke_at']) : ctl_ts($r['ends_at']) + $grace * 3600)];
    }
    foreach (rit_missed($onlyMember ?: null) as $ra) { $out[] = $ra; }   // daily rituals, proof pings, receipts
    usort($out, static fn($a, $b) => $b['overdue'] <=> $a['overdue']);
    return $out;
}
function control_dismiss_alert(string $type, int $id): void {
    $pdo = db();
    if ($type === 'task') { $pdo->prepare('UPDATE control_tasks SET alert_dismissed = 1 WHERE id = ?')->execute([$id]); }
    elseif ($type === 'checkin') { $pdo->prepare('UPDATE control_checkins SET alert_dismissed = 1 WHERE id = ?')->execute([$id]); }
    elseif ($type === 'lockdown') { $pdo->prepare('UPDATE control_lockdowns SET alert_dismissed = 1 WHERE id = ?')->execute([$id]); }
    elseif ($type === 'fee') { $pdo->prepare('UPDATE control_toys SET fee_dismissed_for = paid_until WHERE member_id = ?')->execute([$id]); }
    elseif ($type === 'rit_daily' || $type === 'rit_ping') { rit_dismiss($type, $id); }
}
/** Missed items for the test toy only (shown in the separate TEST box). */
function control_missed_test(): array {
    control_schema();
    $t = db()->query('SELECT id FROM members WHERE is_test = 1 ORDER BY id LIMIT 1')->fetchColumn();
    if (!$t) { return []; }
    $mid = (int)$t;
    $pdo = db(); $out = []; $now = time(); $N = $pdo->quote(gmdate('Y-m-d H:i:s', $now));
    $q = $pdo->prepare("SELECT k.id, k.title, k.due_at FROM control_tasks k JOIN control_toys t ON t.member_id = k.member_id WHERE k.member_id = ? AND t.status = 'active' AND k.status = 'open' AND k.alert_dismissed = 0 AND k.due_at < $N");
    $q->execute([$mid]); foreach ($q as $r) { $out[] = ['type' => 'task', 'id' => (int)$r['id'], 'member_id' => $mid, 'handle' => 'TEST', 'label' => 'Task not done: ' . $r['title'], 'overdue' => $now - ctl_ts($r['due_at'])]; }
    $q = $pdo->prepare("SELECT c.id, c.prompt, c.due_at FROM control_checkins c JOIN control_toys t ON t.member_id = c.member_id WHERE c.member_id = ? AND t.status = 'active' AND c.answered_at IS NULL AND c.alert_dismissed = 0 AND c.due_at < $N");
    $q->execute([$mid]); foreach ($q as $r) { $out[] = ['type' => 'checkin', 'id' => (int)$r['id'], 'member_id' => $mid, 'handle' => 'TEST', 'label' => 'Missed check-in: ' . $r['prompt'], 'overdue' => $now - ctl_ts($r['due_at'])]; }
    $q = $pdo->prepare("SELECT paid_until FROM control_toys WHERE member_id = ? AND status = 'active' AND paid_until < $N AND (fee_dismissed_for IS NULL OR fee_dismissed_for <> paid_until)");
    $q->execute([$mid]); foreach ($q as $r) { $out[] = ['type' => 'fee', 'id' => $mid, 'member_id' => $mid, 'handle' => 'TEST', 'label' => 'Weekly fee overdue (' . price_label(ctl_price('weekly')) . ')', 'overdue' => $now - ctl_ts($r['paid_until'])]; }
    $grace = (int)(ctl_cfg_file()['lock_grace_h'] ?? 2);
    $q = $pdo->prepare("SELECT l.id, l.ends_at, l.broke_at FROM control_lockdowns l JOIN control_toys t ON t.member_id = l.member_id WHERE l.member_id = ? AND t.status = 'active' AND l.alert_dismissed = 0 AND l.ended_early_at IS NULL AND l.obeyed_at IS NULL AND (l.broke_at IS NOT NULL OR l.ends_at < ($N - INTERVAL $grace HOUR))");
    $q->execute([$mid]); foreach ($q as $r) { $b = $r['broke_at'] !== null; $out[] = ['type' => 'lockdown', 'id' => (int)$r['id'], 'member_id' => $mid, 'handle' => 'TEST', 'label' => $b ? 'Confessed to breaking lockdown' : 'Never confirmed obeying lockdown', 'overdue' => $now - ($b ? ctl_ts($r['broke_at']) : ctl_ts($r['ends_at']) + $grace * 3600)]; }
    foreach (rit_missed(null, true) as $ra) { $out[] = $ra; }
    return $out;
}
function control_missed_count(): int { try { return count(control_missed()); } catch (Throwable $ex) { return 0; } }

// ---------------- deletion ----------------
/** Delete everything the Control App holds about a member (withdrawal, account deletion, owner delete). */
function control_delete_for_member(int $memberId): void {
    control_schema();
    $pdo = db();
    foreach (['control_media', 'control_proofs', 'control_tasks', 'control_checkins', 'control_locations', 'control_lockdowns', 'control_ledger', 'control_events', 'control_toys'] as $t) {
        $pdo->prepare("DELETE FROM $t WHERE member_id = ?")->execute([$memberId]);
    }
    rit_delete_for_member($memberId);
    require_once __DIR__ . '/push_lib.php';
    push_delete_for_member($memberId);   // withdrawing / leaving also removes their notification subscriptions
}
/** Buyout release: they're free. Personal data goes; a released stub (handle + date) stays so they can't re-enrol by accident. */
function control_release(int $memberId): void {
    $toy = control_toy($memberId);
    if (!$toy) { return; }
    $pdo = db();
    foreach (['control_media', 'control_proofs', 'control_tasks', 'control_checkins', 'control_locations', 'control_lockdowns', 'control_ledger', 'control_events'] as $t) {
        $pdo->prepare("DELETE FROM $t WHERE member_id = ?")->execute([$memberId]);
    }
    rit_delete_for_member($memberId);
    $pdo->prepare("UPDATE control_toys SET status = 'released', device_json = NULL, pin_hash = NULL, notes = NULL, paid_until = NULL, kidslox_until = NULL, updated_at = ? WHERE member_id = ?")->execute([now_utc(), $memberId]);
    control_event($memberId, 'released', 'Bought their freedom');
}

require_once __DIR__ . '/rituals_lib.php';   // sub rituals (daily kneel/lines/mantra, proof pings, lines punishment, receipts)
