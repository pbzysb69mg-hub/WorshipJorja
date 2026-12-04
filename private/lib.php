<?php
// Shared helpers for the mailing list. Not publicly reachable (see .htaccess).
declare(strict_types=1);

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
