<?php
// Shared page chrome for the store pages (checkout, watch, my videos).
declare(strict_types=1);

function page_head(string $title): void {
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');
    header('Referrer-Policy: no-referrer');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8">'
       . '<meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow">'
       . '<title>' . e($title) . ' • WORSHIP JORJA</title>'
       . '<link rel="stylesheet" href="css/shared.css"><link rel="stylesheet" href="css/store.css"></head><body>'
       . '<nav class="navbar"><div class="nav-container"><a href="index.html" class="logo"><img src="images/profile.jpg" alt="Jorja"><span class="logo-text">WORSHIP JORJA</span></a>'
       . '<div class="nav-links"><a href="index.html#goongallery" class="nav-link">GOON GALLERY</a></div></div></nav><main class="store-main">';
}

function page_foot(): void {
    echo '</main><footer class="site-footer"><div class="footer-inner"><nav class="footer-links" aria-label="Legal">'
       . '<a href="terms.html">Terms</a><a href="privacy.html">Privacy</a><a href="refund.html">Refunds</a><a href="contact.html">Contact</a></nav>'
       . '<p class="footer-2257">18+ only. All people depicted were 18 or over at the time of creation.</p></div></footer>'
       . '<script src="js/age-gate.js"></script></body></html>';
}
