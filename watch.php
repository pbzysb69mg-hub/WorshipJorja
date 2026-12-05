<?php
// Player page for one unlock. The video itself is served by api/stream.php, which re-checks access.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

$token = (string)($_GET['t'] ?? '');
$ownerId = (string)($_GET['id'] ?? '');
$unlock = null;
$video = null;
$src = '';
$libHref = 'my-videos.php';
try {
    $unlock = unlock_by_token($token);
    if ($unlock) {
        $video = video_find((string)$unlock['video_id']);
        if ($video) {
            $src = 'api/stream.php?t=' . rawurlencode($token);
            $libHref = 'my-videos.php?k=' . rawurlencode((string)$unlock['lib_token']);
        }
    } elseif ($ownerId !== '' && is_owner()) {
        $video = video_find($ownerId);
        if ($video) {
            $src = 'api/stream.php?id=' . rawurlencode($ownerId);
        }
    }
} catch (Throwable $ex) { error_log('watch error: ' . $ex->getMessage()); }
page_head($video ? (string)$video['title'] : 'Video');
if (!$video || $src === ''): ?>
    <h1>Link not valid</h1>
    <div class="store-card"><p>This access link isn't valid or has expired. If you've paid and something went wrong, email <a href="mailto:jorjahill45@gmail.com" style="color:#ff9ed2">jorjahill45@gmail.com</a> and we'll sort it.</p></div>
<?php else: ?>
    <h1><?= e((string)$video['title']) ?></h1>
    <p class="store-sub">Unlocked 💖</p>
    <video class="player" controls playsinline preload="metadata" controlsList="nodownload" disablePictureInPicture
           src="<?= e($src) ?>"></video>
    <p class="st-fine">Please keep your link private. It's for you only. <a href="<?= e($libHref) ?>">All my unlocked videos</a></p>
<?php endif;
page_foot();
