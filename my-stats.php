<?php
// Member goon stats and badges.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

$m = member_current();
if (!$m) { header('Location: login.php?next=stats'); exit; }
$stats = goon_summary((int)$m['id']);
page_head('My stats', 'wide');
?>
    <h1>My goon stats</h1>
    <?= push_optin_html('default') ?>
    <p class="store-sub">Saved from the Goon Chamber, just for you 💖</p>
    <div class="stats-grid">
        <div class="stat-tile"><b><?= (int)$stats['sessions'] ?></b><span>Sessions</span></div>
        <div class="stat-tile"><b><?= (int)$stats['edges'] ?></b><span>Total edges</span></div>
        <div class="stat-tile"><b><?= e($stats['time']) ?></b><span>Total goon time</span></div>
        <div class="stat-tile"><b><?= e($stats['best_time']) ?></b><span>Best session</span></div>
        <div class="stat-tile"><b><?= (int)$stats['best_melt'] ?>%</b><span>Highest brain melt</span></div>
        <div class="stat-tile"><b><?= (int)$stats['streak'] ?></b><span>Daily streak</span></div>
    </div>
    <p class="st-fine" style="text-align:center;margin:0.4rem 0 1.4rem;">Streaks count consecutive days with a saved session, in UK time (Europe/London).</p>

    <h2 class="badge-heading">Badges <?= (int)$stats['earned'] ?>/<?= (int)$stats['badge_total'] ?></h2>
    <div class="badge-grid">
        <?php foreach ($stats['badges'] as $b): ?>
        <div class="badge-card<?= $b['earned'] ? ' earned' : ' locked' ?>">
            <div class="badge-seal"><?= $b['earned'] ? '✦' : '✧' ?></div>
            <div class="badge-title"><?= e($b['title']) ?></div>
            <div class="badge-how"><?= $b['earned'] ? 'Earned' : e($b['how']) ?></div>
        </div>
        <?php endforeach; ?>
    </div>
    <p class="st-fine" style="text-align:center;"><a href="index.html#goon">Back to the Goon Chamber</a> · <a href="account.php">My account</a> · <a href="freebies.php">Freebies</a></p>
<?php page_foot();
