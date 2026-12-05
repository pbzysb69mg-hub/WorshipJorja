<?php
// Goon Chamber session totals, streaks (Europe/London) and badges.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';

const GOON_MAX_DURATION = 43200; // 12 hours
const GOON_MAX_EDGES = 500;
const GOON_MIN_DURATION = 10;

function goon_stats_schema(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    db()->exec("CREATE TABLE IF NOT EXISTS goon_sessions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        client_key CHAR(32) NOT NULL,
        duration_seconds INT UNSIGNED NOT NULL,
        edges INT UNSIGNED NOT NULL,
        peak_melt TINYINT UNSIGNED NOT NULL,
        day_london DATE NOT NULL,
        created_at DATETIME NOT NULL,
        updated_at DATETIME NOT NULL,
        UNIQUE KEY uq_member_key (member_id, client_key),
        KEY idx_member_day (member_id, day_london)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function london_today(): string {
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->format('Y-m-d');
}

function london_yesterday(): string {
    return (new DateTimeImmutable('now', new DateTimeZone('Europe/London')))->modify('-1 day')->format('Y-m-d');
}

function goon_format_time(int $seconds): string {
    $seconds = max(0, $seconds);
    $h = intdiv($seconds, 3600);
    $m = intdiv($seconds % 3600, 60);
    $s = $seconds % 60;
    if ($h > 0) { return $m > 0 ? "{$h}h {$m}m" : "{$h}h"; }
    if ($m > 0) { return $s > 0 && $m < 10 ? "{$m}m {$s}s" : "{$m}m"; }
    return "{$s}s";
}

function goon_badge_defs(): array {
    return [
        ['id' => 'first_session', 'title' => 'First Session', 'how' => 'Finish your first saved session in the Goon Chamber.', 'check' => fn(array $s) => $s['sessions'] >= 1],
        ['id' => 'edges_10', 'title' => '10 Edges', 'how' => 'Log 10 edges in total.', 'check' => fn(array $s) => $s['edges'] >= 10],
        ['id' => 'edges_100', 'title' => '100 Edges', 'how' => 'Log 100 edges in total.', 'check' => fn(array $s) => $s['edges'] >= 100],
        ['id' => 'time_1h', 'title' => '1 Hour Gooned', 'how' => 'Reach one hour of total goon time.', 'check' => fn(array $s) => $s['seconds'] >= 3600],
        ['id' => 'time_10h', 'title' => '10 Hours Gooned', 'how' => 'Reach ten hours of total goon time.', 'check' => fn(array $s) => $s['seconds'] >= 36000],
        ['id' => 'streak_3', 'title' => '3-Day Streak', 'how' => 'Save a session on 3 days in a row (UK time).', 'check' => fn(array $s) => $s['streak'] >= 3],
        ['id' => 'streak_7', 'title' => '7-Day Streak', 'how' => 'Save a session on 7 days in a row (UK time).', 'check' => fn(array $s) => $s['streak'] >= 7],
        ['id' => 'streak_30', 'title' => '30-Day Streak', 'how' => 'Save a session on 30 days in a row (UK time).', 'check' => fn(array $s) => $s['streak'] >= 30],
        ['id' => 'melt_100', 'title' => 'Brain Melted', 'how' => 'Hit 100% brain melt in a session.', 'check' => fn(array $s) => $s['best_melt'] >= 100],
        ['id' => 'devoted', 'title' => 'Devoted', 'how' => 'Finish 25 saved sessions.', 'check' => fn(array $s) => $s['sessions'] >= 25],
    ];
}

function goon_streak_for(int $memberId): int {
    goon_stats_schema();
    $st = db()->prepare('SELECT DISTINCT day_london FROM goon_sessions WHERE member_id = ? ORDER BY day_london DESC');
    $st->execute([$memberId]);
    $days = $st->fetchAll(PDO::FETCH_COLUMN);
    if (!$days) { return 0; }
    $latest = (string)$days[0];
    if ($latest !== london_today() && $latest !== london_yesterday()) { return 0; }
    $tz = new DateTimeZone('Europe/London');
    $expect = new DateTimeImmutable($latest, $tz);
    $streak = 1;
    for ($i = 1, $n = count($days); $i < $n; $i++) {
        $expect = $expect->modify('-1 day');
        if ((string)$days[$i] !== $expect->format('Y-m-d')) { break; }
        $streak++;
    }
    return $streak;
}

function goon_summary(int $memberId): array {
    goon_stats_schema();
    $st = db()->prepare('SELECT COUNT(*) AS sessions, COALESCE(SUM(duration_seconds),0) AS seconds, COALESCE(SUM(edges),0) AS edges, COALESCE(MAX(duration_seconds),0) AS best_seconds, COALESCE(MAX(peak_melt),0) AS best_melt FROM goon_sessions WHERE member_id = ?');
    $st->execute([$memberId]);
    $row = $st->fetch() ?: [];
    $summary = [
        'sessions' => (int)($row['sessions'] ?? 0),
        'seconds' => (int)($row['seconds'] ?? 0),
        'edges' => (int)($row['edges'] ?? 0),
        'best_seconds' => (int)($row['best_seconds'] ?? 0),
        'best_melt' => (int)($row['best_melt'] ?? 0),
        'streak' => goon_streak_for($memberId),
    ];
    $summary['time'] = goon_format_time($summary['seconds']);
    $summary['best_time'] = goon_format_time($summary['best_seconds']);
    $badges = [];
    foreach (goon_badge_defs() as $b) {
        $earned = (bool)$b['check']($summary);
        $badges[] = ['id' => $b['id'], 'title' => $b['title'], 'how' => $b['how'], 'earned' => $earned];
    }
    $summary['badges'] = $badges;
    $summary['earned'] = count(array_filter($badges, fn($x) => $x['earned']));
    $summary['badge_total'] = count($badges);
    return $summary;
}

function goon_save_session(int $memberId, string $clientKey, int $duration, int $edges, int $peakMelt): array {
    goon_stats_schema();
    if (!preg_match('/^[a-f0-9]{32}$/', $clientKey)) {
        throw new InvalidArgumentException('bad_key');
    }
    $duration = max(0, min(GOON_MAX_DURATION, $duration));
    $edges = max(0, min(GOON_MAX_EDGES, $edges));
    $peakMelt = max(0, min(100, $peakMelt));
    if ($duration < GOON_MIN_DURATION && $edges < 1) {
        throw new InvalidArgumentException('too_short');
    }
    if ($duration < 1 && $edges >= 1) { $duration = GOON_MIN_DURATION; }

    $now = now_utc();
    $day = london_today();
    $st = db()->prepare('SELECT id, day_london FROM goon_sessions WHERE member_id = ? AND client_key = ?');
    $st->execute([$memberId, $clientKey]);
    $existing = $st->fetch();
    if ($existing) {
        db()->prepare('UPDATE goon_sessions SET duration_seconds = ?, edges = ?, peak_melt = GREATEST(peak_melt, ?), updated_at = ? WHERE id = ?')
            ->execute([$duration, $edges, $peakMelt, $now, $existing['id']]);
    } else {
        db()->prepare('INSERT INTO goon_sessions (member_id, client_key, duration_seconds, edges, peak_melt, day_london, created_at, updated_at) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$memberId, $clientKey, $duration, $edges, $peakMelt, $day, $now, $now]);
    }
    return goon_summary($memberId);
}

function goon_delete_for_member(int $memberId): void {
    goon_stats_schema();
    db()->prepare('DELETE FROM goon_sessions WHERE member_id = ?')->execute([$memberId]);
}
