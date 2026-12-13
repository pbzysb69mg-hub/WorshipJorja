<?php
// Tribute proofs + Verified Member Badges. Members upload a screenshot of a tribute; it stays PENDING until the owner
// approves it in admin/tribute-proofs.php. Uploading NEVER verifies anyone on its own.
// Screenshots are sniffed (magic bytes + finfo + getimagesize), limited to JPG/PNG/WEBP up to 5MB, then decoded and
// re-encoded as clean JPEGs (EXIF/GPS and anything else in the original file is dropped) and stored in MySQL with a
// random key. The original upload is never kept, never written under the web root and never executed. Not web-reachable.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/kneeling_lib.php';   // reuse the image decode / re-encode pipeline

const TP_MAX_BYTES = 5 * 1024 * 1024;
const TP_PER_DAY = 3;
const TP_PLATFORMS = ['throne' => 'Throne', 'loyalfans' => 'LoyalFans', 'bank' => 'Bank / Revolut', 'other' => 'Other'];
const TP_TIERS = [
    'verified' => ['label' => 'Verified Sub', 'emoji' => '👑'],
    'paypig'   => ['label' => 'Devoted Paypig', 'emoji' => '💸'],
    'vip'      => ['label' => 'VIP Owned', 'emoji' => '🎀'],
];

function tribute_schema(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS tribute_proofs (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        handle VARCHAR(60) NOT NULL,
        platform VARCHAR(12) NOT NULL,
        amount_gbp DECIMAL(9,2) NOT NULL,
        note VARCHAR(200) NOT NULL DEFAULT '',
        status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
        tier VARCHAR(12) NULL,
        thumb_w SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        thumb_h SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        reviewed_at DATETIME NULL,
        KEY idx_status_created (status, created_at),
        KEY idx_member (member_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS tribute_proofs_data (
        id INT UNSIGNED NOT NULL PRIMARY KEY,
        img MEDIUMBLOB NOT NULL,
        thumb MEDIUMBLOB NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // One badge per member. Only ever written by the owner approving a proof.
    $pdo->exec("CREATE TABLE IF NOT EXISTS member_badges (
        member_id INT UNSIGNED NOT NULL PRIMARY KEY,
        tier VARCHAR(12) NOT NULL,
        handle VARCHAR(60) NOT NULL DEFAULT '',
        proof_id INT UNSIGNED NULL,
        granted_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function tribute_tier(string $k): array { return TP_TIERS[$k] ?? TP_TIERS['verified']; }

/** The member's badge (tier, handle, granted_at, label, emoji, serial) or null. */
function tribute_badge(int $memberId): ?array {
    static $cache = [];
    if (array_key_exists($memberId, $cache)) { return $cache[$memberId]; }
    $cache[$memberId] = null;
    try {
        tribute_schema();
        $st = db()->prepare('SELECT tier, handle, granted_at FROM member_badges WHERE member_id = ?');
        $st->execute([$memberId]);
        if ($row = $st->fetch()) {
            $t = tribute_tier((string)$row['tier']);
            $row['label'] = $t['label'];
            $row['emoji'] = $t['emoji'];
            $row['serial'] = 'WJ-' . str_pad((string)$memberId, 5, '0', STR_PAD_LEFT);
            $cache[$memberId] = $row;
        }
    } catch (Throwable $ex) {
        error_log('tribute_badge error: ' . $ex->getMessage());
    }
    return $cache[$memberId];
}

/** The member's most recent pending submission (no image), or null. */
function tribute_pending(int $memberId): ?array {
    tribute_schema();
    $st = db()->prepare("SELECT id, handle, platform, amount_gbp, created_at FROM tribute_proofs WHERE member_id = ? AND status = 'pending' ORDER BY created_at DESC LIMIT 1");
    $st->execute([$memberId]);
    return $st->fetch() ?: null;
}

function tribute_last_rejected(int $memberId): ?array {
    tribute_schema();
    $st = db()->prepare('SELECT status, reviewed_at FROM tribute_proofs WHERE member_id = ? ORDER BY created_at DESC, id DESC LIMIT 1');
    $st->execute([$memberId]);
    $r = $st->fetch();
    return ($r && $r['status'] === 'rejected') ? $r : null;
}

function tribute_pending_count(): int {
    try { tribute_schema(); return (int)db()->query("SELECT COUNT(*) FROM tribute_proofs WHERE status = 'pending'")->fetchColumn(); }
    catch (Throwable $ex) { return 0; }
}
function tribute_nav_badge(): string {
    $n = tribute_pending_count();
    return $n > 0 ? ' <span style="background:#ff00aa;color:#fff;border-radius:9999px;padding:1px 8px;font-size:0.75rem;font-weight:700">' . $n . '</span>' : '';
}

/**
 * Validate the form fields. Returns [fields, error].
 * fields: handle, platform, amount (float), note
 */
function tribute_fields(array $post): array {
    $handle = clean_text((string)($post['handle'] ?? ''), 60);
    $platform = (string)($post['platform'] ?? '');
    $amountRaw = str_replace([',', '£', ' '], ['', '', ''], (string)($post['amount'] ?? ''));
    $note = clean_text((string)($post['note'] ?? ''), 200);
    if ($handle === '' || mb_strlen($handle, 'UTF-8') < 2) { return [[], 'Tell me your X @handle or sub name.']; }
    if (!isset(TP_PLATFORMS[$platform])) { return [[], 'Pick where you sent the tribute.']; }
    if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $amountRaw)) { return [[], 'Enter the tribute amount in pounds, e.g. 40 or 25.50.']; }
    $amount = (float)$amountRaw;
    if ($amount < 1 || $amount > 100000) { return [[], 'Enter the tribute amount in pounds, e.g. 40 or 25.50.']; }
    return [['handle' => $handle, 'platform' => $platform, 'amount' => $amount, 'note' => $note], ''];
}

/**
 * Strict upload checks, then decode + re-encode. Throws RuntimeException with a member-safe message.
 * @return array{full:string,thumb:string,tw:int,th:int}
 */
function tribute_process_upload(?array $f): array {
    if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { throw new RuntimeException('Attach your tribute screenshot first.'); }
    if (is_array($f['error'] ?? null)) { throw new RuntimeException('One screenshot at a time please.'); }
    if (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) { throw new RuntimeException('That screenshot is too big. Max 5MB please.'); }
    $tmp = (string)($f['tmp_name'] ?? '');
    if ($f['error'] !== UPLOAD_ERR_OK || $tmp === '' || !is_uploaded_file($tmp)) { throw new RuntimeException('The upload didn’t work. Please try again.'); }
    $size = (int)@filesize($tmp);
    if ($size <= 0) { throw new RuntimeException('That file looks empty. Please pick another screenshot.'); }
    if ($size > TP_MAX_BYTES) { throw new RuntimeException('That screenshot is too big. Max 5MB please.'); }
    // 1) magic bytes
    $sniff = kneeling_sniff($tmp);
    if (!in_array($sniff, ['jpeg', 'png', 'webp'], true)) { throw new RuntimeException('Only JPG, PNG or WEBP screenshots please.'); }
    // 2) finfo MIME must agree
    $mime = '';
    if (class_exists('finfo')) { $mime = (string)(new finfo(FILEINFO_MIME_TYPE))->file($tmp); }
    $okMime = ['jpeg' => ['image/jpeg', 'image/pjpeg'], 'png' => ['image/png'], 'webp' => ['image/webp']];
    if ($mime === '' || !in_array($mime, $okMime[$sniff], true)) { throw new RuntimeException('Only JPG, PNG or WEBP screenshots please.'); }
    // 3) getimagesize must parse it as a real image of sane dimensions
    $info = @getimagesize($tmp);
    if (!$info || $info[0] < 16 || $info[1] < 16 || $info[0] > 12000 || $info[1] > 12000) { throw new RuntimeException("Couldn't read that screenshot. Try a normal JPG or PNG."); }
    $gisMime = (string)($info['mime'] ?? '');
    if (!in_array($gisMime, $okMime[$sniff], true)) { throw new RuntimeException('Only JPG, PNG or WEBP screenshots please.'); }
    // 4) decode + re-encode (nothing from the original bytes is stored)
    return kneeling_process($tmp);
}

function tribute_store(int $memberId, array $fields, array $p): int {
    tribute_schema();
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO tribute_proofs (member_id, handle, platform, amount_gbp, note, status, thumb_w, thumb_h, created_at) VALUES (?,?,?,?,?,?,?,?,?)')
            ->execute([$memberId, $fields['handle'], $fields['platform'], number_format($fields['amount'], 2, '.', ''), $fields['note'], 'pending', $p['tw'], $p['th'], now_utc()]);
        $id = (int)$pdo->lastInsertId();
        $st = $pdo->prepare('INSERT INTO tribute_proofs_data (id, img, thumb) VALUES (?,?,?)');
        $st->bindValue(1, $id, PDO::PARAM_INT);
        $st->bindValue(2, $p['full'], PDO::PARAM_LOB);
        $st->bindValue(3, $p['thumb'], PDO::PARAM_LOB);
        $st->execute();
        $pdo->commit();
        return $id;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
}

/** Owner only (callers check). Approve a pending proof and grant / upgrade the member's badge. */
function tribute_approve(int $proofId, string $tier): bool {
    tribute_schema();
    if (!isset(TP_TIERS[$tier])) { return false; }
    $pdo = db();
    $st = $pdo->prepare("SELECT id, member_id, handle FROM tribute_proofs WHERE id = ? AND status = 'pending'");
    $st->execute([$proofId]);
    $row = $st->fetch();
    if (!$row) { return false; }
    $now = now_utc();
    $pdo->beginTransaction();
    try {
        $pdo->prepare("UPDATE tribute_proofs SET status = 'approved', tier = ?, reviewed_at = ? WHERE id = ?")->execute([$tier, $now, $proofId]);
        $pdo->prepare('INSERT INTO member_badges (member_id, tier, handle, proof_id, granted_at) VALUES (?,?,?,?,?)
                       ON DUPLICATE KEY UPDATE tier = VALUES(tier), handle = VALUES(handle), proof_id = VALUES(proof_id), granted_at = VALUES(granted_at)')
            ->execute([(int)$row['member_id'], $tier, (string)$row['handle'], $proofId, $now]);
        $pdo->commit();
        return true;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
}

function tribute_reject(int $proofId): bool {
    tribute_schema();
    $st = db()->prepare("UPDATE tribute_proofs SET status = 'rejected', reviewed_at = ? WHERE id = ? AND status = 'pending'");
    $st->execute([now_utc(), $proofId]);
    return $st->rowCount() > 0;
}

function tribute_revoke_badge(int $memberId): void {
    tribute_schema();
    db()->prepare('DELETE FROM member_badges WHERE member_id = ?')->execute([$memberId]);
}

function tribute_delete(int $proofId): void {
    tribute_schema();
    $pdo = db();
    $pdo->prepare('DELETE FROM tribute_proofs_data WHERE id = ?')->execute([$proofId]);
    $pdo->prepare('DELETE FROM tribute_proofs WHERE id = ?')->execute([$proofId]);
}

function tribute_delete_for_member(int $memberId): void {
    tribute_schema();
    $st = db()->prepare('SELECT id FROM tribute_proofs WHERE member_id = ?');
    $st->execute([$memberId]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) { tribute_delete((int)$id); }
    tribute_revoke_badge($memberId);
}

/** Send one stored proof image and exit. Callers have already checked the viewer is the owner/admin. */
function tribute_send_image(int $id, bool $thumb): never {
    $st = db()->prepare('SELECT ' . ($thumb ? 'thumb' : 'img') . ' FROM tribute_proofs_data WHERE id = ?');
    $st->execute([$id]);
    $bytes = $st->fetchColumn();
    if ($bytes === false || $bytes === null || $bytes === '') {
        http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); echo 'Not found.'; exit;
    }
    $bytes = (string)$bytes;
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: private, no-store');
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow, noimageindex');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Content-Disposition: inline; filename="tribute-proof-' . $id . '.jpg"');
    echo $bytes;
    exit;
}

/** Small HTML badge pill for nav / account. */
function tribute_badge_pill(?array $b): string {
    if (!$b) { return ''; }
    return '<span class="wj-vbadge" title="Verified by Jorja">' . e($b['emoji']) . ' ' . e(strtoupper($b['label'])) . '</span>';
}
