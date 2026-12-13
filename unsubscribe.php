<?php
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');

$token = (string)($_REQUEST['t'] ?? '');
$state = 'confirm'; // confirm | done | invalid
$name = '';
try {
    if (!preg_match('/^[a-f0-9]{32}$/', $token)) {
        $state = 'invalid';
    } else {
        $st = db()->prepare('SELECT id, name, unsubscribed_at FROM subscribers WHERE token = ?');
        $st->execute([$token]);
        $row = $st->fetch();
        if (!$row) {
            $state = 'invalid';
        } elseif ($row['unsubscribed_at'] !== null) {
            $state = 'done';
        } elseif (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
            // Only a deliberate button press unsubscribes, so email link-scanners can't do it by accident.
            db()->prepare('UPDATE subscribers SET unsubscribed_at = ? WHERE id = ?')->execute([now_utc(), $row['id']]);
            $state = 'done';
        }
    }
} catch (Throwable $ex) {
    error_log('unsubscribe error: ' . $ex->getMessage());
    $state = 'invalid';
}
?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="robots" content="noindex, nofollow">
    <meta name="rating" content="adult">
    <title>Unsubscribe • WORSHIP JORJA</title>
    <link rel="stylesheet" href="css/shared.css?v=7">
    <link rel="manifest" href="/manifest.webmanifest"><meta name="theme-color" content="#ff2f92"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black"><meta name="apple-mobile-web-app-title" content="WorshipJorja"><link rel="apple-touch-icon" href="/images/app/apple-touch-icon.png">
</head>
<body>
    <nav class="navbar">
        <div class="nav-container">
            <a href="index.html" class="logo"><span class="logo-text">WORSHIP JORJA</span></a>
            <div class="nav-links"><a href="index.html" class="nav-link">HOME</a></div>
        </div>
    </nav>
    <main class="legal-main">
        <h1>Mailing list</h1>
        <div class="contact-box">
        <?php if ($state === 'confirm'): ?>
            <p>Want to stop getting emails from Worship Jorja?</p>
            <form method="post" action="unsubscribe.php">
                <input type="hidden" name="t" value="<?= e($token) ?>">
                <button type="submit" class="btn btn-pink">Yes, unsubscribe me</button>
            </form>
        <?php elseif ($state === 'done'): ?>
            <p><strong>You're unsubscribed.</strong> You won't get any more emails from the list. You can sign up again any time on the <a href="index.html#gallery">members section</a>.</p>
        <?php else: ?>
            <p>This unsubscribe link isn't valid. You can email <a href="mailto:jorjahill45@gmail.com">jorjahill45@gmail.com</a> and we'll remove you.</p>
        <?php endif; ?>
        </div>
    </main>
    <footer class="site-footer">
        <div class="footer-inner">
            <nav class="footer-links" aria-label="Legal">
                <a href="terms.html">Terms</a>
                <a href="privacy.html">Privacy</a>
                <a href="refund.html">Refunds</a>
                <a href="contact.html">Contact</a>
            </nav>
            <p class="footer-2257">18+ only. All people depicted were 18 or over at the time of creation.</p>
        </div>
    </footer>
<script src="js/snow.js?v=1" defer></script><script src="js/track.js?v=1" defer></script>
<script src="/js/pwa.js?v=1" defer></script>
</body>
</html>
