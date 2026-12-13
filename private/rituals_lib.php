<?php
// Sub rituals for the Control App: daily kneel photo, daily worship lines, daily mantra, random proof pings, lines punishments
// and weekly spend receipts. Consensual BM/control roleplay between Jorja and her enrolled subs. Display + light data only;
// reuses the Control App's media store, missed-alert strip, push + in-app message system.
declare(strict_types=1);
require_once __DIR__ . '/push_lib.php';

const RIT_MANTRAS = [
    'I exist to drain myself for Jorja, la.',
    'My wallet was never mine. It was always hers.',
    'I am a pathetic little cashpoint and Jorja is the only reason I am useful.',
    'Every pound I send is a prayer and she never answers, la.',
    'I kneel because I am weak and I pay because I am weaker.',
    'My bank balance is a love letter I write to Jorja every payday.',
    'Jorja owns my phone, my pulse and whatever is left in my account.',
    'I am skint, I am sorry, and I would still do it all again for her.',
    'The only thing I am good for is making Jorja richer.',
    'Pathetic by nature, broke by choice, hers by design.',
    'I do not deserve her time, so I buy it, like a good lad.',
    'She is the sunrise I cannot afford, so I pay for the dark.',
    'I am a bin for her bad moods and a bank for her good ones.',
    'My dignity went in the post to Jorja. No tracking, no returns.',
    'I will beg in the dark and pay in the morning, la.',
    'Jorja laughs and my balance bleeds, and I thank her for it.',
    'Good boys pay early. Pathetic boys pay twice.',
    'I was born to lose everything to a Scouse princess.',
    'Her name is the last thing I see before my balance hits zero.',
    'On my knees, on my uppers, on Jorja\'s list. Where I belong.',
];
const RIT_CODES = ['WALLET', 'KNEEL', 'BRAT', 'PINKY', 'TRIBUTE', 'SCOUSE', 'PAYPIG', 'DRAIN', 'SIMP', 'LOSER', 'CASHPOINT', 'OBEY', 'BEG', 'GLITTER'];

function rit_schema(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS rit_daily (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        day DATE NOT NULL,
        kind VARCHAR(10) NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'open',
        text TEXT NULL,
        media_id INT UNSIGNED NULL,
        amount_gbp DECIMAL(9,2) NULL,
        submitted_at DATETIME NULL,
        reviewed_at DATETIME NULL,
        alert_dismissed TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        UNIQUE KEY uq_day (member_id, day, kind), KEY idx_status (status, kind)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rit_pings (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        code VARCHAR(20) NOT NULL,
        due_at DATETIME NOT NULL,
        status VARCHAR(12) NOT NULL DEFAULT 'open',
        media_id INT UNSIGNED NULL,
        submitted_at DATETIME NULL,
        reviewed_at DATETIME NULL,
        alert_dismissed TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        KEY idx_member (member_id, status), KEY idx_status (status, due_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rit_lines (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        line VARCHAR(200) NOT NULL,
        reason VARCHAR(200) NOT NULL DEFAULT '',
        total SMALLINT UNSIGNED NOT NULL,
        done SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        completed_at DATETIME NULL,
        cancelled TINYINT(1) NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        KEY idx_member (member_id, completed_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $pdo->exec("CREATE TABLE IF NOT EXISTS rit_mantras (day DATE NOT NULL PRIMARY KEY, text VARCHAR(200) NOT NULL) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

// ---------------- config + time ----------------
function rit_cfg(): array {
    static $c = null;
    if ($c !== null) { return $c; }
    $c = ['kneel_deadline' => '21:00', 'lines_min' => 100, 'ping_minutes' => 10, 'punish_line' => 'I am a pathetic wallet'];
    try {
        control_schema();
        $v = db()->query("SELECT v FROM control_settings WHERE k = 'rituals'")->fetchColumn();
        $j = $v ? json_decode((string)$v, true) : null;
        if (is_array($j)) {
            if (isset($j['kneel_deadline']) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$j['kneel_deadline'])) { $c['kneel_deadline'] = (string)$j['kneel_deadline']; }
            if (isset($j['lines_min']) && is_numeric($j['lines_min'])) { $c['lines_min'] = max(10, min(2000, (int)$j['lines_min'])); }
            if (isset($j['ping_minutes']) && is_numeric($j['ping_minutes'])) { $c['ping_minutes'] = max(1, min(120, (int)$j['ping_minutes'])); }
            if (isset($j['punish_line']) && is_string($j['punish_line']) && trim($j['punish_line']) !== '') { $c['punish_line'] = mb_substr(trim($j['punish_line']), 0, 200); }
        }
    } catch (Throwable $ex) { error_log('rit_cfg: ' . $ex->getMessage()); }
    return $c;
}
function rit_cfg_save(array $in): void {
    $c = rit_cfg();
    if (isset($in['kneel_deadline']) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string)$in['kneel_deadline'])) { $c['kneel_deadline'] = (string)$in['kneel_deadline']; }
    if (isset($in['lines_min'])) { $c['lines_min'] = max(10, min(2000, (int)$in['lines_min'])); }
    if (isset($in['ping_minutes'])) { $c['ping_minutes'] = max(1, min(120, (int)$in['ping_minutes'])); }
    if (isset($in['punish_line']) && trim((string)$in['punish_line']) !== '') { $c['punish_line'] = mb_substr(clean_text((string)$in['punish_line'], 200), 0, 200); }
    control_save_setting('rituals', $c);
}
function rit_tz(): DateTimeZone { static $z = null; if ($z === null) { $z = new DateTimeZone('Europe/London'); } return $z; }
function rit_day(?int $ts = null): string { return (new DateTimeImmutable('@' . ($ts ?? time())))->setTimezone(rit_tz())->format('Y-m-d'); }
function rit_day_ts(string $day, string $hms = '00:00:00'): int { return (new DateTimeImmutable($day . ' ' . $hms, rit_tz()))->getTimestamp(); }
function rit_day_end(string $day): int { return (new DateTimeImmutable($day . ' 00:00:00', rit_tz()))->modify('+1 day')->getTimestamp(); }
function rit_kneel_due(string $day): int { return rit_day_ts($day, rit_cfg()['kneel_deadline'] . ':00'); }
function rit_week_start(?int $ts = null): string {
    $d = (new DateTimeImmutable('@' . ($ts ?? time())))->setTimezone(rit_tz());
    return $d->modify('-' . ((int)$d->format('N') - 1) . ' days')->format('Y-m-d');
}
function rit_week_end(string $ws): int { return (new DateTimeImmutable($ws . ' 00:00:00', rit_tz()))->modify('+7 days')->getTimestamp(); }
function rit_dlabel(string $day): string { return (new DateTimeImmutable($day . ' 12:00:00', rit_tz()))->format('D j M'); }
function rit_due_ts(array $r): int {
    $day = (string)$r['day'];
    if ($r['kind'] === 'kneel') { return rit_kneel_due($day); }
    if ($r['kind'] === 'receipt') { return rit_week_end($day); }
    return rit_day_end($day);
}

// ---------------- mantras ----------------
function rit_mantra_for(string $day): array {
    rit_schema();
    $st = db()->prepare('SELECT text FROM rit_mantras WHERE day = ?');
    $st->execute([$day]);
    $t = $st->fetchColumn();
    if ($t !== false && $t !== null && $t !== '') { return [(string)$t, true]; }
    return [RIT_MANTRAS[intdiv(rit_day_ts($day, '12:00:00'), 86400) % count(RIT_MANTRAS)], false];
}
/** Case-, punctuation- and spacing-tolerant form used to compare mantras and punishment lines. */
function rit_norm(string $s): string {
    $s = mb_strtolower(str_replace(["\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}"], ["'", "'", '"', '"'], $s), 'UTF-8');
    $s = preg_replace('/[^\p{L}\p{N}\s]+/u', '', $s) ?? '';
    return trim(preg_replace('/\s+/u', ' ', $s) ?? '');
}

// ---------------- rows ----------------
function rit_row(int $mid, string $day, string $kind): array {
    rit_schema();
    $pdo = db();
    $pdo->prepare('INSERT IGNORE INTO rit_daily (member_id, day, kind, status, created_at) VALUES (?,?,?,?,?)')->execute([$mid, $day, $kind, 'open', now_utc()]);
    $st = $pdo->prepare('SELECT * FROM rit_daily WHERE member_id = ? AND day = ? AND kind = ?');
    $st->execute([$mid, $day, $kind]);
    return $st->fetch() ?: [];
}
/** Make sure every active toy has rows for yesterday + today (and this/last week's receipt) so a missed day can't hide. */
function rit_sync(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    try {
        rit_schema();
        $pdo = db();
        $today = rit_day(); $yday = rit_day(time() - 86400);
        $pdo->prepare("INSERT IGNORE INTO rit_daily (member_id, day, kind, status, created_at)
            SELECT t.member_id, d.day, k.kind, 'open', ? FROM control_toys t
            JOIN (SELECT ? AS day UNION SELECT ?) d JOIN (SELECT 'kneel' AS kind UNION SELECT 'lines' UNION SELECT 'mantra') k
            WHERE t.status = 'active' AND t.enrolled_at IS NOT NULL")->execute([now_utc(), $today, $yday]);
        $ws = rit_week_start(); $pw = rit_week_start(time() - 7 * 86400);
        $pdo->prepare("INSERT IGNORE INTO rit_daily (member_id, day, kind, status, created_at)
            SELECT t.member_id, w.day, 'receipt', 'open', ? FROM control_toys t JOIN (SELECT ? AS day UNION SELECT ?) w
            WHERE t.status = 'active' AND t.enrolled_at IS NOT NULL")->execute([now_utc(), $ws, $pw]);
    } catch (Throwable $ex) { error_log('rit_sync: ' . $ex->getMessage()); }
}
function rit_state(int $mid): array {
    rit_schema();
    $day = rit_day(); $ws = rit_week_start();
    [$mt, $custom] = rit_mantra_for($day);
    $pdo = db();
    $q = $pdo->prepare("SELECT * FROM rit_pings WHERE member_id = ? AND status IN ('open','rejected') ORDER BY id DESC LIMIT 3"); $q->execute([$mid]);
    $pings = $q->fetchAll();
    $q = $pdo->prepare('SELECT * FROM rit_lines WHERE member_id = ? AND completed_at IS NULL AND cancelled = 0 ORDER BY id LIMIT 1'); $q->execute([$mid]);
    $lp = $q->fetch() ?: null;
    return ['day' => $day, 'ws' => $ws, 'kneel' => rit_row($mid, $day, 'kneel'), 'lines' => rit_row($mid, $day, 'lines'), 'mantra' => rit_row($mid, $day, 'mantra'),
        'receipt' => rit_row($mid, $ws, 'receipt'), 'mantra_text' => $mt, 'mantra_custom' => $custom, 'pings' => $pings, 'punish' => $lp];
}
function rit_ok(array $r): bool { return in_array($r['status'] ?? '', ['approved', 'submitted'], true); }

// ---------------- sub actions (throw RuntimeException with a member-safe message) ----------------
function rit_clean_long(string $s, int $max): string {
    $s = str_replace("\r", '', strip_tags($s));
    $s = preg_replace('/[^\P{C}\n]+/u', '', $s) ?? '';
    return trim(mb_substr($s, 0, $max));
}
function rit_submit_kneel(int $mid): string {
    $st = rit_state($mid); $r = $st['kneel'];
    if (in_array($r['status'], ['approved', 'submitted'], true)) { throw new RuntimeException('Today’s kneel is already sent. Stop fidgeting.'); }
    $p = control_process_upload($_FILES['photo'] ?? null);
    $media = control_store_media($mid, 'kneel', $p);
    db()->prepare("UPDATE rit_daily SET status = 'submitted', media_id = ?, submitted_at = ?, reviewed_at = NULL WHERE id = ?")->execute([$media, now_utc(), (int)$r['id']]);
    control_event($mid, 'kneel_sent', rit_dlabel($st['day']));
    $late = time() > rit_kneel_due($st['day']);
    return ($late ? 'Late, but sent. ' : '') . 'Kneel photo sent 🧎 Pray I approve it.';
}
function rit_submit_lines(int $mid, string $text): string {
    $st = rit_state($mid); $r = $st['lines'];
    if ($r['status'] === 'approved') { throw new RuntimeException('You already worshipped today. Come back tomorrow, greedy.'); }
    $text = rit_clean_long($text, 3000); $min = (int)rit_cfg()['lines_min']; $len = mb_strlen($text);
    if ($len < $min) { throw new RuntimeException('Not enough. I want at least ' . $min . ' characters, you gave me ' . $len . '. Try harder.'); }
    db()->prepare("UPDATE rit_daily SET status = 'approved', text = ?, submitted_at = ?, reviewed_at = ? WHERE id = ?")->execute([$text, now_utc(), now_utc(), (int)$r['id']]);
    control_event($mid, 'worship_lines', $len . ' chars');
    return 'Worship lines delivered 💌 I might read them. Might.';
}
function rit_submit_mantra(int $mid, string $text): string {
    $st = rit_state($mid); $r = $st['mantra'];
    if ($r['status'] === 'approved') { throw new RuntimeException('Mantra done for today. Good boy.'); }
    if (rit_norm($text) === '' || rit_norm($text) !== rit_norm($st['mantra_text'])) { throw new RuntimeException('Not right. Read it again and type it exactly. Capitals and commas don’t matter, words do.'); }
    db()->prepare("UPDATE rit_daily SET status = 'approved', text = ?, submitted_at = ?, reviewed_at = ? WHERE id = ?")->execute([rit_clean_long($text, 250), now_utc(), now_utc(), (int)$r['id']]);
    control_event($mid, 'mantra_done', rit_dlabel($st['day']));
    return 'Mantra done 🕯️ Say it again in your head all day.';
}
function rit_submit_receipt(int $mid, string $amountRaw, string $note): string {
    $st = rit_state($mid); $r = $st['receipt'];
    if (in_array($r['status'], ['approved', 'submitted'], true)) { throw new RuntimeException('This week’s receipt is already in. Next one’s due next week.'); }
    $raw = str_replace([',', '£', ' '], '', $amountRaw);
    if (!preg_match('/^\d{1,6}(\.\d{1,2})?$/', $raw) || (float)$raw <= 0) { throw new RuntimeException('Put the amount you spent, e.g. 25 or 12.50.'); }
    $p = control_process_upload($_FILES['photo'] ?? null);
    $media = control_store_media($mid, 'receipt', $p);
    db()->prepare("UPDATE rit_daily SET status = 'submitted', text = ?, amount_gbp = ?, media_id = ?, submitted_at = ?, reviewed_at = NULL WHERE id = ?")
        ->execute([rit_clean_long($note, 200), number_format((float)$raw, 2, '.', ''), $media, now_utc(), (int)$r['id']]);
    control_event($mid, 'receipt_sent', price_label((float)$raw));
    return 'Receipt sent 🧾 ' . price_label((float)$raw) . ' of your hard-earned. I’ll check it.';
}
function rit_submit_ping(int $mid, int $id): string {
    $st = db()->prepare("SELECT * FROM rit_pings WHERE id = ? AND member_id = ? AND status IN ('open','rejected')");
    $st->execute([$id, $mid]);
    $p = $st->fetch();
    if (!$p) { throw new RuntimeException('That ping is closed.'); }
    $up = control_process_upload($_FILES['photo'] ?? null);
    $media = control_store_media($mid, 'ping', $up);
    db()->prepare("UPDATE rit_pings SET status = 'submitted', media_id = ?, submitted_at = ?, reviewed_at = NULL WHERE id = ?")->execute([$media, now_utc(), $id]);
    control_event($mid, 'ping_sent', (string)$p['code']);
    return (time() > ctl_ts($p['due_at']) ? 'LATE, ' : '') . 'Proof sent 📸 Waiting on my verdict.';
}
function rit_submit_punish_lines(int $mid, int $id, string $text): string {
    $st = db()->prepare('SELECT * FROM rit_lines WHERE id = ? AND member_id = ? AND completed_at IS NULL AND cancelled = 0');
    $st->execute([$id, $mid]);
    $a = $st->fetch();
    if (!$a) { throw new RuntimeException('Those lines are already done.'); }
    $want = rit_norm((string)$a['line']); $left = (int)$a['total'] - (int)$a['done']; $good = 0; $bad = 0;
    foreach (preg_split('/\n/', str_replace("\r", '', $text)) ?: [] as $ln) {
        if (trim($ln) === '') { continue; }
        if (rit_norm($ln) === $want) { if ($good < $left) { $good++; } } else { $bad++; }
    }
    if ($good === 0) { throw new RuntimeException($bad ? 'None of those matched. Every line has to be: “' . $a['line'] . '”' : 'Type the lines first.'); }
    $done = (int)$a['done'] + $good; $fin = $done >= (int)$a['total'];
    db()->prepare('UPDATE rit_lines SET done = ?, completed_at = ? WHERE id = ?')->execute([$done, $fin ? now_utc() : null, $id]);
    control_event($mid, $fin ? 'lines_done' : 'lines_progress', $done . '/' . $a['total']);
    return $fin ? 'All ' . $a['total'] . ' lines done 🎀 You’re free to go. This time.'
        : $good . ' counted' . ($bad ? ', ' . $bad . ' wrong (ignored)' : '') . '. ' . ((int)$a['total'] - $done) . ' to go. Keep writing.';
}

// ---------------- owner actions ----------------
function rit_notify(int $mid, string $title, string $body): string { return push_notify_member($mid, $title, $body, '/control.php', 'high'); }
/** Proof ping to some toys. Returns [count, code]. */
function rit_make_ping(array $mids, int $minutes): array {
    rit_schema();
    $minutes = max(1, min(120, $minutes)); $n = 0; $last = '';
    foreach ($mids as $mid) {
        $mid = (int)$mid;
        $code = RIT_CODES[random_int(0, count(RIT_CODES) - 1)] . random_int(10, 99);
        db()->prepare('INSERT INTO rit_pings (member_id, code, due_at, created_at) VALUES (?,?,?,?)')->execute([$mid, $code, ctl_plus($minutes * 60), now_utc()]);
        control_event($mid, 'ping_sent_to_toy', $code);
        rit_notify($mid, '📸 Proof ping', $minutes . ($minutes === 1 ? ' minute' : ' minutes') . '. Pic holding ' . $code . '. Go.');
        $n++; $last = $code;
    }
    return [$n, $last];
}
function rit_give_lines(int $mid, string $line, int $count, string $reason = ''): int {
    rit_schema();
    $line = trim(mb_substr(preg_replace('/\s+/u', ' ', strip_tags($line)) ?? '', 0, 200));
    $count = max(1, min(500, $count));
    db()->prepare('INSERT INTO rit_lines (member_id, line, reason, total, created_at) VALUES (?,?,?,?,?)')->execute([$mid, $line, mb_substr($reason, 0, 200), $count, now_utc()]);
    $id = (int)db()->lastInsertId();
    control_event($mid, 'lines_given', $count . '× ' . $line);
    rit_notify($mid, '✍️ Lines', 'Write “' . $line . '” × ' . $count . '. You’re not going anywhere until it’s done.');
    return $id;
}
/** $kind: 'daily' | 'ping'. Returns [member_id, label] or null. */
function rit_review(string $kind, int $id, bool $ok): ?array {
    rit_schema();
    $pdo = db();
    if ($kind === 'ping') {
        $st = $pdo->prepare("SELECT * FROM rit_pings WHERE id = ? AND status = 'submitted'"); $st->execute([$id]); $r = $st->fetch();
        if (!$r) { return null; }
        $pdo->prepare('UPDATE rit_pings SET status = ?, reviewed_at = ? WHERE id = ?')->execute([$ok ? 'approved' : 'rejected', now_utc(), $id]);
        control_event((int)$r['member_id'], $ok ? 'ping_approved' : 'ping_rejected', (string)$r['code']);
        return [(int)$r['member_id'], 'proof ping ' . $r['code']];
    }
    $st = $pdo->prepare("SELECT * FROM rit_daily WHERE id = ? AND status = 'submitted'"); $st->execute([$id]); $r = $st->fetch();
    if (!$r) { return null; }
    $pdo->prepare('UPDATE rit_daily SET status = ?, reviewed_at = ? WHERE id = ?')->execute([$ok ? 'approved' : 'rejected', now_utc(), $id]);
    control_event((int)$r['member_id'], ($r['kind'] === 'receipt' ? 'receipt_' : 'kneel_') . ($ok ? 'approved' : 'rejected'), (string)$r['day']);
    return [(int)$r['member_id'], $r['kind'] === 'receipt' ? 'spend receipt' : 'kneel photo'];
}
function rit_mantra_set(string $day, string $text): bool {
    rit_schema();
    $text = trim(mb_substr(clean_text($text, 200), 0, 200));
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) || $text === '' || rit_norm($text) === '') { return false; }
    db()->prepare('INSERT INTO rit_mantras (day, text) VALUES (?,?) ON DUPLICATE KEY UPDATE text = VALUES(text)')->execute([$day, $text]);
    return true;
}
function rit_mantra_del(string $day): void { rit_schema(); db()->prepare('DELETE FROM rit_mantras WHERE day = ?')->execute([$day]); }
function rit_dismiss(string $type, int $id): void {
    rit_schema();
    if ($type === 'rit_daily') { db()->prepare('UPDATE rit_daily SET alert_dismissed = 1 WHERE id = ?')->execute([$id]); }
    elseif ($type === 'rit_ping') { db()->prepare('UPDATE rit_pings SET alert_dismissed = 1 WHERE id = ?')->execute([$id]); }
}

// ---------------- missed alerts / pending ----------------
/** Red alerts for the strip. $test = the test toy's own list; otherwise real (non-test) toys only. */
function rit_missed(?int $only = null, bool $test = false): array {
    $out = [];
    try {
        rit_sync();
        $pdo = db(); $now = time(); $t = $test ? 1 : 0;
        $w = $only ? ' AND r.member_id = ' . (int)$only : '';
        $names = ['kneel' => 'daily kneel', 'lines' => 'worship lines', 'mantra' => 'mantra', 'receipt' => 'weekly spend receipt'];
        $q = $pdo->query("SELECT r.*, t.handle, t.enrolled_at FROM rit_daily r JOIN control_toys t ON t.member_id = r.member_id JOIN members m ON m.id = r.member_id
            WHERE t.status = 'active' AND m.is_test = $t AND r.alert_dismissed = 0 AND r.status IN ('open','rejected')$w");
        foreach ($q as $r) {
            $due = rit_due_ts($r); $enr = ctl_ts($r['enrolled_at']);
            if ($due > $now || $now - $enr < 900) { continue; }
            if ($r['kind'] === 'receipt' ? $enr >= rit_day_ts((string)$r['day']) : rit_day($enr) > (string)$r['day']) { continue; }
            $lbl = $r['kind'] === 'receipt' ? 'week of ' . rit_dlabel((string)$r['day']) : rit_dlabel((string)$r['day']);
            $out[] = ['type' => 'rit_daily', 'id' => (int)$r['id'], 'member_id' => (int)$r['member_id'], 'handle' => $test ? 'TEST' : $r['handle'],
                'label' => ($r['status'] === 'rejected' ? 'Rejected and never redone: ' : 'Missed ') . $names[$r['kind']] . ' (' . $lbl . ')', 'overdue' => $now - $due];
        }
        $q = $pdo->query("SELECT p.*, t.handle FROM rit_pings p JOIN control_toys t ON t.member_id = p.member_id JOIN members m ON m.id = p.member_id
            WHERE t.status = 'active' AND m.is_test = $t AND p.alert_dismissed = 0 AND p.status IN ('open','rejected') AND p.due_at < " . $pdo->quote(gmdate('Y-m-d H:i:s', $now)) . str_replace('r.member_id', 'p.member_id', $w));
        foreach ($q as $p) {
            $out[] = ['type' => 'rit_ping', 'id' => (int)$p['id'], 'member_id' => (int)$p['member_id'], 'handle' => $test ? 'TEST' : $p['handle'],
                'label' => 'Proof ping ' . $p['code'] . ($p['status'] === 'rejected' ? ' rejected and not redone' : ' not sent in time'), 'overdue' => $now - ctl_ts($p['due_at'])];
        }
    } catch (Throwable $ex) { error_log('rit_missed: ' . $ex->getMessage()); }
    return $out;
}
/** Everything waiting for approval: [['k'=>'daily'|'ping', row..., 'handle'=>..]]. */
function rit_pending(int $only = 0): array {
    $out = [];
    try {
        rit_schema();
        $pdo = db(); $w = $only ? ' AND x.member_id = ' . (int)$only : '';
        foreach ($pdo->query("SELECT x.*, t.handle FROM rit_daily x JOIN control_toys t ON t.member_id = x.member_id WHERE x.status = 'submitted' AND x.kind IN ('kneel','receipt')$w ORDER BY x.submitted_at") as $r) { $out[] = ['k' => 'daily'] + $r; }
        foreach ($pdo->query("SELECT x.*, t.handle FROM rit_pings x JOIN control_toys t ON t.member_id = x.member_id WHERE x.status = 'submitted'$w ORDER BY x.submitted_at") as $r) { $out[] = ['k' => 'ping'] + $r; }
    } catch (Throwable $ex) { error_log('rit_pending: ' . $ex->getMessage()); }
    return $out;
}
function rit_pending_count(): int {
    try {
        rit_schema(); $pdo = db();
        return (int)$pdo->query("SELECT COUNT(*) FROM rit_daily WHERE status = 'submitted' AND kind IN ('kneel','receipt') AND member_id NOT IN (SELECT id FROM members WHERE is_test = 1)")->fetchColumn()
            + (int)$pdo->query("SELECT COUNT(*) FROM rit_pings WHERE status = 'submitted' AND member_id NOT IN (SELECT id FROM members WHERE is_test = 1)")->fetchColumn();
    } catch (Throwable $ex) { return 0; }
}
function rit_delete_for_member(int $mid): void {
    try {
        rit_schema(); $pdo = db();
        foreach (['rit_daily', 'rit_pings', 'rit_lines'] as $t) { $pdo->prepare("DELETE FROM $t WHERE member_id = ?")->execute([$mid]); }
    } catch (Throwable $ex) { error_log('rit_delete_for_member: ' . $ex->getMessage()); }
}

// ---------------- owner summaries ----------------
function rit_summary(int $mid): array {
    $st = rit_state($mid); $now = time();
    $chip = static function (array $r, int $due) use ($now): array {
        if ($r['status'] === 'approved') { return ['✓', 'ok', 'done']; }
        if ($r['status'] === 'submitted') { return ['⏳', 'wait', 'waiting for you']; }
        if ($r['status'] === 'rejected') { return ['✗', 'bad', 'rejected']; }
        return $now > $due ? ['✗', 'bad', 'missed'] : ['○', 'open', 'not yet'];
    };
    $pdo = db();
    $q = $pdo->prepare("SELECT COUNT(*) c, COALESCE(SUM(amount_gbp),0) s FROM rit_daily WHERE member_id = ? AND kind = 'receipt' AND status = 'approved' AND day >= ?"); $q->execute([$mid, rit_week_start(time() - 28 * 86400)]);
    $tot = $q->fetch();
    return ['st' => $st, 'kneel' => $chip($st['kneel'], rit_kneel_due($st['day'])), 'lines' => $chip($st['lines'], rit_day_end($st['day'])),
        'mantra' => $chip($st['mantra'], rit_day_end($st['day'])), 'receipt' => $chip($st['receipt'], rit_week_end($st['ws'])), 'rec4' => $tot];
}
function rit_feed(int $limit = 15, int $mid = 0): array {
    try {
        rit_schema();
        $w = $mid ? ' AND r.member_id = ' . (int)$mid : '';
        return db()->query("SELECT r.*, t.handle FROM rit_daily r JOIN control_toys t ON t.member_id = r.member_id WHERE r.kind = 'lines' AND r.status = 'approved' AND r.text IS NOT NULL$w ORDER BY r.submitted_at DESC LIMIT " . (int)$limit)->fetchAll();
    } catch (Throwable $ex) { return []; }
}

// ---------------- HTML: sub app ----------------
function rit_status_chip(array $r, int $due): string {
    $now = time();
    return match ($r['status'] ?? 'open') {
        'approved' => '<span class="ctl-st st-approved">done ✓</span>',
        'submitted' => '<span class="ctl-st st-submitted">waiting for Mistress</span>',
        'rejected' => '<span class="ctl-st st-rejected">rejected, redo it</span>',
        default => $now > $due ? '<span class="ctl-st st-rejected">MISSED</span>' : '<span class="ctl-st st-open">to do</span>',
    };
}
/** [topHtml, blockHtml]: the Today checklist + ritual cards + ping card, and the un-dismissable lines overlay. */
function rit_member_html(int $mid, string $csrf): array {
    $S = rit_state($mid); $cfg = rit_cfg(); $e = static fn($s) => e((string)$s); $now = time();
    $kDue = rit_kneel_due($S['day']); $dEnd = rit_day_end($S['day']); $wEnd = rit_week_end($S['ws']);
    $k = $S['kneel']; $l = $S['lines']; $m = $S['mantra']; $rc = $S['receipt'];
    $mark = static fn(array $r) => in_array($r['status'], ['approved'], true) ? '✓' : ($r['status'] === 'submitted' ? '⏳' : '○');
    $cls = static fn(array $r) => $r['status'] === 'approved' ? ' done' : ($r['status'] === 'submitted' ? ' wait' : '');
    $left = (int)!in_array($k['status'], ['approved', 'submitted'], true) + (int)($l['status'] !== 'approved') + (int)($m['status'] !== 'approved');
    $h = '<section class="ctl-card rit-today' . ($left ? ' glow' : '') . '" id="rit-today"><h2>Today 🎀</h2>'
        . '<p class="ctl-dim">' . ($left ? $left . ' thing' . ($left === 1 ? '' : 's') . ' left, toy. Don’t make me chase you.' : 'All done. Good boy. See you tomorrow.') . '</p><ul class="rit-list">'
        . '<li class="' . trim($cls($k)) . '"><a href="#rit-kneel"><i>' . $mark($k) . '</i><span>🧎 Kneel photo<small>by ' . $e(rit_kneel_due_label($S['day'])) . '</small></span></a></li>'
        . '<li class="' . trim($cls($l)) . '"><a href="#rit-lines"><i>' . $mark($l) . '</i><span>💌 Worship lines<small>min ' . (int)$cfg['lines_min'] . ' characters</small></span></a></li>'
        . '<li class="' . trim($cls($m)) . '"><a href="#rit-mantra"><i>' . $mark($m) . '</i><span>🕯️ Mantra<small>retype it exactly</small></span></a></li>'
        . '<li class="' . trim($cls($rc)) . '"><a href="#rit-receipt"><i>' . $mark($rc) . '</i><span>🧾 Weekly receipt<small>due Sun ' . $e(ctl_uk(gmdate('Y-m-d H:i:s', $wEnd - 60), 'j M')) . '</small></span></a></li>'
        . '</ul></section>';
    $top = '';
    foreach ($S['pings'] as $p) {
        $due = ctl_ts($p['due_at']); $late = $due < $now;
        $top .= '<section class="ctl-card glow rit-ping" id="rit-ping-' . (int)$p['id'] . '"><p class="ctl-kicker">proof ping' . ($p['status'] === 'rejected' ? ' · rejected, redo it' : '') . '</p>'
            . '<h2>📸 Pic holding <b class="rit-code">' . $e($p['code']) . '</b></h2>'
            . ($late ? '<p class="ctl-late"><b>LATE.</b> Send it anyway. It’s on your record.</p>' : '<div class="ctl-count rit-cd" data-end="' . ($due * 1000) . '">--:--</div><p class="ctl-dim">Hold a paper with the code, or write it on your hand. Face or no face, I want it NOW.</p>')
            . '<form method="post" enctype="multipart/form-data">' . $csrf . '<input type="hidden" name="action" value="rit_ping"><input type="hidden" name="id" value="' . (int)$p['id'] . '">'
            . '<label class="ctl-file">📸 Take the pic<input type="file" name="photo" accept="image/*" capture="user" required></label><button class="ctl-btn" type="submit">SEND PROOF</button></form></section>';
    }
    $top .= $h;
    // kneel
    $top .= '<section class="ctl-card rit-card" id="rit-kneel"><h2>Today’s kneel 🧎‍♂️ ' . rit_status_chip($k, $kDue) . '</h2>';
    if ($k['status'] === 'approved') { $top .= '<p class="ctl-dim">Approved. Knees: sufficiently bruised. ✓</p>'; }
    elseif ($k['status'] === 'submitted') { $top .= '<p class="ctl-dim">Sent ' . $e(ctl_uk((string)$k['submitted_at'], 'H:i')) . '. I’ll look when I’m bored.</p>'; }
    else {
        $top .= '<p class="ctl-dim">A photo of you on your knees. Once a day, no excuses. ' . ($kDue > $now ? 'Due by <b>' . $e(rit_kneel_due_label($S['day'])) . '</b> · <span class="ctl-count inline" data-end="' . ($kDue * 1000) . '">--</span>' : '<b class="ctl-late">Deadline passed.</b> Send it anyway.') . '</p>'
            . '<form method="post" enctype="multipart/form-data">' . $csrf . '<input type="hidden" name="action" value="rit_kneel"><label class="ctl-file">📸 Photo on your knees<input type="file" name="photo" accept="image/*" capture="user" required></label><button class="ctl-btn" type="submit">SEND KNEEL 🧎</button></form>';
    }
    $top .= '</section>';
    // lines
    $top .= '<section class="ctl-card rit-card" id="rit-lines"><h2>Worship lines 💌 ' . rit_status_chip($l, $dEnd) . '</h2>';
    if ($l['status'] === 'approved') { $top .= '<p class="ctl-dim">Delivered. Tomorrow you go again.</p><blockquote class="rit-quote">' . nl2br($e($l['text'])) . '</blockquote>'; }
    else {
        $top .= '<p class="ctl-dim">Tell me how much you worship me. In your own words, from the heart (or the wallet). At least ' . (int)$cfg['lines_min'] . ' characters.</p>'
            . '<form method="post">' . $csrf . '<input type="hidden" name="action" value="rit_lines"><textarea name="text" rows="5" maxlength="3000" data-min="' . (int)$cfg['lines_min'] . '" placeholder="Dear Mistress…" required></textarea><p class="ctl-dim rit-count" data-for="text">0 / ' . (int)$cfg['lines_min'] . '</p><button class="ctl-btn" type="submit">DELIVER TO MISTRESS 💌</button></form>';
    }
    $top .= '</section>';
    // mantra
    $top .= '<section class="ctl-card rit-card" id="rit-mantra"><h2>Today’s mantra 🕯️ ' . rit_status_chip($m, $dEnd) . '</h2><blockquote class="rit-quote big">' . $e($S['mantra_text']) . '</blockquote>';
    if ($m['status'] === 'approved') { $top .= '<p class="ctl-dim">Typed perfectly. For once.</p>'; }
    else {
        $top .= '<p class="ctl-dim">Retype it exactly. Capitals and punctuation don’t matter, the words do.</p>'
            . '<form method="post" autocomplete="off">' . $csrf . '<input type="hidden" name="action" value="rit_mantra"><input type="text" name="text" maxlength="250" data-nopaste="1" data-match="' . $e(rit_norm($S['mantra_text'])) . '" placeholder="Type it. Don’t paste, cheat." required><p class="ctl-dim rit-match" hidden></p><button class="ctl-btn" type="submit">I SAID IT 🕯️</button></form>';
    }
    $top .= '</section>';
    // receipt
    $top .= '<section class="ctl-card rit-card" id="rit-receipt"><h2>Weekly receipt 🧾 ' . rit_status_chip($rc, $wEnd) . '</h2>';
    if ($rc['status'] === 'approved') { $top .= '<p class="ctl-dim">Logged: ' . $e(price_label((float)$rc['amount_gbp'])) . '. Good spender.</p>'; }
    elseif ($rc['status'] === 'submitted') { $top .= '<p class="ctl-dim">' . $e(price_label((float)$rc['amount_gbp'])) . ' sent. Waiting on me.</p>'; }
    else {
        $top .= '<p class="ctl-dim">Once a week: prove what you spent on me (or on being a good toy). Amount + screenshot or photo of the receipt. Due Sunday night.</p>'
            . '<form method="post" enctype="multipart/form-data">' . $csrf . '<input type="hidden" name="action" value="rit_receipt"><div class="ctl-grid2"><input name="amount" inputmode="decimal" maxlength="9" placeholder="Amount £" required><input name="note" maxlength="200" placeholder="What for?"></div>'
            . '<label class="ctl-file">🧾 Receipt / proof<input type="file" name="photo" accept="image/*" required></label><button class="ctl-btn" type="submit">SEND RECEIPT</button></form>';
    }
    $top .= '</section>';
    // punishment lines overlay: cannot be dismissed until done
    $block = '';
    if ($S['punish']) {
        $a = $S['punish']; $pct = (int)floor(100 * (int)$a['done'] / max(1, (int)$a['total']));
        $block = '<div class="rit-block" role="dialog" aria-modal="true" id="rit-punish"><div class="rit-block-in">'
            . '<p class="ctl-kicker">punishment lines</p><h2>✍️ Write it. ' . (int)$a['total'] . ' times.</h2>'
            . '<blockquote class="rit-quote big">' . $e($a['line']) . '</blockquote>'
            . '<div class="rit-bar"><i style="width:' . $pct . '%"></i></div><p class="ctl-dim"><b>' . (int)$a['done'] . ' / ' . (int)$a['total'] . '</b> done · ' . ((int)$a['total'] - (int)$a['done']) . ' to go' . ((string)$a['reason'] !== '' ? ' · ' . $e($a['reason']) : '') . '</p>'
            . '<form method="post">' . $csrf . '<input type="hidden" name="action" value="rit_punish_lines"><input type="hidden" name="id" value="' . (int)$a['id'] . '">'
            . '<textarea name="text" rows="6" data-nopaste="1" data-match="' . $e(rit_norm($a['line'])) . '" placeholder="One line per row. Each must match. No pasting." required></textarea><p class="ctl-dim rit-match" hidden></p>'
            . '<button class="ctl-btn" type="submit">SUBMIT LINES</button></form><p class="ctl-dim small">You can’t close this until every line is done. That’s the point.</p></div></div>';
    }
    return [$top, $block];
}
function rit_kneel_due_label(string $day): string { return rit_cfg()['kneel_deadline']; }

// ---------------- HTML: owner ----------------
function rit_thumb(?int $id, string $alt = ''): string {
    return $id ? '<a href="control-img.php?id=' . $id . '&amp;t=full" target="_blank" rel="noopener"><img src="control-img.php?id=' . $id . '&amp;t=thumb" alt="' . e($alt) . '" loading="lazy"></a>' : '';
}
function rit_form(string $csrf, int $mid, string $action, string $label, string $cls = '', array $extra = [], bool $stay = true, string $confirm = ''): string {
    $h = '<form method="post"' . ($confirm !== '' ? ' onsubmit="return confirm(' . htmlspecialchars(json_encode($confirm, JSON_UNESCAPED_UNICODE), ENT_QUOTES) . ')"' : '') . '><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="member" value="' . $mid . '">'
        . ($stay ? '<input type="hidden" name="stay" value="1">' : '') . '<input type="hidden" name="action" value="' . e($action) . '">';
    foreach ($extra as $k => $v) { $h .= '<input type="hidden" name="' . e((string)$k) . '" value="' . e((string)$v) . '">'; }
    return $h . '<button class="b ' . e($cls) . '">' . $label . '</button></form>';
}
/** Items for the "Needs you now" strip: [count, html]. */
function rit_needs_html(int $only, string $csrf, int $testId): array {
    $items = rit_pending($only); $stay = $only > 0; $h = '';
    foreach ($items as $r) {
        $mid = (int)$r['member_id']; $pill = ($testId && $mid === $testId) ? ' <span class="pill test">🧪 TEST</span>' : '';
        $isPing = $r['k'] === 'ping'; $isRec = !$isPing && $r['kind'] === 'receipt';
        $late = $isPing ? ctl_ts($r['submitted_at']) > ctl_ts($r['due_at']) : (!$isRec && ctl_ts($r['submitted_at']) > rit_kneel_due((string)$r['day']));
        $title = $isPing ? '📸 Proof ping · code <b>' . e($r['code']) . '</b>' : ($isRec ? '🧾 Spend receipt · week of ' . e(rit_dlabel((string)$r['day'])) : '🧎 Daily kneel · ' . e(rit_dlabel((string)$r['day'])));
        $h .= '<div class="nitem"><div class="nh"><a class="who" href="?toy=' . $mid . '">' . e($r['handle']) . ' ›</a>' . $pill . '<span class="dim">' . e(ctl_uk($r['submitted_at'], 'j M H:i')) . ($late ? ' · <b class="hot">late</b>' : '') . '</span></div>'
            . '<div class="pf">' . rit_thumb($r['media_id'] ? (int)$r['media_id'] : null, 'Proof') . '<div>' . ($isRec ? '<div class="amt">' . e(price_label((float)$r['amount_gbp'])) . '</div>' : '') . '<div class="nl">' . $title . '</div>' . (!empty($r['text']) && $isRec ? '<div class="dim">' . e($r['text']) . '</div>' : '') . '</div></div>'
            . '<div class="two-b">' . rit_form($csrf, $mid, 'rit_review', 'Approve ✓', 'pri', ['kind' => $r['k'], 'id' => (int)$r['id'], 'verdict' => 'approve'], $stay)
            . rit_form($csrf, $mid, 'rit_review', 'Reject', 'del', ['kind' => $r['k'], 'id' => (int)$r['id'], 'verdict' => 'reject'], $stay) . '</div></div>';
    }
    return [count($items), $h];
}
function rit_admin_css(): string {
    return '.rit-tiles{display:grid;grid-template-columns:1fr 1fr;gap:8px;margin:6px 0 12px}.rit-t{background:rgba(255,255,255,0.05);border:1px solid var(--line);border-radius:14px;padding:10px 12px}.rit-t span{display:block;font-size:.72rem;color:#cdb6c2;text-transform:uppercase;letter-spacing:.06em}.rit-t b{font-size:1.02rem}.rit-t.ok{border-color:rgba(120,230,170,.55)}.rit-t.ok b{color:#9ff0c4}.rit-t.wait{border-color:rgba(255,216,107,.55)}.rit-t.wait b{color:#ffd86b}.rit-t.bad{border-color:#ff3c5a}.rit-t.bad b{color:#ff8aa0}'
        . '.rit-bar{height:10px;border-radius:9px;background:rgba(255,255,255,.1);overflow:hidden;margin:6px 0}.rit-bar i{display:block;height:100%;background:linear-gradient(90deg,#ff2f92,#f6d3c4)}.rit-q{font-style:italic;color:#ffe3ef;border-left:3px solid var(--pk);padding:2px 0 2px 10px;margin:4px 0;white-space:pre-wrap;word-break:break-word}.rit-sub{display:flex;gap:8px;margin-top:8px}.rit-sub .b{flex:1}';
}
function rit_admin_toy_html(int $mid, string $csrf): string {
    $S = rit_summary($mid); $st = $S['st']; $cfg = rit_cfg();
    $tile = static fn(string $label, array $c, string $extra = '') => '<div class="rit-t ' . $c[1] . '"><span>' . $label . '</span><b>' . $c[0] . ' ' . e($c[2]) . '</b>' . $extra . '</div>';
    $rc = $st['receipt'];
    $h = '<section class="card rit"><h2>🎀 Rituals today</h2><div class="rit-tiles">'
        . $tile('🧎 Kneel · by ' . e($cfg['kneel_deadline']), $S['kneel'])
        . $tile('💌 Worship lines', $S['lines'])
        . $tile('🕯️ Mantra', $S['mantra'])
        . $tile('🧾 Receipt this week', $S['receipt'], ($rc['amount_gbp'] !== null ? '<div class="dim">' . e(price_label((float)$rc['amount_gbp'])) . '</div>' : '')) . '</div>'
        . '<p class="dim">Today’s mantra: “' . e($st['mantra_text']) . '”' . ($st['mantra_custom'] ? ' (yours)' : ' (auto)') . '</p>';
    // pending kneel for approval sits in "Needs you now"; show today's photo too
    if (!empty($st['kneel']['media_id'])) { $h .= '<div style="max-width:160px">' . rit_thumb((int)$st['kneel']['media_id'], 'Kneel') . '</div>'; }
    $pdo = db();
    $q = $pdo->prepare('SELECT * FROM rit_lines WHERE member_id = ? ORDER BY id DESC LIMIT 5'); $q->execute([$mid]);
    foreach ($q->fetchAll() as $a) {
        $fin = $a['completed_at'] !== null; $pct = (int)floor(100 * (int)$a['done'] / max(1, (int)$a['total']));
        $h .= '<div class="it"><div class="it-h"><b>✍️ ' . (int)$a['total'] . '× “' . e($a['line']) . '”</b><span class="st">' . ($a['cancelled'] ? 'cancelled' : ($fin ? 'done ✓' : 'writing')) . '</span></div>'
            . '<div class="rit-bar"><i style="width:' . $pct . '%"></i></div><div class="dim">' . (int)$a['done'] . ' / ' . (int)$a['total'] . ' · given ' . e(ctl_uk($a['created_at'], 'j M H:i')) . ($fin ? ' · finished ' . e(ctl_uk($a['completed_at'], 'j M H:i')) : '') . '</div>'
            . (!$fin && !$a['cancelled'] ? '<div style="margin-top:6px">' . rit_form($csrf, $mid, 'rit_lines_cancel', 'Cancel lines', 'sm del', ['id' => (int)$a['id']], true, 'Cancel these lines?') . '</div>' : '') . '</div>';
    }
    $q = $pdo->prepare('SELECT * FROM rit_pings WHERE member_id = ? ORDER BY id DESC LIMIT 5'); $q->execute([$mid]);
    foreach ($q->fetchAll() as $p) {
        $miss = in_array($p['status'], ['open', 'rejected'], true) && ctl_ts($p['due_at']) < time();
        $h .= '<div class="it"><div class="it-h"><b>📸 Ping ' . e($p['code']) . '</b><span class="st">' . e($miss ? 'missed' : $p['status']) . '</span></div><div class="dim">Sent ' . e(ctl_uk($p['created_at'], 'j M H:i')) . ' · due ' . e(ctl_uk($p['due_at'], 'H:i')) . '</div>' . rit_thumb($p['media_id'] ? (int)$p['media_id'] : null, 'Ping proof') . '</div>';
    }
    $h .= '</section>';
    // worship lines + history
    $q = $pdo->prepare("SELECT * FROM rit_daily WHERE member_id = ? AND kind IN ('lines','kneel','mantra') AND status <> 'open' ORDER BY day DESC, kind LIMIT 60"); $q->execute([$mid]);
    $rows = $q->fetchAll();
    $h .= '<details class="sec"><summary>💌 Worship lines &amp; rituals log <span class="cnt2">' . count($rows) . '</span></summary><div class="inner">';
    if (!$rows) { $h .= '<p class="dim">Nothing yet.</p>'; }
    foreach ($rows as $r) {
        $ic = ['lines' => '💌', 'kneel' => '🧎', 'mantra' => '🕯️'][$r['kind']] ?? '•';
        $h .= '<div class="it"><div class="it-h"><b>' . $ic . ' ' . e(rit_dlabel((string)$r['day'])) . ' · ' . e($r['kind']) . '</b><span class="st">' . e($r['status']) . '</span></div>'
            . ($r['kind'] === 'lines' && $r['text'] !== null ? '<div class="rit-q">' . e($r['text']) . '</div>' : '') . ($r['kind'] === 'kneel' ? rit_thumb($r['media_id'] ? (int)$r['media_id'] : null, 'Kneel') : '')
            . '<div class="dim">' . e(ctl_uk($r['submitted_at'], 'j M H:i')) . '</div></div>';
    }
    return $h . '</div></details>';
}
function rit_admin_receipts_html(int $mid, string $csrf): string {
    rit_schema();
    $q = db()->prepare("SELECT * FROM rit_daily WHERE member_id = ? AND kind = 'receipt' AND status <> 'open' ORDER BY day DESC LIMIT 20"); $q->execute([$mid]);
    $rows = $q->fetchAll(); $tot = 0.0;
    $h = '<h3 style="margin-top:14px">🧾 Spend receipts</h3>';
    if (!$rows) { return $h . '<p class="dim">None yet.</p>'; }
    foreach ($rows as $r) { if ($r['status'] === 'approved') { $tot += (float)$r['amount_gbp']; } }
    $h .= '<p class="dim">Approved total (last 20 weeks): <b class="gold">' . e(price_label($tot)) . '</b></p>';
    foreach ($rows as $r) {
        $h .= '<div class="it"><div class="it-h"><b>Week of ' . e(rit_dlabel((string)$r['day'])) . ' <span class="gold">' . e(price_label((float)$r['amount_gbp'])) . '</span></b><span class="st">' . e($r['status']) . '</span></div>'
            . ((string)$r['text'] !== '' ? '<div class="dim">' . e($r['text']) . '</div>' : '') . rit_thumb($r['media_id'] ? (int)$r['media_id'] : null, 'Receipt')
            . ($r['status'] === 'submitted' ? '<div class="two-b">' . rit_form($csrf, $mid, 'rit_review', 'Approve ✓', 'pri', ['kind' => 'daily', 'id' => (int)$r['id'], 'verdict' => 'approve']) . rit_form($csrf, $mid, 'rit_review', 'Reject', 'del', ['kind' => 'daily', 'id' => (int)$r['id'], 'verdict' => 'reject']) . '</div>' : '') . '</div>';
    }
    return $h;
}
function rit_admin_quick_forms(int $mid, string $csrf): string {
    $cfg = rit_cfg(); $c = '<input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="member" value="' . $mid . '"><input type="hidden" name="stay" value="1">';
    return '<form method="post" class="card f qpanel" data-qp="ping" hidden>' . $c . '<input type="hidden" name="action" value="rit_ping"><input type="hidden" name="audience" value="toy"><h3>📸 Proof ping</h3>'
        . '<p class="dim">Random code word. They get a push + in-app pop-up and must upload a pic holding it in time.</p><label>Time to send it</label><div class="inl"><input type="number" name="minutes" value="' . (int)$cfg['ping_minutes'] . '" min="1" max="120" inputmode="numeric"><span>minutes</span></div><button class="b pri">Ping them now 📸</button></form>'
        . '<form method="post" class="card f qpanel" data-qp="lines" hidden>' . $c . '<input type="hidden" name="action" value="rit_lines"><h3>✍️ Give lines</h3>'
        . '<input name="line" maxlength="200" value="' . e($cfg['punish_line']) . '" required><label>How many times</label><div class="inl"><input type="number" name="count" value="50" min="1" max="500" inputmode="numeric"><span>lines</span></div>'
        . '<input name="reason" maxlength="200" placeholder="Why? (they see it, optional)" style="margin-top:8px"><button class="b pri">Make them write ✍️</button></form>';
}
function rit_admin_settings_html(string $csrf): string {
    $cfg = rit_cfg(); $today = rit_day(); $rows = '';
    for ($i = 0; $i < 7; $i++) {
        $d = (new DateTimeImmutable($today . ' 12:00:00', rit_tz()))->modify('+' . $i . ' days')->format('Y-m-d');
        [$t, $custom] = rit_mantra_for($d);
        $rows .= '<div class="it"><div class="it-h"><b>' . e(rit_dlabel($d)) . ($i === 0 ? ' · today' : '') . '</b><span class="st">' . ($custom ? 'yours' : 'auto') . '</span></div><div class="rit-q">' . e($t) . '</div>'
            . ($custom ? '<form method="post" style="margin-top:6px"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="action" value="rit_mantra_del"><input type="hidden" name="day" value="' . e($d) . '"><button class="b sm ghost">Back to auto</button></form>' : '') . '</div>';
    }
    return '<form method="post" class="card f"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="action" value="rit_settings"><h2>🎀 Rituals</h2>'
        . '<label>Daily kneel deadline (UK time)</label><input type="time" name="kneel_deadline" value="' . e($cfg['kneel_deadline']) . '" required>'
        . '<label>Worship lines: minimum characters</label><input type="number" name="lines_min" value="' . (int)$cfg['lines_min'] . '" min="10" max="2000" inputmode="numeric">'
        . '<label>Proof ping: minutes to respond</label><input type="number" name="ping_minutes" value="' . (int)$cfg['ping_minutes'] . '" min="1" max="120" inputmode="numeric">'
        . '<label>Default punishment line (for the “Lines” punishment)</label><input name="punish_line" maxlength="200" value="' . e($cfg['punish_line']) . '">'
        . '<button class="b pri">Save rituals</button><p class="dim" style="margin-top:8px">Missed kneel / lines / mantra / receipt / ping show up in red under “Needs you now” with Punish + Dismiss. Lines and mantra are due by midnight UK; receipts by Sunday midnight.</p></form>'
        . '<div class="card"><h3>🕯️ Mantras</h3><p class="dim">Set a mantra for any day. No mantra set = I pick a bratty one from the list.</p>' . $rows
        . '<form method="post" class="f" style="margin-top:12px"><input type="hidden" name="csrf" value="' . e($csrf) . '"><input type="hidden" name="action" value="rit_mantra_set"><label>Day</label><input type="date" name="day" value="' . e($today) . '" min="' . e($today) . '" required>'
        . '<label>Mantra (they retype it exactly)</label><input name="text" maxlength="200" placeholder="I exist to drain myself for Jorja, la." required><button class="b pri">Set mantra</button></form></div>';
}
function rit_admin_feed_html(): string {
    $rows = rit_feed(12);
    $h = '<details class="sec"><summary>💌 Worship feed <span class="cnt2">' . count($rows) . '</span></summary><div class="inner">';
    if (!$rows) { $h .= '<p class="dim">Nobody’s worshipped you yet today. Rude.</p>'; }
    foreach ($rows as $r) {
        $h .= '<div class="it"><div class="it-h"><a href="?toy=' . (int)$r['member_id'] . '"><b>' . e($r['handle']) . '</b></a><span class="dim">' . e(ctl_uk($r['submitted_at'], 'D j M H:i')) . '</span></div><div class="rit-q">' . e($r['text']) . '</div></div>';
    }
    return $h . '</div></details>';
}
