<?php
// Advent Tasks 🎄 public, free to play. Doors unlock at 00:00 Europe/London; task text is only released by api/advent.php.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';
require __DIR__ . '/private/advent.php';

$now = time();
$days = range(ADVENT_FIRST, ADVENT_LAST);
$openCount = 0;
$next = null;
foreach ($days as $d) {
    if (advent_is_open($d, $now)) { $openCount++; }
    elseif ($next === null) { $next = $d; }
}
$fonts = '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
       . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bagel+Fat+One&amp;family=Fredoka:wght@500;600;700&amp;display=swap">'
       . '<link rel="stylesheet" href="css/advent.css?v=2">';
page_head('Advent Tasks 🎄', 'wide advent-main', $fonts);
?>
    <header class="adv-hero">
        <p class="adv-kicker">✦ Free to play ✦ Goddess Jorja's</p>
        <h1 class="adv-title">Advent<br>Tasks <span aria-hidden="true">🎄</span></h1>
        <p class="adv-sub">Open a door, do the task, tell your Goddess. A new door unlocks at midnight (UK time) until Christmas Day. 💖</p>
        <p class="adv-status" id="advStatus" aria-live="polite" data-next="<?= $next !== null ? advent_unlock_ts($next) : '' ?>" data-next-day="<?= $next ?? '' ?>">
            <?php if ($next === null): ?>Every door is open. Merry Christmas! 🎁<?php else: ?>Day <?= $next ?> opens <?= e(advent_unlock_label($next)) ?><?php endif; ?>
        </p>
    </header>

    <ol class="adv-grid" id="advGrid">
<?php foreach ($days as $d):
    $open = advent_is_open($d, $now);
    $big = $d >= 24;
    $img = $d === 25 ? "images/advent/day25.webp" : "images/advent/day{$d}-t.webp";
    $label = $open ? "Day $d, open" : 'Day ' . $d . ', locked, opens ' . advent_unlock_label($d); ?>
        <li class="adv-cell<?= $d === 25 ? ' wide' : '' ?>">
            <button type="button" class="door <?= $open ? 'is-unlocked' : 'is-locked' ?><?= $big ? ' big' : '' ?>" data-day="<?= $d ?>" data-unlock="<?= advent_unlock_ts($d) ?>" data-label="<?= e(advent_unlock_label($d)) ?>" aria-label="<?= e($label) ?>"<?= $open ? '' : ' aria-disabled="true"' ?>>
                <span class="door-pic"><img src="<?= e($img) ?>" alt="" width="420" height="525" loading="<?= $d < 16 ? 'eager' : 'lazy' ?>" decoding="async"></span>
                <span class="door-face" aria-hidden="true">
                    <span class="door-num"><?= $d ?></span>
                    <span class="door-tag"><?= $open ? ($big ? '👑 BIG ONE' : 'TAP ME') : '🔒 ' . e(advent_unlock_label($d)) ?></span>
                </span>
                <span class="door-done" aria-hidden="true">✓</span>
            </button>
        </li>
<?php endforeach; ?>
    </ol>

    <p class="adv-how">Every task has a tribute element, and every door has a <strong>Tribute on Throne</strong> button. Playing is free, how much you spend is up to you (and only ever what you can comfortably afford). 🎀</p>
    <p class="adv-fine">18+ only. All tasks are optional fantasy play; stop anytime.</p>

    <div class="adv-modal" id="advModal" hidden>
        <canvas class="adv-snow" id="advSnow" aria-hidden="true"></canvas>
        <div class="adv-card" role="dialog" aria-modal="true" aria-labelledby="advTitle" tabindex="-1">
            <button type="button" class="adv-close" id="advClose" aria-label="Close">✕</button>
            <div class="adv-card-img"><img id="advImg" alt="Jorja, your Advent Goddess" width="960" height="540"></div>
            <div class="adv-card-body">
                <p class="adv-day" id="advDay"></p>
                <h2 id="advTitle"></h2>
                <p class="adv-task" id="advTask"></p>
                <p class="adv-amount" id="advAmount"></p>
                <a class="adv-btn gold" id="advThrone" href="<?= e(ADVENT_THRONE) ?>" target="_blank" rel="noopener">💖 TRIBUTE ON THRONE</a>
                <a class="adv-btn ghost" id="advDid" href="#" target="_blank" rel="noopener">✨ I did it, tell Goddess</a>
                <a class="adv-save" id="advSave" href="#" download>📱 Save this pic for your lock screen</a>
            </div>
        </div>
    </div>
    <p class="adv-sr" id="advLive" role="status" aria-live="polite"></p>
    <script src="js/advent.js?v=2" defer></script>
<?php page_foot();
