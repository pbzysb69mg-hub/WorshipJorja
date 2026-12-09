<?php
// Slave / sub applications. Stored in the site's MySQL DB (never web-readable). Nothing is emailed.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';

/** The fetish list Ellie covers, in her order. Keys are stored in the DB (JSON), labels are shown. */
function app_fetishes(): array {
    return [
        'findom' => 'Findom',
        'feet' => 'Feet',
        'femdom' => 'Femdom (in general)',
        'hypno' => 'Hypno',
        'cbt' => 'CBT',
        'chastity' => 'Chastity',
        'tpe' => 'TPE (Total Power Exchange)',
        'pegging' => 'Pegging',
        'homewrecking' => 'Homewrecking',
        'bnwo' => 'BNWO',
        'nylon' => 'Nylon',
        'body_worship' => 'Body Worship',
        'watersports_scat' => 'Watersports/Scat',
        'temperature_play' => 'Temperature Play',
        'sissy_sub' => 'Sissy Sub',
        'praise_kink' => 'Praise Kink',
        'sploshing' => 'Sploshing',
        'robot_ai' => 'Robot/AI Fetish',
        'trichophilia' => 'Trichophilia (Hair Fetish)',
        'cuck' => 'Cuck',
        'macrophilia' => 'Macrophilia (Giantess)',
        'objectification' => 'Objectification',
        'breeding' => 'Breeding Kink',
        'exhibitionism' => 'Exhibitionism',
        'device_monitoring' => 'Device Monitoring',
    ];
}

function app_experience(): array {
    return ['new' => 'Brand new, never served', 'some' => 'A little experience', 'experienced' => 'Experienced sub / findom slave', 'lifestyle' => 'Lifestyle, 24/7 mindset'];
}

function app_budgets(): array {
    return ['under_50' => 'Under £50 a month', '50_150' => '£50 to £150 a month', '150_500' => '£150 to £500 a month', '500_plus' => '£500+ a month', 'unsure' => 'Not sure yet (I will be honest with you)'];
}

/** Which device controls a sub would accept. Opt-in only. */
function app_monitor_options(): array {
    return [
        'screen_time' => 'Screen time limits',
        'app_blocking' => 'App blocking',
        'location' => 'Location sharing',
        'purchase_approval' => 'Spending / app-purchase approval',
    ];
}

function app_statuses(): array { return ['new' => 'New', 'accepted' => 'Accepted', 'rejected' => 'Rejected']; }

const APP_PER_HOUR = 3;
const APP_SITE_PER_HOUR = 60;

function app_schema(): void {
    static $done = false;
    if ($done) { return; }
    db()->exec("CREATE TABLE IF NOT EXISTS sub_applications (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        name VARCHAR(60) NOT NULL,
        contact VARCHAR(100) NOT NULL,
        country VARCHAR(80) NOT NULL,
        experience VARCHAR(20) NOT NULL,
        budget VARCHAR(20) NOT NULL,
        why_serve VARCHAR(2000) NOT NULL,
        fetishes TEXT NOT NULL,
        other_interests VARCHAR(1500) NULL,
        hard_limits VARCHAR(1500) NULL,
        safeword VARCHAR(40) NULL,
        monitoring_opt_in TINYINT(1) NOT NULL DEFAULT 0,
        monitoring_options TEXT NULL,
        device_type VARCHAR(20) NULL,
        tributed TINYINT(1) NOT NULL DEFAULT 0,
        status VARCHAR(12) NOT NULL DEFAULT 'new',
        ip_hash CHAR(64) NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_status (status, created_at),
        KEY idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    $done = true;
}

/** Strip control chars and tags; keeps line breaks. */
function app_clean(string $s): string {
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $s) ?? '';
    return trim(strip_tags($s));
}

/** Decode a stored JSON list of keys back to labels (unknown keys are dropped). */
function app_labels(?string $json, array $map): array {
    $keys = json_decode((string)$json, true);
    if (!is_array($keys)) { return []; }
    $out = [];
    foreach ($keys as $k) { if (is_string($k) && isset($map[$k])) { $out[] = $map[$k]; } }
    return $out;
}
