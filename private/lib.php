<?php
// Shared helpers for the mailing list. Not publicly reachable (see .htaccess).
declare(strict_types=1);

require_once __DIR__ . '/mailer.php';

const CONSENT_TEXT = "Yes, email me about new videos, pics and sessions. I'm 18+. Unsubscribe anytime.";
const SITE_HOSTS = ['worshipjorja.co.uk', 'www.worshipjorja.co.uk', 'touching-mediumpurple-starling-08.hostingersite.com'];

function cfg(): array {
    static $c = null;
    if ($c === null) { $c = require __DIR__ . '/config.php'; }
    return $c;
}

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $c = cfg();
        $pdo = new PDO(
            'mysql:host=' . $c['db_host'] . ';dbname=' . $c['db_name'] . ';charset=utf8mb4',
            $c['db_user'], $c['db_pass'],
            [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
        );
        $pdo->exec("CREATE TABLE IF NOT EXISTS subscribers (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(254) NOT NULL,
            name VARCHAR(80) NOT NULL DEFAULT '',
            token CHAR(32) NOT NULL,
            consent_text VARCHAR(255) NOT NULL,
            consent_at DATETIME NOT NULL,
            source VARCHAR(40) NOT NULL DEFAULT 'website',
            unsubscribed_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            UNIQUE KEY uq_email (email),
            UNIQUE KEY uq_token (token)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS rate_events (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            kind VARCHAR(12) NOT NULL,
            ip_hash CHAR(64) NOT NULL,
            created_at DATETIME NOT NULL,
            KEY idx_lookup (kind, ip_hash, created_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // Pay-per-video unlocks. One row per purchase (or test purchase).
        $pdo->exec("CREATE TABLE IF NOT EXISTS unlocks (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            email VARCHAR(254) NOT NULL,
            video_id VARCHAR(60) NOT NULL,
            token CHAR(48) NOT NULL,
            lib_token CHAR(40) NOT NULL,
            source VARCHAR(20) NOT NULL DEFAULT 'test',
            txn_id VARCHAR(120) NULL,
            amount_gbp DECIMAL(8,2) NULL,
            consent_text VARCHAR(400) NOT NULL DEFAULT '',
            consent_at DATETIME NULL,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NULL,
            revoked_at DATETIME NULL,
            UNIQUE KEY uq_token (token),
            UNIQUE KEY uq_txn (source, txn_id),
            KEY idx_email (email),
            KEY idx_lib (lib_token)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // Keep scrambled-IP rate-limit records for 2 days only.
        $pdo->exec("DELETE FROM rate_events WHERE created_at < (UTC_TIMESTAMP() - INTERVAL 2 DAY)");
    }
    return $pdo;
}

function now_utc(): string { return gmdate('Y-m-d H:i:s'); }

function client_ip(): string {
    $remote = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    $public = static fn(string $ip): bool => (bool)filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
    if ($public($remote)) { return $remote; }
    // Behind the host's proxy/CDN: use the first public address it forwards.
    foreach (['HTTP_X_FORWARDED_FOR', 'HTTP_X_REAL_IP'] as $h) {
        if (!empty($_SERVER[$h])) {
            foreach (explode(',', $_SERVER[$h]) as $ip) {
                $ip = trim($ip);
                if ($public($ip)) { return $ip; }
            }
        }
    }
    return $remote;
}

function ip_hash(): string { return hash('sha256', cfg()['salt'] . '|' . client_ip()); }

function rate_count(string $kind, int $seconds, ?string $hash = null): int {
    $sql = 'SELECT COUNT(*) FROM rate_events WHERE kind = ? AND created_at > (UTC_TIMESTAMP() - INTERVAL ' . (int)$seconds . ' SECOND)';
    $args = [$kind];
    if ($hash !== null) { $sql .= ' AND ip_hash = ?'; $args[] = $hash; }
    $st = db()->prepare($sql);
    $st->execute($args);
    return (int)$st->fetchColumn();
}

function rate_record(string $kind): void {
    db()->prepare('INSERT INTO rate_events (kind, ip_hash, created_at) VALUES (?, ?, ?)')->execute([$kind, ip_hash(), now_utc()]);
}

function json_out(int $status, array $payload): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    header('X-Content-Type-Options: nosniff');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

function clean_text(string $s, int $max): string {
    $s = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $s) ?? '';
    $s = trim(strip_tags($s));
    $s = preg_replace('/\s+/u', ' ', $s) ?? '';
    return mb_substr($s, 0, $max, 'UTF-8');
}

function valid_email(string $e): bool {
    if ($e === '' || strlen($e) > 254) { return false; }
    if (!filter_var($e, FILTER_VALIDATE_EMAIL)) { return false; }
    [$local, $domain] = explode('@', $e, 2) + [1 => ''];
    return strlen($local) <= 64 && str_contains($domain, '.') && !str_ends_with($domain, '.');
}

function unsubscribe_url(string $token): string {
    return 'https://worshipjorja.co.uk/unsubscribe.php?t=' . $token;
}

function e(string $s): string { return htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }


// ---------------------------------------------------------------------------
// Pay-per-video (Goon Gallery)
// ---------------------------------------------------------------------------

const UNLOCK_CONSENT_TEXT = 'I agree to immediate access to this digital content and understand I lose my right to cancel once access begins.';

/** 'test' (default, simulated payments only with the secret test key) or 'production'. */
function pay_mode(): string { return (cfg()['mode'] ?? 'test') === 'production' ? 'production' : 'test'; }

/**
 * Where buyers pay: 'loyalfans' (buttons go to LoyalFans) or 'ccbill' (on-site checkout / processor).
 * Switch this in deploy.sh when CCBill is ready. Independent of pay_mode() (test vs production).
 */
function payment_mode(): string {
    $p = strtolower((string)(cfg()['payment'] ?? 'loyalfans'));
    return $p === 'ccbill' ? 'ccbill' : 'loyalfans';
}

/** Accept only https LoyalFans / tinylf short links, so a bad URL in the JSON can't become a javascript: link. */
function loyalfans_url(array $v): ?string {
    $u = trim((string)($v['loyalfans'] ?? ''));
    if ($u === '') { return null; }
    $parts = parse_url($u);
    $host = strtolower((string)($parts['host'] ?? ''));
    $ok = ['tinylf.com', 'www.tinylf.com', 'loyalfans.com', 'www.loyalfans.com'];
    if (($parts['scheme'] ?? '') !== 'https' || !in_array($host, $ok, true)) { return null; }
    return $u;
}

/** All videos from private/videos.json (id, title, price_gbp, preview, file, loyalfans, processor_product_id). */
function videos_all(): array {
    static $v = null;
    if ($v === null) {
        $raw = @file_get_contents(__DIR__ . '/videos.json');
        $data = $raw === false ? [] : json_decode($raw, true);
        $v = [];
        foreach ((is_array($data) ? $data : []) as $row) {
            if (is_array($row) && isset($row['id'], $row['title'], $row['price_gbp'], $row['file'])
                && preg_match('/^[a-z0-9][a-z0-9-]{0,59}$/', (string)$row['id'])
                && preg_match('/^[A-Za-z0-9._-]+$/', (string)$row['file'])) {
                $v[(string)$row['id']] = $row;
            }
        }
    }
    return $v;
}

function video_find(string $id): ?array { return videos_all()[$id] ?? null; }

/** Only the fields that are safe to show the public. Never the file path or processor id. */
function video_public(array $v): array {
    $out = ['id' => (string)$v['id'], 'title' => (string)$v['title'], 'preview' => (string)($v['preview'] ?? '')];
    // Only advertise a site price when we are selling on this site. LoyalFans prices can differ.
    if (payment_mode() === 'ccbill') { $out['price_gbp'] = (float)$v['price_gbp']; }
    $lf = loyalfans_url($v);
    if ($lf !== null) { $out['loyalfans'] = $lf; }
    return $out;
}

function price_label(float $p): string { return '£' . (fmod($p, 1.0) == 0.0 ? (string)(int)$p : number_format($p, 2)); }

function video_path(array $v): string { return __DIR__ . '/videos/' . $v['file']; }

function lib_token_for(string $email): string {
    return substr(hash_hmac('sha256', 'lib|' . strtolower($email), cfg()['salt']), 0, 40);
}

/** Create (or return the existing) unlock. Duplicate processor transactions never create a second row. */
function create_unlock(string $email, string $videoId, string $source, ?string $txnId, ?float $amount, bool $withConsent): array {
    $email = strtolower(trim($email));
    $pdo = db();
    if ($txnId !== null) {
        $st = $pdo->prepare('SELECT * FROM unlocks WHERE source = ? AND txn_id = ?');
        $st->execute([$source, $txnId]);
        if ($row = $st->fetch()) { return $row; }
    }
    $token = bin2hex(random_bytes(24));
    $pdo->prepare('INSERT INTO unlocks (email, video_id, token, lib_token, source, txn_id, amount_gbp, consent_text, consent_at, created_at)
                   VALUES (?,?,?,?,?,?,?,?,?,?)')
        ->execute([$email, $videoId, $token, lib_token_for($email), $source, $txnId, $amount,
                   $withConsent ? UNLOCK_CONSENT_TEXT : '', $withConsent ? now_utc() : null, now_utc()]);
    $st = $pdo->prepare('SELECT * FROM unlocks WHERE token = ?');
    $st->execute([$token]);
    return $st->fetch();
}

/** A usable unlock for this token (not revoked, not expired), or null. */
function unlock_by_token(string $token): ?array {
    if (!preg_match('/^[a-f0-9]{48}$/', $token)) { return null; }
    $st = db()->prepare('SELECT * FROM unlocks WHERE token = ? AND revoked_at IS NULL AND (expires_at IS NULL OR expires_at > UTC_TIMESTAMP())');
    $st->execute([$token]);
    return $st->fetch() ?: null;
}

function access_url(string $token): string { return 'https://worshipjorja.co.uk/watch.php?t=' . $token; }
function library_url(string $libToken): string { return 'https://worshipjorja.co.uk/my-videos.php?k=' . $libToken; }

function send_access_mail(string $email, string $title, string $token, string $libToken): bool {
    $body = "Thanks for your purchase from Worship Jorja.\r\n\r\n"
          . "Watch \"" . $title . "\" here:\r\n" . access_url($token) . "\r\n\r\n"
          . "All your unlocked videos:\r\n" . library_url($libToken) . "\r\n\r\n"
          . "Keep these links private: anyone with a link can watch.\r\n"
          . "Questions or problems? Email jorjahill45@gmail.com\r\n";
    return wj_send_mail($email, 'Your Worship Jorja video link', $body);
}
