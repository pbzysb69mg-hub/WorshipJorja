<?php
// Web Push (no third-party library, no paid service): VAPID (RFC 8292) + aes128gcm payload encryption (RFC 8291) with openssl.
// Keys live in private/vapid.php, written at deploy time from /workspace/WorshipJorja-secrets/vapid.json (never in git; the
// private/ folder is denied by .htaccess). Members opt in with a tap; nothing is sent unless Ellie triggers it.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';

const PUSH_MAX_SUBS = 5;
// Only real browser push services can be stored as endpoints (stops anyone aiming the server at an internal URL).
const PUSH_HOST_SUFFIXES = ['googleapis.com', 'mozilla.com', 'mozaws.net', 'push.apple.com', 'notify.windows.com'];

function push_b64u(string $bin): string { return rtrim(strtr(base64_encode($bin), '+/', '-_'), '='); }
function push_unb64u(string $s): string { return (string)base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true); }

function push_vapid(): ?array {
    static $v = false;
    if ($v === false) {
        $f = __DIR__ . '/vapid.php';
        $c = is_file($f) ? require $f : null;
        $v = (is_array($c) && !empty($c['public']) && !empty($c['private_pem'])) ? $c : null;
    }
    return $v;
}
function push_enabled(): bool { return push_vapid() !== null; }

function push_schema(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS push_subscriptions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        endpoint_hash CHAR(64) NOT NULL,
        endpoint VARCHAR(1000) NOT NULL,
        p256dh VARCHAR(200) NOT NULL,
        auth VARCHAR(100) NOT NULL,
        user_agent VARCHAR(300) NOT NULL DEFAULT '',
        created_at DATETIME NOT NULL,
        last_success_at DATETIME NULL,
        last_error VARCHAR(200) NULL,
        UNIQUE KEY uq_endpoint (endpoint_hash),
        KEY idx_member (member_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS push_log (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        created_at DATETIME NOT NULL,
        audience VARCHAR(20) NOT NULL,
        member_id INT UNSIGNED NULL,
        title VARCHAR(120) NOT NULL,
        ok_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        fail_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        removed_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        KEY idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // In-app copy of every owner message: shown as a pink pop-up when the member opens the app, even with push off.
    $pdo->exec("CREATE TABLE IF NOT EXISTS owner_messages (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        title VARCHAR(120) NOT NULL,
        body VARCHAR(300) NOT NULL,
        url VARCHAR(300) NOT NULL DEFAULT '/control.php',
        created_at DATETIME NOT NULL,
        read_at DATETIME NULL,
        KEY idx_unread (member_id, read_at, id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function push_endpoint_ok(string $url): bool {
    if (strlen($url) > 1000) { return false; }
    $p = parse_url($url);
    if (!is_array($p) || ($p['scheme'] ?? '') !== 'https' || isset($p['user']) || isset($p['port']) && (int)$p['port'] !== 443) { return false; }
    $h = strtolower((string)($p['host'] ?? ''));
    foreach (PUSH_HOST_SUFFIXES as $s) { if ($h === $s || str_ends_with($h, '.' . $s)) { return true; } }
    return false;
}

// ---------------- subscriptions ----------------
function push_save_subscription(int $memberId, string $endpoint, string $p256dh, string $auth, string $ua): void {
    push_schema();
    $pdo = db();
    $pdo->prepare('INSERT INTO push_subscriptions (member_id, endpoint_hash, endpoint, p256dh, auth, user_agent, created_at) VALUES (?,?,?,?,?,?,?)
                   ON DUPLICATE KEY UPDATE member_id = VALUES(member_id), p256dh = VALUES(p256dh), auth = VALUES(auth), user_agent = VALUES(user_agent), last_error = NULL')
        ->execute([$memberId, hash('sha256', $endpoint), $endpoint, $p256dh, $auth, mb_substr($ua, 0, 300), now_utc()]);
    // keep only the newest few devices per member
    $st = $pdo->prepare('SELECT id FROM push_subscriptions WHERE member_id = ? ORDER BY id DESC LIMIT 100 OFFSET ' . PUSH_MAX_SUBS);
    $st->execute([$memberId]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $old) { $pdo->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([(int)$old]); }
}
function push_delete_endpoint(int $memberId, string $endpoint): void {
    push_schema();
    db()->prepare('DELETE FROM push_subscriptions WHERE member_id = ? AND endpoint_hash = ?')->execute([$memberId, hash('sha256', $endpoint)]);
}
function push_delete_for_member(int $memberId): void {
    try { push_schema(); db()->prepare('DELETE FROM push_subscriptions WHERE member_id = ?')->execute([$memberId]); db()->prepare('DELETE FROM owner_messages WHERE member_id = ?')->execute([$memberId]); }
    catch (Throwable $ex) { error_log('push_delete_for_member: ' . $ex->getMessage()); }
}
function push_has_endpoint(int $memberId, string $endpoint): bool {
    push_schema();
    $st = db()->prepare('SELECT 1 FROM push_subscriptions WHERE member_id = ? AND endpoint_hash = ?');
    $st->execute([$memberId, hash('sha256', $endpoint)]);
    return (bool)$st->fetchColumn();
}
function push_count_for_member(int $memberId): int {
    try { push_schema(); $st = db()->prepare('SELECT COUNT(*) FROM push_subscriptions WHERE member_id = ?'); $st->execute([$memberId]); return (int)$st->fetchColumn(); }
    catch (Throwable $ex) { return 0; }
}

// ---------------- in-app messages (fallback when push is off) ----------------
/** Store a message for members. null = every real member. Returns how many people it was stored for. */
function push_store_message(?array $memberIds, string $title, string $body, string $url = '/control.php'): int {
    push_schema();
    $pdo = db();
    $p = push_payload($title, $body, $url);
    $now = now_utc();
    if (random_int(1, 25) === 1) { $pdo->exec('DELETE FROM owner_messages WHERE created_at < (UTC_TIMESTAMP() - INTERVAL 30 DAY)'); }
    if ($memberIds === null) {
        $st = $pdo->prepare("INSERT INTO owner_messages (member_id, title, body, url, created_at) SELECT id, ?, ?, ?, ? FROM members WHERE is_test = 0 AND role <> 'owner'");
        $st->execute([$p['title'], $p['body'], $p['url'], $now]);
        return $st->rowCount();
    }
    $n = 0;
    $ins = $pdo->prepare('INSERT INTO owner_messages (member_id, title, body, url, created_at) VALUES (?,?,?,?,?)');
    foreach (array_unique(array_map('intval', $memberIds)) as $id) {
        if ($id > 0) { $ins->execute([$id, $p['title'], $p['body'], $p['url'], $now]); $n++; }
    }
    return $n;
}
function push_unread_messages(int $memberId, int $limit = 5): array {
    push_schema();
    $st = db()->prepare('SELECT id, title, body, url, created_at FROM owner_messages WHERE member_id = ? AND read_at IS NULL ORDER BY id DESC LIMIT ' . (int)$limit);
    $st->execute([$memberId]);
    return array_reverse($st->fetchAll());
}
function push_mark_read(int $memberId, array $ids): void {
    $ids = array_values(array_filter(array_map('intval', $ids), static fn($i) => $i > 0));
    if (!$ids) { return; }
    push_schema();
    db()->prepare('UPDATE owner_messages SET read_at = ? WHERE member_id = ? AND read_at IS NULL AND id IN (' . implode(',', $ids) . ')')->execute([now_utc(), $memberId]);
}

// ---------------- crypto ----------------
/** Raw 65-byte uncompressed P-256 point -> PEM public key. */
function push_point_to_pem(string $raw): string {
    $der = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $raw;
    return "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END PUBLIC KEY-----\n";
}
/** @return string 65-byte uncompressed public point of an openssl EC key */
function push_key_point($key): string {
    $d = openssl_pkey_get_details($key);
    if (!$d || !isset($d['ec']['x'], $d['ec']['y'])) { throw new RuntimeException('Bad EC key'); }
    return "\x04" . str_pad($d['ec']['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['ec']['y'], 32, "\0", STR_PAD_LEFT);
}
function push_new_ec_key() {
    $k = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    if (!$k) { throw new RuntimeException('Could not create EC key'); }
    return $k;
}

/**
 * RFC 8291 aes128gcm. $uaPublic = subscriber p256dh (65 raw bytes), $auth = subscriber auth secret (16 raw bytes).
 * $fixed (tests only): ['as_private_pem' => ..., 'salt' => 16 bytes].
 */
function push_encrypt(string $payload, string $uaPublic, string $auth, ?array $fixed = null): string {
    if (strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04" || strlen($auth) < 8) { throw new RuntimeException('Bad subscription keys'); }
    $asKey = isset($fixed['as_private_pem']) ? openssl_pkey_get_private($fixed['as_private_pem']) : push_new_ec_key();
    $asPublic = push_key_point($asKey);
    $uaKey = openssl_pkey_get_public(push_point_to_pem($uaPublic));
    if (!$uaKey) { throw new RuntimeException('Bad subscriber key'); }
    $ecdh = openssl_pkey_derive($uaKey, $asKey, 32);
    if ($ecdh === false) { throw new RuntimeException('ECDH failed'); }
    $salt = $fixed['salt'] ?? random_bytes(16);
    $ikm = hash_hkdf('sha256', $ecdh, 32, "WebPush: info\0" . $uaPublic . $asPublic, $auth);
    $cek = hash_hkdf('sha256', $ikm, 16, "Content-Encoding: aes128gcm\0", $salt);
    $nonce = hash_hkdf('sha256', $ikm, 12, "Content-Encoding: nonce\0", $salt);
    if (strlen($payload) > 3993) { throw new RuntimeException('Payload too large'); }
    $tag = '';
    $ct = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
    if ($ct === false) { throw new RuntimeException('Encryption failed'); }
    return $salt . pack('N', 4096) . chr(65) . $asPublic . $ct . $tag;
}

/** DER ECDSA signature -> raw R||S (64 bytes) as JWS ES256 wants. */
function push_der_to_raw(string $der): string {
    $o = 2; if (ord($der[1]) & 0x80) { $o += ord($der[1]) & 0x7f; }
    $rl = ord($der[$o + 1]); $r = substr($der, $o + 2, $rl); $o += 2 + $rl;
    $sl = ord($der[$o + 1]); $s = substr($der, $o + 2, $sl);
    return str_pad(ltrim($r, "\0"), 32, "\0", STR_PAD_LEFT) . str_pad(ltrim($s, "\0"), 32, "\0", STR_PAD_LEFT);
}
function push_vapid_header(string $endpoint, ?array $v = null, ?int $now = null): string {
    $v = $v ?? push_vapid();
    if (!$v) { throw new RuntimeException('Push is not configured'); }
    $p = parse_url($endpoint);
    $aud = $p['scheme'] . '://' . $p['host'];
    $head = push_b64u(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $claims = push_b64u(json_encode(['aud' => $aud, 'exp' => ($now ?? time()) + 12 * 3600, 'sub' => (string)($v['subject'] ?? 'mailto:jorjahill45@gmail.com')], JSON_UNESCAPED_SLASHES));
    $sig = '';
    if (!openssl_sign($head . '.' . $claims, $sig, openssl_pkey_get_private((string)$v['private_pem']), OPENSSL_ALGO_SHA256)) { throw new RuntimeException('VAPID signing failed'); }
    return 'vapid t=' . $head . '.' . $claims . '.' . push_b64u(push_der_to_raw($sig)) . ', k=' . $v['public'];
}

/** @return array{0:int,1:string} [http status, body] (status 0 = transport error) */
function push_http_post(string $url, array $headers, string $body): array {
    $hl = [];
    foreach ($headers as $k => $val) { $hl[] = $k . ': ' . $val; }
    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => $body, CURLOPT_HTTPHEADER => $hl, CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 12, CURLOPT_CONNECTTIMEOUT => 6, CURLOPT_FOLLOWLOCATION => false, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | CURLPROTO_HTTP]);
        $res = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        return $res === false ? [0, $err] : [$code, (string)$res];
    }
    $ctx = stream_context_create(['http' => ['method' => 'POST', 'header' => implode("\r\n", $hl), 'content' => $body, 'timeout' => 12, 'ignore_errors' => true, 'follow_location' => 0]]);
    $res = @file_get_contents($url, false, $ctx);
    $code = 0;
    foreach ((array)($http_response_header ?? []) as $h) { if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) { $code = (int)$m[1]; } }
    return $res === false && $code === 0 ? [0, 'transport error'] : [$code, (string)$res];
}

/**
 * Send one notification to one stored subscription row. Dead subscriptions (404/410) are deleted.
 * @return array{ok:bool,status:int,removed:bool,note:string}
 */
function push_send_row(array $sub, array $payload, string $urgency = 'normal'): array {
    try {
        $body = push_encrypt(json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), push_unb64u((string)$sub['p256dh']), push_unb64u((string)$sub['auth']));
        [$code, $res] = push_http_post((string)$sub['endpoint'], [
            'Content-Encoding' => 'aes128gcm', 'Content-Type' => 'application/octet-stream', 'Content-Length' => (string)strlen($body),
            'TTL' => '86400', 'Urgency' => $urgency, 'Authorization' => push_vapid_header((string)$sub['endpoint']),
        ], $body);
    } catch (Throwable $ex) {
        error_log('push_send_row: ' . $ex->getMessage());
        return ['ok' => false, 'status' => 0, 'removed' => false, 'note' => 'Could not build the message'];
    }
    $pdo = db();
    if ($code >= 200 && $code < 300) {
        $pdo->prepare('UPDATE push_subscriptions SET last_success_at = ?, last_error = NULL WHERE id = ?')->execute([now_utc(), (int)$sub['id']]);
        return ['ok' => true, 'status' => $code, 'removed' => false, 'note' => 'delivered'];
    }
    if ($code === 404 || $code === 410) {
        // Only forget a subscription if the push service says "gone" twice (brand-new ones can 404 for a moment).
        usleep(1500000);
        [$code2] = push_http_post((string)$sub['endpoint'], [
            'Content-Encoding' => 'aes128gcm', 'Content-Type' => 'application/octet-stream', 'Content-Length' => (string)strlen($body),
            'TTL' => '86400', 'Urgency' => $urgency, 'Authorization' => push_vapid_header((string)$sub['endpoint']),
        ], $body);
        if ($code2 >= 200 && $code2 < 300) {
            $pdo->prepare('UPDATE push_subscriptions SET last_success_at = ?, last_error = NULL WHERE id = ?')->execute([now_utc(), (int)$sub['id']]);
            return ['ok' => true, 'status' => $code2, 'removed' => false, 'note' => 'delivered'];
        }
        if ($code2 !== 404 && $code2 !== 410) {
            $pdo->prepare('UPDATE push_subscriptions SET last_error = ? WHERE id = ?')->execute([mb_substr('push service said ' . $code2 . ' ' . gmdate('c'), 0, 200), (int)$sub['id']]);
            return ['ok' => false, 'status' => $code2, 'removed' => false, 'note' => 'push service said ' . $code2];
        }
        $pdo->prepare('DELETE FROM push_subscriptions WHERE id = ?')->execute([(int)$sub['id']]);
        return ['ok' => false, 'status' => $code, 'removed' => true, 'note' => 'device gone, subscription removed'];
    }
    $note = $code === 0 ? 'network error' : 'push service said ' . $code;
    $pdo->prepare('UPDATE push_subscriptions SET last_error = ? WHERE id = ?')->execute([mb_substr($note . ' ' . gmdate('c'), 0, 200), (int)$sub['id']]);
    return ['ok' => false, 'status' => $code, 'removed' => false, 'note' => $note];
}

function push_safe_url(string $u): string {
    $u = trim($u);
    if ($u === '') { return '/control.php'; }
    if ($u[0] === '/' && !str_starts_with($u, '//') && !preg_match('/[\x00-\x1F\\\\]/', $u)) { return mb_substr($u, 0, 300); }
    $p = parse_url($u);
    if (is_array($p) && ($p['scheme'] ?? '') === 'https' && in_array(strtolower((string)($p['host'] ?? '')), SITE_HOSTS, true)) { return mb_substr($u, 0, 300); }
    return '/control.php';
}
function push_payload(string $title, string $body, string $url = '/control.php'): array {
    return ['title' => mb_substr(clean_text($title, 80), 0, 80), 'body' => mb_substr(clean_text($body, 200), 0, 200), 'url' => push_safe_url($url), 'tag' => 'wj-' . substr(md5($title . $body), 0, 8)];
}

/**
 * Send to a set of members (null = every subscribed member). Returns ['ok'=>n,'fail'=>n,'removed'=>n,'rows'=>[[label,note,ok],...],'devices'=>n]
 * Owner-triggered only. Logged in push_log.
 */
function push_send_to(?array $memberIds, string $title, string $body, string $url, string $audience, string $urgency = 'normal', ?int $logMember = null, bool $store = true): array {
    push_schema();
    @set_time_limit(180);
    $pdo = db();
    if ($memberIds === null) {
        $subs = $pdo->query('SELECT * FROM push_subscriptions WHERE member_id NOT IN (SELECT id FROM members WHERE is_test = 1) ORDER BY member_id, id')->fetchAll();
    } elseif (!$memberIds) {
        $subs = [];
    } else {
        $in = implode(',', array_map('intval', $memberIds));
        $subs = $pdo->query("SELECT * FROM push_subscriptions WHERE member_id IN ($in) ORDER BY member_id, id")->fetchAll();
    }
    $payload = push_payload($title, $body, $url);
    $out = ['ok' => 0, 'fail' => 0, 'removed' => 0, 'rows' => [], 'devices' => count($subs), 'inapp' => 0];
    if ($store && $audience !== 'me') {
        try { $out['inapp'] = push_store_message($memberIds, $title, $body, $url); } catch (Throwable $ex) { error_log('push_store_message: ' . $ex->getMessage()); }
    }
    foreach ($subs as $s) {
        $r = push_send_row($s, $payload, $urgency);
        $label = '#' . (int)$s['member_id'] . ' · ' . push_device_label((string)$s['user_agent']);
        $out['rows'][] = [$label, $r['note'] . ($r['status'] ? ' (' . $r['status'] . ')' : ''), $r['ok']];
        if ($r['ok']) { $out['ok']++; } else { $out['fail']++; }
        if ($r['removed']) { $out['removed']++; }
    }
    $pdo->prepare('INSERT INTO push_log (created_at, audience, member_id, title, ok_count, fail_count, removed_count) VALUES (?,?,?,?,?,?,?)')
        ->execute([now_utc(), $audience, $logMember, $payload['title'], $out['ok'], $out['fail'], $out['removed']]);
    return $out;
}
function push_device_label(string $ua): string {
    $os = stripos($ua, 'iPhone') !== false || stripos($ua, 'iPad') !== false ? 'iPhone' : (stripos($ua, 'Android') !== false ? 'Android' : (stripos($ua, 'Windows') !== false ? 'Windows' : (stripos($ua, 'Mac') !== false ? 'Mac' : 'device')));
    $br = stripos($ua, 'Firefox') !== false ? 'Firefox' : (stripos($ua, 'Edg') !== false ? 'Edge' : (stripos($ua, 'Chrome') !== false || stripos($ua, 'CriOS') !== false ? 'Chrome' : (stripos($ua, 'Safari') !== false ? 'Safari' : '')));
    return trim($os . ' ' . $br);
}

/** Fire-and-forget event push to one member from an owner action. Never throws; returns a short suffix for the flash message. */
function push_notify_member(int $memberId, string $title, string $body, string $url = '/control.php', string $urgency = 'normal'): string {
    try {
        push_store_message([$memberId], $title, $body, $url);   // in-app pop-up, so it shows even with push off
        if (!push_enabled() || push_count_for_member($memberId) < 1) { return ' Saved as an in-app pop-up (push is off for them).'; }
        $r = push_send_to([$memberId], $title, $body, $url, 'event', $urgency, $memberId, false);
        return ' Push: ' . $r['ok'] . ' delivered' . ($r['fail'] ? ', ' . $r['fail'] . ' failed' : '') . ($r['removed'] ? ' (' . $r['removed'] . ' dead removed)' : '') . '.';
    } catch (Throwable $ex) {
        error_log('push_notify_member: ' . $ex->getMessage());
        return ' Push failed to send.';
    }
}

// ---------------- opt-in widget ----------------
/** The "Turn on notifications 🔔" widget. Empty for logged-out visitors or if push isn't configured. $ctx tweaks the copy. */
function push_optin_html(string $ctx = 'default', bool $prompt = false): string {
    $v = push_vapid();
    if (!$v || (!member_current() && !(function_exists('control_test_impersonated') && control_test_impersonated()))) { return ''; }
    $copy = [
        'control' => 'Let me buzz your phone for check-ins, lockdowns and overdue fees. Miss one and you’ll know exactly why.',
        'account' => 'Want me in your pocket? Let me buzz your phone whenever I fancy. You don’t get a say in when.',
        'default' => 'Let me buzz your phone, toy. Check-ins, tasks, new drops. I decide when. You just jump.',
    ][$ctx] ?? '';
    $csrf = e(csrf_token());
    return '<div class="wj-push" data-key="' . e((string)$v['public']) . '" data-csrf="' . $csrf . '" data-api="/api/push.php"' . ($prompt ? ' data-prompt="1"' : '') . '>'
         . '<link rel="stylesheet" href="/css/push.css?v=2">'
         . '<div class="wj-push-ic" aria-hidden="true">🔔</div><div class="wj-push-body"><div class="wj-push-t">' . ($prompt ? 'Turn on notifications 🔔' : 'Notifications') . '</div>'
         . '<p class="wj-push-copy">' . e($copy) . '</p>'
         . '<div class="wj-push-actions"><button type="button" class="wj-push-btn" data-act="on" hidden>Turn on notifications 🔔</button>'
         . '<button type="button" class="wj-push-off" data-act="off" hidden>Turn off</button></div>'
         . '<div class="wj-push-ios" hidden><p><b>iPhone? Do this first:</b></p><ol><li>Open this page in <b>Safari</b> and tap the <b>Share</b> button ⬆️</li><li>Tap <b>Add to Home Screen</b>, then <b>Add</b></li><li>Open <b>Worship Jorja</b> from the new home-screen icon (not Safari), log in again, enter your PIN and tap <b>Turn on notifications</b>, then <b>Allow</b>. Once is enough.</li></ol></div>'
         . '<p class="wj-push-status" aria-live="polite"></p>'
         . '<p class="wj-push-fine">Only I can send them, and you can switch them off any time.</p></div>'
         . '<script src="/js/push.js?v=3" defer></script><script src="/js/inbox.js?v=1" defer data-csrf="' . $csrf . '"></script></div>';
}

/** Owner notification target: the owner member account id, or 0 if the owner has no member account (subscriptions made from the admin panel). */
function push_owner_id(): int {
    static $id = null;
    if ($id === null) {
        $st = db()->prepare("SELECT id FROM members WHERE email = ? AND is_test = 0 LIMIT 1");
        $st->execute([OWNER_EMAIL]);
        $id = (int)$st->fetchColumn();
    }
    return $id;
}
function push_owner_ids(): array { $id = push_owner_id(); return $id > 0 ? [$id, 0] : [0]; }
