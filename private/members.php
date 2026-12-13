<?php
// Member accounts: database sessions, login helpers, CSRF, rate limits. Not publicly reachable (see .htaccess).
declare(strict_types=1);
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/goon_stats.php';
require_once __DIR__ . '/confessions_lib.php';
require_once __DIR__ . '/kneeling_lib.php';
require_once __DIR__ . '/tribute_lib.php';
require_once __DIR__ . '/messages_lib.php';
require_once __DIR__ . '/push_lib.php';

const MEMBER_COOKIE = 'wj_member';
const SESSION_DAYS = 30;
const MARKETING_CONSENT_TEXT = CONSENT_TEXT; // same wording as the mailing-list box
const FREEBIE_PAGES = ['freebies' => 'freebies.php', 'account' => 'account.php', 'stats' => 'my-stats.php', 'confessions' => 'confessions.php', 'kneeling' => 'kneeling-wall.php', 'apply' => 'apply.php#already-tributed', 'messages' => 'messages.php', 'control' => 'control.php'];
const OWNER_EMAIL = 'jorjahill45@gmail.com';


/** Sessions live in MySQL so they survive redeploys and the host's file-session cleanup. */
final class MemberSessionHandler implements SessionHandlerInterface {
    public function open(string $path, string $name): bool { return true; }
    public function close(): bool { return true; }
    public function read(string $id): string|false {
        $st = db()->prepare('SELECT data FROM member_sessions WHERE id = ? AND updated_at > (UTC_TIMESTAMP() - INTERVAL ' . SESSION_DAYS . ' DAY)');
        $st->execute([$id]);
        $d = $st->fetchColumn();
        return $d === false ? '' : (string)$d;
    }
    public function write(string $id, string $data): bool {
        db()->prepare('INSERT INTO member_sessions (id, data, updated_at) VALUES (?, ?, UTC_TIMESTAMP()) ON DUPLICATE KEY UPDATE data = VALUES(data), updated_at = VALUES(updated_at)')->execute([$id, $data]);
        return true;
    }
    public function destroy(string $id): bool {
        db()->prepare('DELETE FROM member_sessions WHERE id = ?')->execute([$id]);
        return true;
    }
    public function gc(int $max): int|false { return 0; }
}

function members_schema(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS members (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        email VARCHAR(254) NOT NULL,
        display_name VARCHAR(60) NOT NULL DEFAULT '',
        password_hash VARCHAR(255) NOT NULL,
        session_ver INT UNSIGNED NOT NULL DEFAULT 1,
        adult_confirmed_at DATETIME NOT NULL,
        marketing_consent_at DATETIME NULL,
        reset_hash CHAR(64) NULL,
        reset_expires_at DATETIME NULL,
        created_at DATETIME NOT NULL,
        last_login_at DATETIME NULL,
        UNIQUE KEY uq_email (email),
        KEY idx_reset (reset_hash)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS member_sessions (
        id VARCHAR(128) NOT NULL PRIMARY KEY,
        data MEDIUMTEXT NOT NULL,
        updated_at DATETIME NOT NULL,
        KEY idx_upd (updated_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Owner role: add the column if needed, promote the configured owner email, demote anyone else.
    $hasRole = $pdo->query("SHOW COLUMNS FROM members LIKE 'role'")->fetch();
    if (!$hasRole) {
        $pdo->exec("ALTER TABLE members ADD COLUMN role VARCHAR(16) NOT NULL DEFAULT 'member'");
    }
    if (!$pdo->query("SHOW COLUMNS FROM members LIKE 'is_test'")->fetch()) {
        $pdo->exec("ALTER TABLE members ADD COLUMN is_test TINYINT(1) NOT NULL DEFAULT 0");
    }
    $pdo->prepare("UPDATE members SET role = 'owner' WHERE email = ? AND role <> 'owner'")->execute([OWNER_EMAIL]);
    $pdo->prepare("UPDATE members SET role = 'member' WHERE email <> ? AND role = 'owner'")->execute([OWNER_EMAIL]);
    goon_stats_schema();
    confessions_schema();
    kneeling_schema();
    tribute_schema();
    // Tidy up now and then: anything idle 30 days, and anonymous (never logged in) sessions after 2 days.
    if (random_int(1, 40) === 1) {
        $pdo->exec("DELETE FROM member_sessions WHERE updated_at < (UTC_TIMESTAMP() - INTERVAL " . SESSION_DAYS . " DAY)
                    OR (updated_at < (UTC_TIMESTAMP() - INTERVAL 2 DAY) AND data NOT LIKE '%member_id|%')");
    }
}

function member_session_start(): void {
    if (session_status() === PHP_SESSION_ACTIVE) { return; }
    members_schema();
    session_set_save_handler(new MemberSessionHandler(), true);
    session_name(MEMBER_COOKIE);
    session_cache_limiter('');
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    session_set_cookie_params(['lifetime' => SESSION_DAYS * 86400, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

/** The logged-in member row, or null. Never creates a session for visitors who have no cookie. */
function member_current(): ?array {
    static $cache = false;
    if ($cache !== false) { return $cache; }
    $cache = null;
    if (empty($_COOKIE[MEMBER_COOKIE]) && session_status() !== PHP_SESSION_ACTIVE) { return null; }
    member_session_start();
    $id = (int)($_SESSION['member_id'] ?? 0);
    if ($id > 0) {
        $st = db()->prepare('SELECT id, email, display_name, session_ver, created_at, role, is_test FROM members WHERE id = ?');
        $st->execute([$id]);
        $row = $st->fetch();
        if ($row && (int)$row['session_ver'] === (int)($_SESSION['sv'] ?? 0)) { $cache = $row; }
        else { member_session_clear(); }
    }
    return $cache;
}

function member_session_clear(): void {
    if (session_status() === PHP_SESSION_ACTIVE) {
        $_SESSION = [];
        session_destroy();
    }
    if (!headers_sent()) {
        setcookie(MEMBER_COOKIE, '', ['expires' => time() - 86400, 'path' => '/', 'secure' => true, 'httponly' => true, 'samesite' => 'Lax']);
    }
}

function member_login(array $m): void {
    member_session_start();
    session_regenerate_id(true);
    $_SESSION = ['member_id' => (int)$m['id'], 'sv' => (int)$m['session_ver'], 'csrf' => bin2hex(random_bytes(16))];
    db()->prepare('UPDATE members SET last_login_at = ? WHERE id = ?')->execute([now_utc(), $m['id']]);
}

function role_for_email(string $email): string {
    return strtolower(trim($email)) === OWNER_EMAIL ? 'owner' : 'member';
}

function is_owner(?array $m = null): bool {
    $m = $m ?? member_current();
    return $m !== null && ($m['role'] ?? '') === 'owner' && strtolower((string)$m['email']) === OWNER_EMAIL;
}

function csrf_token(): string {
    member_session_start();
    if (empty($_SESSION['csrf'])) { $_SESSION['csrf'] = bin2hex(random_bytes(16)); }
    return (string)$_SESSION['csrf'];
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_ok(): bool {
    member_session_start();
    return !empty($_SESSION['csrf']) && hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''));
}

/** Belt and braces on top of SameSite=Lax: if the browser sent an Origin/Referer it must be this site. */
function same_origin_ok(): bool {
    // Pages send Referrer-Policy: no-referrer, so browsers send "Origin: null" on form posts: treat that as "unknown" (the CSRF token still protects).
    foreach (['HTTP_ORIGIN', 'HTTP_REFERER'] as $h) {
        if (!empty($_SERVER[$h]) && $_SERVER[$h] !== 'null') {
            $host = parse_url((string)$_SERVER[$h], PHP_URL_HOST);
            return is_string($host) && in_array(strtolower($host), SITE_HOSTS, true);
        }
    }
    return true;
}

function email_hash(string $email): string { return hash('sha256', cfg()['salt'] . '|em|' . strtolower($email)); }

/** Rate-limit bookkeeping. Kinds are max 12 chars. $hash defaults to the visitor's hashed IP. */
function rate_record_for(string $kind, string $hash): void {
    db()->prepare('INSERT INTO rate_events (kind, ip_hash, created_at) VALUES (?, ?, ?)')->execute([$kind, $hash, now_utc()]);
}

function safe_next(string $n): string { return FREEBIE_PAGES[$n] ?? ''; }

function pw_problem(string $pw, string $email = ''): ?string {
    if (strlen($pw) < 8) { return 'Please choose a password of at least 8 characters.'; }
    if (strlen($pw) > 72) { return 'That password is too long (72 characters max).'; }
    if ($email !== '' && strtolower($pw) === strtolower($email)) { return "Your password can't be the same as your email."; }
    if (preg_match('/^(.)\1+$/', $pw)) { return 'That password is too easy to guess. Try something longer.'; }
    return null;
}

/** Add to the mailing list without duplicating (re-subscribes someone who had unsubscribed, because they just ticked the box). */
function marketing_optin(string $email, string $name): void {
    $pdo = db();
    $now = now_utc();
    $st = $pdo->prepare('SELECT id, unsubscribed_at FROM subscribers WHERE email = ?');
    $st->execute([$email]);
    $row = $st->fetch();
    if ($row) {
        if ($row['unsubscribed_at'] !== null) {
            $pdo->prepare("UPDATE subscribers SET unsubscribed_at = NULL, consent_text = ?, consent_at = ?, name = IF(? <> '', ?, name) WHERE id = ?")
                ->execute([MARKETING_CONSENT_TEXT, $now, $name, $name, $row['id']]);
        }
        return;
    }
    $pdo->prepare('INSERT INTO subscribers (email, name, token, consent_text, consent_at, source, created_at) VALUES (?,?,?,?,?,?,?)')
        ->execute([$email, $name, bin2hex(random_bytes(16)), MARKETING_CONSENT_TEXT, $now, 'account', $now]);
}

function send_reset_mail(string $email, string $token): bool {
    $url = 'https://worshipjorja.co.uk/reset.php?t=' . $token;
    $body = "Someone (hopefully you) asked to reset the password for your Worship Jorja account.\r\n\r\n"
          . "Choose a new password here (the link works for 1 hour):\r\n$url\r\n\r\n"
          . "If it wasn't you, just ignore this email. Your password stays the same.\r\n"
          . "Questions? Email jorjahill45@gmail.com\r\n";
    return wj_send_mail($email, 'Reset your Worship Jorja password', $body);
}

// ---- Freebies manifest (private/freebies.json) ----
function freebies_manifest(): array {
    static $m = null;
    if ($m === null) {
        $raw = @file_get_contents(__DIR__ . '/freebies.json');
        $data = $raw === false ? [] : json_decode($raw, true);
        $m = [];
        foreach ((is_array($data['sections'] ?? null) ? $data['sections'] : []) as $sec) {
            if (!is_array($sec) || !isset($sec['id'], $sec['title'])) { continue; }
            $items = [];
            foreach ((is_array($sec['items'] ?? null) ? $sec['items'] : []) as $it) {
                if (!is_array($it) || !isset($it['id'], $it['title']) || !preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/', (string)$it['id'])) { continue; }
                foreach (['file', 'thumb'] as $k) {
                    if (isset($it[$k]) && !preg_match('/^[A-Za-z0-9._-]+$/', (string)$it[$k])) { unset($it[$k]); }
                }
                $items[] = $it;
            }
            $sec['items'] = $items;
            $m[] = $sec;
        }
    }
    return $m;
}
function freebie_locked(array $item): bool {
    // Timed release: item has "unlock" (ISO 8601 with offset) in freebies.json. Locked until that instant (server-side, no deploy needed to unlock).
    $u = (string)($item['unlock'] ?? '');
    return $u !== '' && time() < (new DateTimeImmutable($u))->getTimestamp();
}

function freebie_find(string $id): ?array {
    foreach (freebies_manifest() as $sec) { foreach ($sec['items'] as $it) { if ((string)$it['id'] === $id) { return $it + ['_kind' => (string)($sec['kind'] ?? 'image')]; } } }
    return null;
}
function freebie_path(string $file, bool $thumb = false): string { return __DIR__ . '/freebies/' . ($thumb ? 'thumbs/' : '') . $file; }
