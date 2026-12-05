<?php
// Shared page chrome for the PHP pages (store pages + member accounts + freebies).
declare(strict_types=1);
require_once __DIR__ . '/members.php';

function page_head(string $title, string $mainClass = ''): void {
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    $m = member_current();   // starts the session (if there is one) before any output
    $nav = '<a href="index.html#goongallery" class="nav-link nav-hide-sm">GOON GALLERY</a>';
    if ($m) {
        $nav .= '<a href="freebies.php" class="nav-link">FREEBIES</a>';
        if (is_owner($m)) {
            $nav .= '<a href="admin/" class="nav-link">OWNER</a>';
        }
        $nav .= '<a href="account.php" class="nav-link">MY ACCOUNT</a>'
              . '<form method="post" action="logout.php" class="nav-logout">' . csrf_field() . '<button type="submit" class="nav-link">LOG OUT</button></form>';
    } else {
        $nav .= '<a href="freebies.php" class="nav-link">🔒 FREEBIES</a><a href="login.php" class="nav-link">LOG IN</a>';
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow">'
       . '<title>' . e($title) . ' • WORSHIP JORJA</title>'
       . '<link rel="stylesheet" href="css/shared.css"><link rel="stylesheet" href="css/store.css?v=3"></head><body>'
       . '<nav class="navbar"><div class="nav-container"><a href="index.html" class="logo"><img src="images/profile.jpg" alt="Jorja"><span class="logo-text">WORSHIP JORJA</span></a>'
       . '<div class="nav-links">' . $nav . '</div></div></nav><main class="store-main' . ($mainClass !== '' ? ' ' . e($mainClass) : '') . '">';
}

function page_foot(): void {
    echo '</main><footer class="site-footer"><div class="footer-inner"><nav class="footer-links" aria-label="Legal">'
       . '<a href="terms.html">Terms</a><a href="privacy.html">Privacy</a><a href="refund.html">Refunds</a><a href="contact.html">Contact</a></nav>'
       . '<p class="footer-2257">18+ only. All people depicted were 18 or over at the time of creation.</p></div></footer>'
       . '<script src="js/age-gate.js"></script></body></html>';
}
