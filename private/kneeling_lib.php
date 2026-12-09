<?php
// The Kneeling Wall: members upload kneeling pics, the owner approves them, anyone can look at approved ones.
// Images are re-encoded (EXIF/GPS gone) and stored in MySQL, so they are never web-reachable and survive redeploys.
declare(strict_types=1);
require_once __DIR__ . '/lib.php';
require_once __DIR__ . '/confessions_lib.php';

const KNEEL_PER_DAY = 3;
const KNEEL_MAX_BYTES = 10 * 1024 * 1024;
const KNEEL_CAPTION_MAX = 100;
const KNEEL_FULL_PX = 1600;
const KNEEL_THUMB_PX = 480;
const KNEEL_MAX_PENDING = 9;

function kneeling_schema(): void {
    static $done = false;
    if ($done) { return; }
    $done = true;
    $pdo = db();
    $pdo->exec("CREATE TABLE IF NOT EXISTS kneeling_wall (
        id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
        member_id INT UNSIGNED NOT NULL,
        file CHAR(32) NOT NULL,
        thumb CHAR(32) NOT NULL,
        caption VARCHAR(100) NOT NULL DEFAULT '',
        status ENUM('pending','approved') NOT NULL DEFAULT 'pending',
        thumb_w SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        thumb_h SMALLINT UNSIGNED NOT NULL DEFAULT 0,
        created_at DATETIME NOT NULL,
        reviewed_at DATETIME NULL,
        UNIQUE KEY uq_file (file),
        UNIQUE KEY uq_thumb (thumb),
        KEY idx_status_created (status, created_at),
        KEY idx_member (member_id)
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
    // The image bytes live apart from the listing rows so the wall query never drags blobs around.
    $pdo->exec("CREATE TABLE IF NOT EXISTS kneeling_wall_data (
        id INT UNSIGNED NOT NULL PRIMARY KEY,
        img MEDIUMBLOB NOT NULL,
        thumb MEDIUMBLOB NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
}

function kneeling_pending_count(): int {
    try {
        kneeling_schema();
        return (int)db()->query("SELECT COUNT(*) FROM kneeling_wall WHERE status = 'pending'")->fetchColumn();
    } catch (Throwable $ex) {
        return 0;
    }
}
function kneeling_nav_badge(): string {
    $n = kneeling_pending_count();
    return $n > 0 ? ' <span style="background:#ff00aa;color:#fff;border-radius:9999px;padding:1px 8px;font-size:0.75rem;font-weight:700">' . $n . '</span>' : '';
}

function kneeling_delete(int $id): void {
    $pdo = db();
    $pdo->prepare('DELETE FROM kneeling_wall_data WHERE id = ?')->execute([$id]);
    $pdo->prepare('DELETE FROM kneeling_wall WHERE id = ?')->execute([$id]);
}
function kneeling_delete_for_member(int $memberId): void {
    kneeling_schema();
    $st = db()->prepare('SELECT id FROM kneeling_wall WHERE member_id = ?');
    $st->execute([$memberId]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $id) { kneeling_delete((int)$id); }
}

/** Caption: plain text, no links/contact details, max 100 chars. Returns [caption, error]. */
function kneeling_caption(string $raw): array {
    $c = trim(strip_tags($raw));
    $c = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', $c) ?? '');
    if (mb_strlen($c, 'UTF-8') > KNEEL_CAPTION_MAX) { return ['', 'Please keep the caption to 100 characters.']; }
    if ($c !== '' && ($b = confession_blocked($c)) !== null) { return ['', $b]; }
    return [$c, ''];
}

/** Sniff the real type from the file's bytes (never trust the filename or the browser's type). */
function kneeling_sniff(string $path): ?string {
    $h = (string)@file_get_contents($path, false, null, 0, 32);
    if (strncmp($h, "\xFF\xD8\xFF", 3) === 0) { return 'jpeg'; }
    if (strncmp($h, "\x89PNG\r\n\x1A\n", 8) === 0) { return 'png'; }
    if (strlen($h) >= 12 && substr($h, 0, 4) === 'RIFF' && substr($h, 8, 4) === 'WEBP') { return 'webp'; }
    if (strlen($h) >= 12 && substr($h, 4, 4) === 'ftyp' && in_array(substr($h, 8, 4), ['heic', 'heix', 'hevc', 'hevx', 'heim', 'heis', 'mif1', 'msf1'], true)) { return 'heic'; }
    return null;
}

/**
 * Decode, rotate upright, flatten, resize and re-encode as clean JPEGs (full + thumbnail). Nothing from the
 * original file (EXIF, GPS, ICC, comments, maker notes) is carried over.
 * @return array{full:string,thumb:string,tw:int,th:int}
 * @throws RuntimeException with a message that is safe to show the member.
 */
function kneeling_process(string $path): array {
    $size = (int)@filesize($path);
    if ($size <= 0) { throw new RuntimeException('That file looks empty. Please pick another photo.'); }
    if ($size > KNEEL_MAX_BYTES) { throw new RuntimeException('That photo is too big. Max 10MB please.'); }
    $type = kneeling_sniff($path);
    if ($type === null) { throw new RuntimeException('Only JPG, PNG, WEBP or HEIC photos please.'); }
    if (class_exists('Imagick')) { return kneeling_process_imagick($path, $type); }
    return kneeling_process_gd($path, $type);
}

function kneeling_process_imagick(string $path, string $type): array {
    try {
        $probe = new Imagick();
        $probe->pingImage($path);
        $w = $probe->getImageWidth(); $h = $probe->getImageHeight();
        $probe->clear();
        if ($w < 1 || $h < 1 || $w > 12000 || $h > 12000 || $w * $h > 60000000) { throw new RuntimeException('That photo is too large in pixels. Please resize it a bit.'); }
        $im = new Imagick();
        $im->readImage($path . '[0]');
        switch ($im->getImageOrientation()) {   // upright it before the orientation tag is dropped
            case Imagick::ORIENTATION_BOTTOMRIGHT: $im->rotateImage('black', 180); break;
            case Imagick::ORIENTATION_RIGHTTOP: $im->rotateImage('black', 90); break;
            case Imagick::ORIENTATION_LEFTBOTTOM: $im->rotateImage('black', 270); break;
            case Imagick::ORIENTATION_TOPRIGHT: $im->flopImage(); break;
            case Imagick::ORIENTATION_BOTTOMLEFT: $im->flipImage(); break;
        }
        $im->setImageOrientation(Imagick::ORIENTATION_TOPLEFT);
        try { $im->transformImageColorspace(Imagick::COLORSPACE_SRGB); } catch (Throwable $e) { /* already sRGB-ish */ }
        if ($im->getImageAlphaChannel()) {
            $im->setImageBackgroundColor('black');
            $im->setImageAlphaChannel(Imagick::ALPHACHANNEL_REMOVE);
            $im->mergeImageLayers(Imagick::LAYERMETHOD_FLATTEN);
        }
        $enc = static function (Imagick $src, int $max): array {
            $c = clone $src;
            if (max($c->getImageWidth(), $c->getImageHeight()) > $max) { $c->resizeImage($max, $max, Imagick::FILTER_LANCZOS, 1, true); }
            $c->stripImage();
            $c->setImageFormat('jpeg');
            $c->setImageCompression(Imagick::COMPRESSION_JPEG);
            $c->setImageCompressionQuality($max > 600 ? 82 : 78);
            $c->setInterlaceScheme(Imagick::INTERLACE_NO);
            $out = [$c->getImageBlob(), $c->getImageWidth(), $c->getImageHeight()];
            $c->clear();
            return $out;
        };
        [$full] = $enc($im, KNEEL_FULL_PX);
        [$thumb, $tw, $th] = $enc($im, KNEEL_THUMB_PX);
        $im->clear();
        return ['full' => $full, 'thumb' => $thumb, 'tw' => $tw, 'th' => $th];
    } catch (RuntimeException $e) {
        throw $e;
    } catch (Throwable $e) {
        error_log('kneeling imagick error: ' . $e->getMessage());
        throw new RuntimeException("Couldn't read that photo. Try a normal JPG or PNG.");
    }
}

function kneeling_process_gd(string $path, string $type): array {
    if ($type === 'heic') { throw new RuntimeException('HEIC photos aren’t supported right now. Please send a JPG or PNG.'); }
    $info = @getimagesize($path);
    if (!$info || $info[0] < 1 || $info[1] < 1) { throw new RuntimeException("Couldn't read that photo. Try a normal JPG or PNG."); }
    if ($info[0] > 12000 || $info[1] > 12000 || $info[0] * $info[1] > 40000000) { throw new RuntimeException('That photo is too large in pixels. Please resize it a bit.'); }
    $src = match ($type) { 'jpeg' => @imagecreatefromjpeg($path), 'png' => @imagecreatefrompng($path), 'webp' => @imagecreatefromwebp($path), default => false };
    if (!$src) { throw new RuntimeException("Couldn't read that photo. Try a normal JPG or PNG."); }
    if ($type === 'jpeg' && function_exists('exif_read_data')) {
        $ex = @exif_read_data($path);
        $o = (int)($ex['Orientation'] ?? 1);
        $rot = [3 => 180, 6 => -90, 8 => 90][$o] ?? 0;
        if ($rot !== 0) { $r = imagerotate($src, $rot, 0); if ($r) { $src = $r; } }
        if ($o === 2 || $o === 4 || $o === 5 || $o === 7) { imageflip($src, $o === 4 ? IMG_FLIP_VERTICAL : IMG_FLIP_HORIZONTAL); }
    }
    $enc = static function ($src, int $max, int $q): array {
        $w = imagesx($src); $h = imagesy($src);
        $scale = min(1.0, $max / max($w, $h));
        $nw = max(1, (int)round($w * $scale)); $nh = max(1, (int)round($h * $scale));
        $dst = imagecreatetruecolor($nw, $nh);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 0, 0, 0));   // transparency flattens onto black
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $nw, $nh, $w, $h);
        ob_start();
        imagejpeg($dst, null, $q);
        $bytes = (string)ob_get_clean();
        imagedestroy($dst);
        return [$bytes, $nw, $nh];
    };
    [$full] = $enc($src, KNEEL_FULL_PX, 82);
    [$thumb, $tw, $th] = $enc($src, KNEEL_THUMB_PX, 78);
    imagedestroy($src);
    return ['full' => $full, 'thumb' => $thumb, 'tw' => $tw, 'th' => $th];
}

function kneeling_store(int $memberId, array $p, string $caption): int {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO kneeling_wall (member_id, file, thumb, caption, status, thumb_w, thumb_h, created_at) VALUES (?,?,?,?,?,?,?,?)')
            ->execute([$memberId, bin2hex(random_bytes(16)), bin2hex(random_bytes(16)), $caption, 'pending', $p['tw'], $p['th'], now_utc()]);
        $id = (int)$pdo->lastInsertId();
        $st = $pdo->prepare('INSERT INTO kneeling_wall_data (id, img, thumb) VALUES (?,?,?)');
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

/** Send one stored image (full or thumb) and exit. Callers have already decided the viewer may see it. */
function kneeling_send_image(int $id, bool $thumb, string $cache): never {
    $st = db()->prepare('SELECT ' . ($thumb ? 'thumb' : 'img') . ' FROM kneeling_wall_data WHERE id = ?');
    $st->execute([$id]);
    $bytes = $st->fetchColumn();
    if ($bytes === false || $bytes === null || $bytes === '') {
        http_response_code(404); header('Content-Type: text/plain; charset=utf-8'); header('Cache-Control: no-store'); echo 'Not found.'; exit;
    }
    $bytes = (string)$bytes;
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . strlen($bytes));
    header('Cache-Control: ' . $cache);
    header('X-Content-Type-Options: nosniff');
    header('X-Robots-Tag: noindex, nofollow, noimageindex');
    header('Referrer-Policy: no-referrer');
    header('Content-Disposition: inline; filename="kneeling.jpg"');
    echo $bytes;
    exit;
}
