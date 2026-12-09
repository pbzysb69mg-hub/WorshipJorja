<?php
// Advent "I did it, tell Goddess Jorja" submissions. Stored in the site's MySQL DB (never web-readable).
declare(strict_types=1);
require_once __DIR__ . '/advent.php';

function advent_sub_schema(): void {
    static $done = false;
    if ($done) { return; }
    db()->exec("CREATE TABLE IF NOT EXISTS advent_submissions (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        day TINYINT UNSIGNED NOT NULL,
        name VARCHAR(60) NOT NULL,
        message VARCHAR(1000) NOT NULL,
        proof_url VARCHAR(500) NULL,
        ip_hash CHAR(64) NOT NULL,
        created_at DATETIME NOT NULL,
        KEY idx_day (day),
        KEY idx_created (created_at)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // Screenshot of the visitor's send: stored in the DB (LONGBLOB) so it is never web-reachable and survives redeploys that replace site files.
    $cols = db()->query("SHOW COLUMNS FROM advent_submissions")->fetchAll(PDO::FETCH_COLUMN);
    if (!in_array('shot_data', $cols, true)) { db()->exec("ALTER TABLE advent_submissions ADD COLUMN shot_data LONGBLOB NULL"); }
    if (!in_array('shot_mime', $cols, true)) { db()->exec("ALTER TABLE advent_submissions ADD COLUMN shot_mime VARCHAR(30) NULL"); }
    if (!in_array('shot_name', $cols, true)) { db()->exec("ALTER TABLE advent_submissions ADD COLUMN shot_name VARCHAR(60) NULL"); }
    $done = true;
}

const ADVENT_SHOT_MAX_BYTES = 8 * 1024 * 1024;

/**
 * Validates an uploaded screenshot ($_FILES entry). Returns [data, mime, randomName] or throws RuntimeException with a user-facing message.
 * Checks the real content (finfo + getimagesize), not the extension. Re-encodes with GD when available (drops metadata such as GPS).
 */
function advent_shot_read(array $f): array {
    $err = (int)($f['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) { throw new RuntimeException('That image is too big (max 8MB). Please choose a smaller one.'); }
    if ($err !== UPLOAD_ERR_OK) { throw new RuntimeException('The image did not upload properly. Please try again.'); }
    $tmp = (string)($f['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) { throw new RuntimeException('The image did not upload properly. Please try again.'); }
    if ((int)($f['size'] ?? 0) > ADVENT_SHOT_MAX_BYTES || filesize($tmp) > ADVENT_SHOT_MAX_BYTES) { throw new RuntimeException('That image is too big (max 8MB). Please choose a smaller one.'); }

    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp) ?: '';
    $info = @getimagesize($tmp);
    $ok = ['image/jpeg' => IMAGETYPE_JPEG, 'image/png' => IMAGETYPE_PNG, 'image/webp' => IMAGETYPE_WEBP, 'image/gif' => IMAGETYPE_GIF];
    if (!isset($ok[$mime]) || $info === false || (int)$info[2] !== $ok[$mime]) {
        throw new RuntimeException('That file isn\'t a supported image. Please use JPG, PNG, WEBP or GIF.');
    }
    if ($info[0] < 1 || $info[1] < 1 || $info[0] * $info[1] > 40000000) { throw new RuntimeException('That image is too large in pixels. Please use a smaller screenshot.'); }

    $data = (string)file_get_contents($tmp);
    if (extension_loaded('gd') && $mime !== 'image/gif') {
        $im = @imagecreatefromstring($data);
        if ($im !== false) {
            ob_start();
            if ($mime === 'image/png') { imagepng($im, null, 6); $out = 'image/png'; }
            elseif ($mime === 'image/webp' && function_exists('imagewebp')) { imagewebp($im, null, 85); $out = 'image/webp'; }
            else { imagejpeg($im, null, 88); $out = 'image/jpeg'; }
            $re = (string)ob_get_clean();
            imagedestroy($im);
            if ($re !== '') { $data = $re; $mime = $out; }
        }
    }
    $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'image/gif' => 'gif'][$mime];
    return [$data, $mime, bin2hex(random_bytes(12)) . '.' . $ext];
}

const ADVENT_SUB_PER_HOUR = 5;
const ADVENT_SUB_SITE_PER_HOUR = 200;

/** Strip control chars and tags. */
function advent_sub_clean(string $s): string {
    $s = str_replace(["\r\n", "\r"], "\n", $s);
    $s = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]+/u', '', $s) ?? '';
    return trim(strip_tags($s));
}

/** Returns null when $url is acceptable, else an error message. Only http(s) links. */
function advent_sub_url_problem(string $url): ?string {
    if ($url === '') { return null; }
    if (mb_strlen($url, 'UTF-8') > 500) { return 'That link is too long.'; }
    if (!preg_match('#^https?://[^\s<>"\']+$#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false) {
        return 'Please enter a full link starting with https:// (or leave it blank).';
    }
    $host = parse_url($url, PHP_URL_HOST);
    if (!is_string($host) || $host === '' || strpos($host, '.') === false) { return 'That link doesn\'t look right.'; }
    return null;
}

/** Counts per day: day => count (only days with submissions). */
function advent_sub_counts(): array {
    advent_sub_schema();
    $out = [];
    foreach (db()->query('SELECT day, COUNT(*) AS n FROM advent_submissions GROUP BY day ORDER BY day')->fetchAll() as $r) { $out[(int)$r['day']] = (int)$r['n']; }
    return $out;
}
