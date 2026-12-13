<?php
// Owner "Test mode": a fake is_test member ("Test Toy") that the owner can view control.php as, on the same device,
// without logging in as a member. Impersonation = a separate cookie (wj_testas) that only works while the admin session
// that switched it on is still logged in, and only ever for an is_test member. The owner's own sessions are untouched.
declare(strict_types=1);
require_once __DIR__ . '/control_lib.php';

const TEST_COOKIE = 'wj_testas';
const TEST_HOURS = 12;
const TEST_EMAIL = 'test-toy@test.invalid';   // .invalid can never receive mail

function control_test_schema(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    members_schema();
    $pdo = db();
    if (!$pdo->query("SHOW COLUMNS FROM members LIKE 'is_test'")->fetch()) {
        $pdo->exec("ALTER TABLE members ADD COLUMN is_test TINYINT(1) NOT NULL DEFAULT 0");
    }
    $pdo->exec("CREATE TABLE IF NOT EXISTS admin_sessions_live (
        sid_hash CHAR(64) NOT NULL PRIMARY KEY,
        kind VARCHAR(10) NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS control_test_sessions (
        token_hash CHAR(64) NOT NULL PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        admin_kind VARCHAR(10) NOT NULL,
        admin_sid_hash CHAR(64) NOT NULL,
        created_at DATETIME NOT NULL,
        expires_at DATETIME NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function control_test_member(): ?array {
    control_test_schema();
    $r = db()->query("SELECT id, email, display_name, created_at FROM members WHERE is_test = 1 ORDER BY id LIMIT 1")->fetch();
    return $r ?: null;
}
function control_is_test(int $memberId): bool {
    control_test_schema();
    $st = db()->prepare('SELECT is_test FROM members WHERE id = ?');
    $st->execute([$memberId]);
    return (int)$st->fetchColumn() === 1;
}
/** SQL fragment: member ids that are test members. */
function control_test_ids_sql(): string { return 'SELECT id FROM members WHERE is_test = 1'; }

function control_test_create(): int {
    $t = control_test_member();
    if ($t) { return (int)$t['id']; }
    $now = now_utc();
    db()->prepare("INSERT INTO members (email, display_name, password_hash, session_ver, adult_confirmed_at, marketing_consent_at, created_at, role, is_test)
                   VALUES (?, 'Test Toy 🧪', ?, 1, ?, NULL, ?, 'member', 1)")
        ->execute([TEST_EMAIL, password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT), $now, $now]);
    return (int)db()->lastInsertId();
}
/** Wipe the test toy's Control data + notification subscriptions; the test member itself stays, NOT enrolled. */
function control_test_reset(): bool {
    $t = control_test_member();
    if (!$t) { return false; }
    control_delete_for_member((int)$t['id']);
    return true;
}
function control_test_delete(): bool {
    $t = control_test_member();
    if (!$t) { return false; }
    $id = (int)$t['id'];
    control_delete_for_member($id);
    $pdo = db();
    foreach (['member_badges', 'member_messages', 'tribute_proofs'] as $tbl) {
        try { $pdo->prepare("DELETE FROM $tbl WHERE member_id = ?")->execute([$id]); } catch (Throwable $ex) { /* table may not exist */ }
    }
    $pdo->prepare('DELETE FROM members WHERE id = ? AND is_test = 1')->execute([$id]);
    $pdo->prepare('DELETE FROM control_test_sessions WHERE member_id = ?')->execute([$id]);
    control_test_clear_cookie();
    return true;
}
/** Shortcut: put the test toy straight into "approved" (active, first week covered, no PIN yet). */
function control_test_skip_approve(): bool {
    $t = control_test_member();
    if (!$t) { return false; }
    $mid = (int)$t['id'];
    $now = now_utc();
    $cfg = ctl_cfg_file();
    db()->prepare("INSERT INTO control_toys (member_id, handle, status, consent_text, consent_at, enrolled_at, paid_until, buyout_amount, buyout_deadline, created_at, updated_at)
                   VALUES (?, 'Test Toy 🧪', 'active', ?, ?, ?, ?, ?, ?, ?, ?)
                   ON DUPLICATE KEY UPDATE status = 'active', enrolled_at = COALESCE(enrolled_at, VALUES(enrolled_at)), paid_until = COALESCE(paid_until, VALUES(paid_until)),
                     buyout_amount = COALESCE(buyout_amount, VALUES(buyout_amount)), buyout_deadline = COALESCE(buyout_deadline, VALUES(buyout_deadline)), withdraw_requested_at = NULL, updated_at = VALUES(updated_at)")
        ->execute([$mid, defined('CTL_CONSENT_TEXT') ? CTL_CONSENT_TEXT : 'test', $now, $now, ctl_plus(7 * 86400), number_format(ctl_price('buyout'), 2, '.', ''), ctl_plus((int)$cfg['buyout_days'] * 86400), $now, $now]);
    control_event($mid, 'enrolled', 'TEST: skip to approved');
    return true;
}

// ---------------- admin session liveness ----------------
function admin_live_add(string $kind): void {
    try {
        control_test_schema();
        db()->prepare('INSERT IGNORE INTO admin_sessions_live (sid_hash, kind, created_at) VALUES (?,?,?)')->execute([hash('sha256', session_id()), $kind, now_utc()]);
        if (random_int(1, 20) === 1) { db()->exec('DELETE FROM admin_sessions_live WHERE created_at < (UTC_TIMESTAMP() - INTERVAL 30 DAY)'); }
    } catch (Throwable $ex) { error_log('admin_live_add: ' . $ex->getMessage()); }
}
function admin_live_remove(): void {
    try {
        control_test_schema();
        $h = hash('sha256', session_id());
        db()->prepare('DELETE FROM admin_sessions_live WHERE sid_hash = ?')->execute([$h]);
        db()->prepare('DELETE FROM control_test_sessions WHERE admin_sid_hash = ?')->execute([$h]);
    } catch (Throwable $ex) { error_log('admin_live_remove: ' . $ex->getMessage()); }
}
function admin_live_ok(string $sidHash): bool {
    $st = db()->prepare('SELECT 1 FROM admin_sessions_live WHERE sid_hash = ?');
    $st->execute([$sidHash]);
    return (bool)$st->fetchColumn();
}

// ---------------- impersonation ----------------
function control_test_set_cookie(string $v, int $expires): void {
    if (!headers_sent()) { setcookie(TEST_COOKIE, $v, ['expires' => $expires, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']); }
}
function control_test_clear_cookie(): void {
    unset($_COOKIE[TEST_COOKIE]);
    control_test_set_cookie('', time() - 86400);
}
/** Called from the admin panel (admin session already verified). Returns nothing; sets the cookie. */
function control_test_start(string $adminKind): bool {
    $t = control_test_member();
    if (!$t) { return false; }
    control_test_schema();
    $tok = bin2hex(random_bytes(32));
    db()->prepare('DELETE FROM control_test_sessions WHERE expires_at < UTC_TIMESTAMP()')->execute();
    db()->prepare('INSERT INTO control_test_sessions (token_hash, member_id, admin_kind, admin_sid_hash, created_at, expires_at) VALUES (?,?,?,?,?,?)')
        ->execute([hash('sha256', $tok), (int)$t['id'], $adminKind === 'owner' ? 'owner' : 'password', hash('sha256', session_id()), now_utc(), gmdate('Y-m-d H:i:s', time() + TEST_HOURS * 3600)]);
    control_test_set_cookie($tok, 0);   // until the browser closes
    return true;
}
function control_test_stop(): void {
    $tok = (string)($_COOKIE[TEST_COOKIE] ?? '');
    if ($tok !== '') {
        try { control_test_schema(); db()->prepare('DELETE FROM control_test_sessions WHERE token_hash = ?')->execute([hash('sha256', $tok)]); } catch (Throwable $ex) { /* ignore */ }
    }
    control_test_clear_cookie();
}

/**
 * The test member row if this request is a valid "view as test toy", else null.
 * Needs: the wj_testas cookie, a matching unexpired row, the target member still flagged is_test, and the admin session
 * that started it still logged in (owner member session still the owner, or password admin session not logged out).
 */
function control_test_impersonated(): ?array {
    static $cache = false;
    if ($cache !== false) { return $cache; }
    $cache = null;
    $tok = (string)($_COOKIE[TEST_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $tok)) { return null; }
    try {
        control_test_schema();
        $st = db()->prepare('SELECT s.*, m.id AS mid, m.email, m.display_name, m.session_ver, m.created_at, m.role, m.is_test FROM control_test_sessions s JOIN members m ON m.id = s.member_id
                             WHERE s.token_hash = ? AND s.expires_at > UTC_TIMESTAMP()');
        $st->execute([hash('sha256', $tok)]);
        $r = $st->fetch();
        if (!$r || (int)$r['is_test'] !== 1) { return null; }
        $live = false;
        if ($r['admin_kind'] === 'owner') {
            $me = member_current();
            $live = $me !== null && is_owner($me) && !empty($_COOKIE[MEMBER_COOKIE]) && hash_equals((string)$r['admin_sid_hash'], hash('sha256', session_id()));
        } else {
            $live = admin_live_ok((string)$r['admin_sid_hash']);
        }
        if (!$live) { return null; }
        $cache = ['id' => (int)$r['mid'], 'email' => $r['email'], 'display_name' => $r['display_name'], 'session_ver' => (int)$r['session_ver'], 'created_at' => $r['created_at'], 'role' => 'member', 'is_test' => 1];
    } catch (Throwable $ex) { error_log('control_test_impersonated: ' . $ex->getMessage()); }
    return $cache;
}

function control_test_bar_html(): string {
    return '<div class="wj-testbar" style="position:sticky;top:0;z-index:9999;background:linear-gradient(90deg,#ff2f92,#ff7cc0);color:#fff;font:700 14px/1.3 Inter,system-ui,sans-serif;padding:10px 14px;text-align:center;box-shadow:0 4px 18px rgba(255,47,146,.45)">'
         . '🧪 TEST MODE: viewing as Test Toy &nbsp;·&nbsp; <a href="/test-exit.php" style="color:#fff;text-decoration:underline">Exit back to panel</a></div>';
}
