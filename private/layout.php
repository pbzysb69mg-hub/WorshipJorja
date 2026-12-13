<?php
// Shared page chrome for the PHP pages (store pages + member accounts + freebies).
declare(strict_types=1);
require_once __DIR__ . '/members.php';

const SEO_SITE = 'https://worshipjorja.co.uk';
const SEO_OG_IMAGE = 'https://worshipjorja.co.uk/images/hero-bg-pink.jpg';

/**
 * SEO tags for a page's <head>. $seo keys:
 *   path        canonical path, e.g. '/apply.php' ('' or '/' for the homepage)
 *   title       full <title> / og:title / twitter:title
 *   description meta description / og:description / twitter:description
 *   index       true = let search engines index it (default: noindex, as before)
 */
function seo_tags(array $seo): string {
    $h = static fn(string $v): string => htmlspecialchars($v, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    $out = '<meta name="rating" content="adult">';
    $out .= !empty($seo['index']) ? '' : '<meta name="robots" content="noindex, nofollow">';
    if (isset($seo['description'])) {
        $out .= '<meta name="description" content="' . $h($seo['description']) . '">';
    }
    if (isset($seo['path'])) {
        $url = SEO_SITE . ($seo['path'] === '/' ? '/' : $seo['path']);
        $out .= '<link rel="canonical" href="' . $h($url) . '">';
    }
    if (isset($seo['title'])) {
        $t = $h($seo['title']);
        $d = $h((string)($seo['description'] ?? ''));
        $u = $h(SEO_SITE . (($seo['path'] ?? '/') === '/' ? '/' : $seo['path']));
        $img = $h(SEO_OG_IMAGE);
        $out .= '<meta property="og:type" content="website"><meta property="og:site_name" content="Worship Jorja">'
              . '<meta property="og:title" content="' . $t . '"><meta property="og:description" content="' . $d . '">'
              . '<meta property="og:url" content="' . $u . '"><meta property="og:image" content="' . $img . '">'
              . '<meta property="og:image:width" content="1500"><meta property="og:image:height" content="2663">'
              . '<meta property="og:locale" content="en_GB">'
              . '<meta name="twitter:card" content="summary_large_image"><meta name="twitter:title" content="' . $t . '">'
              . '<meta name="twitter:description" content="' . $d . '"><meta name="twitter:image" content="' . $img . '">';
    }
    return $out;
}

function page_head(string $title, string $mainClass = '', string $extraHead = '', array $seo = []): void {
    header('Cache-Control: no-store');
    if (empty($seo['index'])) {
        header('X-Robots-Tag: noindex, nofollow');
    }
    header('Referrer-Policy: no-referrer');
    $m = member_current();   // starts the session (if there is one) before any output
    // Nav order (site-wide, matches homepage): APPLY, ADVENT, GOON GALLERY, GET LOCKED, then the rest.
    $nav = '<a href="apply.php" class="nav-link">APPLY 👑</a>'
         . '<a href="advent.php" class="nav-link">ADVENT 🎄</a>'
         . '<a href="sissy.php" class="nav-link">SISSY 🎀</a>'
         . '<a href="sub-id.php" class="nav-link">SUB ID 💳</a>'
         . '<a href="wheel.php" class="nav-link">WHEEL 🎡</a>'
         . '<a href="index.html#goongallery" class="nav-link nav-hide-sm">GOON GALLERY</a>'
         . '<a href="locked.html" class="nav-link">GET LOCKED</a>';
    if ($m) {
        $nav .= '<a href="freebies.php" class="nav-link">FREEBIES</a>';
        $nav .= '<a href="confessions.php" class="nav-link">CONFESSIONS</a>';
        $nav .= '<a href="kneeling-wall.php" class="nav-link">KNEELING WALL</a>';
        $nav .= '<a href="my-stats.php" class="nav-link">STATS</a>';
        if (is_owner($m)) {
            $nav .= '<a href="admin/" class="nav-link">OWNER</a>';
        }
        $vb = tribute_badge((int)$m['id']);
        $mu = is_owner($m) ? 0 : messages_unread_for_member((int)$m['id']);
        $nav .= '<a href="account.php" class="nav-link">MY ACCOUNT' . ($mu > 0 ? ' <span class="wj-vdot" title="' . $mu . ' new message' . ($mu === 1 ? '' : 's') . ' from Jorja">💌' . $mu . '</span>' : '') . ($vb ? ' <span class="wj-vdot" title="' . e($vb['label']) . ' (verified by Jorja)">' . e($vb['emoji']) . '</span>' : '') . '</a>'
              . '<form method="post" action="logout.php" class="nav-logout">' . csrf_field() . '<button type="submit" class="nav-link">LOG OUT</button></form>';
    } else {
        $nav .= '<a href="freebies.php" class="nav-link">🔒 FREEBIES</a>';
        $nav .= '<a href="confessions.php" class="nav-link">CONFESSIONS</a>';
        $nav .= '<a href="kneeling-wall.php" class="nav-link">KNEELING WALL</a>';
        $nav .= '<a href="login.php" class="nav-link">LOG IN</a>';
    }
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1.0">' . '<link rel="manifest" href="/manifest.webmanifest"><meta name="theme-color" content="#ff2f92"><meta name="apple-mobile-web-app-capable" content="yes"><meta name="mobile-web-app-capable" content="yes"><meta name="apple-mobile-web-app-status-bar-style" content="black"><meta name="apple-mobile-web-app-title" content="WorshipJorja"><link rel="apple-touch-icon" href="/images/app/apple-touch-icon.png">' . seo_tags($seo)
       . '<title>' . (isset($seo['title']) ? e((string)$seo['title']) : e($title) . ' • WORSHIP JORJA') . '</title>'
       . '<link rel="stylesheet" href="css/shared.css?v=7"><link rel="stylesheet" href="css/store.css?v=13">' . $extraHead . '</head><body>'
       . '<nav class="navbar"><div class="nav-container"><a href="index.html" class="logo"><span class="logo-text">WORSHIP JORJA</span></a>'
       . '<button type="button" class="store-hamburger" id="storeHamburger" aria-label="Menu">☰</button>'
       . '<div class="nav-links store-nav" id="storeNavLinks">' . $nav . '</div></div></nav><main class="store-main' . ($mainClass !== '' ? ' ' . e($mainClass) : '') . '">';
}

function page_foot(): void {
    echo '</main><footer class="site-footer"><div class="footer-inner"><nav class="footer-links" aria-label="Legal">'
       . '<a href="terms.html">Terms</a><a href="privacy.html">Privacy</a><a href="refund.html">Refunds</a><a href="contact.html">Contact</a><a href="app.php">Get the App 📲</a></nav>'
       . '<p class="footer-2257">18+ only. All people depicted were 18 or over at the time of creation.</p></div></footer>'
       . '<script src="js/age-gate.js?v=5"></script>'
       . '<script>document.getElementById("storeHamburger")&&document.getElementById("storeHamburger").addEventListener("click",function(){var n=document.getElementById("storeNavLinks");if(n)n.classList.toggle("show");});</script><script src="js/snow.js?v=1" defer></script><script src="js/track.js?v=1" defer></script><script src="/js/pwa.js?v=1" defer></script></body></html>';
}
