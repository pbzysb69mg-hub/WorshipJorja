<?php
// Admin: site traffic + apply funnel. Shares the login session with the other owner pages.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';
require __DIR__ . '/../private/tracking.php';
require __DIR__ . '/../private/applications.php';
require __DIR__ . '/../private/advent_submissions.php';

$admin = admin_boot(false);

$today = track_london_day();
$d7 = track_london_day(time() - 6 * 86400);
$periods = ['Today' => [$today, $today], 'Last 7 days' => [$d7, $today], 'All time' => ['2000-01-01', $today]];
$data = []; $err = ''; $topPages = $topRefs = $daily = []; $first = null; $clickLabels = [];
try {
    track_schema(); app_schema(); advent_sub_schema();
    foreach ($periods as $name => [$a, $b]) {
        $r = track_range($a, $b);
        $r['apps'] = track_count_created('sub_applications', $a, $b);
        $r['advent_subs'] = track_count_created('advent_submissions', $a, $b);
        $r['conv'] = $r['apply_uniq'] > 0 ? round(100 * $r['apps'] / $r['apply_uniq'], 1) : null;
        $r['apply_clicks'] = (int)(($r['clicks']['apply_button'] ?? 0) + ($r['clicks']['apply_nav'] ?? 0) + ($r['clicks']['apply_link'] ?? 0));
        $data[$name] = $r;
    }
    $st = db()->prepare("SELECT path, COUNT(*) AS n, COUNT(DISTINCT vid) AS u FROM site_hits WHERE kind='view' AND day = ? GROUP BY path ORDER BY n DESC, path LIMIT 10");
    $st->execute([$today]); $topPages = $st->fetchAll();
    $st = db()->prepare("SELECT CASE WHEN ref = '' THEN '(direct / none)' ELSE ref END AS r, COUNT(*) AS n FROM site_hits WHERE kind='view' AND day = ? GROUP BY r ORDER BY n DESC, r LIMIT 10");
    $st->execute([$today]); $topRefs = $st->fetchAll();
    $st = db()->prepare("SELECT day, COUNT(*) AS n FROM site_hits WHERE kind='view' AND day BETWEEN ? AND ? GROUP BY day");
    $st->execute([$d7, $today]);
    $by = []; foreach ($st->fetchAll() as $r) { $by[(string)$r['day']] = (int)$r['n']; }
    for ($i = 6; $i >= 0; $i--) { $dd = track_london_day(time() - $i * 86400); $daily[] = [$dd, $by[$dd] ?? 0]; }
    $first = db()->query("SELECT MIN(created_at) FROM site_hits")->fetchColumn() ?: null;
    $st = db()->prepare("SELECT label, COUNT(*) AS n FROM site_hits WHERE kind='click' AND day = ? GROUP BY label ORDER BY n DESC");
    $st->execute([$today]); $clickLabels = $st->fetchAll();
} catch (Throwable $ex) {
    error_log('admin stats error: ' . $ex->getMessage());
    $err = 'Could not load the stats right now.';
}
$num = static fn($v): string => $v === null ? '—' : (is_float($v) ? rtrim(rtrim(number_format($v, 1), '0'), '.') . '%' : number_format((int)$v));
$rows = [
    ['Page views', 'views', false], ['Unique visitors', 'uniq', false],
    ['Apply page views', 'apply_views', false], ['Unique apply visitors', 'apply_uniq', false],
    ['Apply link clicks', 'apply_clicks', false],
    ['Applications submitted', 'apps', true], ['Apply conversion', 'conv', true],
    ['Advent page views', 'advent_views', false], ['Advent submissions', 'advent_subs', true],
];
$maxDaily = max(1, ...array_map(static fn($d) => $d[1], $daily ?: [['', 0]]));
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<title>Stats • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6">
<style>
 .adm { max-width: 1000px; margin: 0 auto; padding: 2rem 1rem 4rem; } .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 1rem; }
 .adm .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; }
 .nav2 { margin-bottom: 1rem; } .nav2 a { color: #ff9ed2; margin-right: 1rem; display: inline-block; }
 .big { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 12px; margin-bottom: 1.2rem; }
 @media (min-width: 700px) { .big { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
 .tile { background: var(--glass); border: 1px solid var(--glass-border); border-radius: 16px; padding: 14px; text-align: center; }
 .tile b { display: block; font-size: 2rem; font-family: 'Space Grotesk', sans-serif; color: var(--pink); line-height: 1.1; } .tile span { font-size: .85rem; color: #ccc; }
 .panel { background: var(--glass); border: 1px solid var(--glass-border); border-radius: 16px; padding: 14px 14px 10px; margin-bottom: 1.2rem; }
 .panel h2 { font-family: 'Space Grotesk', sans-serif; font-size: 1.1rem; margin: 0 0 .6rem; }
 table.st { width: 100%; border-collapse: collapse; font-size: .92rem; } .st th, .st td { padding: 9px 6px; text-align: right; border-bottom: 1px solid rgba(255,255,255,.08); } .st th:first-child, .st td:first-child { text-align: left; }
 .st th { color: #ff9ed2; font-size: .75rem; text-transform: uppercase; letter-spacing: .05em; } .st td.k { overflow-wrap: anywhere; } .st tr.hl td { color: #ffd0ea; font-weight: 700; }
 .two { display: grid; grid-template-columns: 1fr; gap: 0 14px; } @media (min-width: 800px) { .two { grid-template-columns: 1fr 1fr; } }
 .bars { display: flex; align-items: flex-end; gap: 6px; height: 110px; margin: .3rem 0 .2rem; } .bar { flex: 1; display: flex; flex-direction: column; justify-content: flex-end; align-items: center; height: 100%; min-width: 0; }
 .bar i { display: block; width: 100%; border-radius: 6px 6px 0 0; background: linear-gradient(180deg, #ff6fd0, #ff1493); min-height: 2px; } .bar small { font-size: .65rem; color: #aaa; margin-top: 3px; } .bar em { font-style: normal; font-size: .72rem; color: #fff; }
 .dim { color: #999; font-size: .85rem; line-height: 1.5; } .dim a { color: #ff9ed2; }
 .mini { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 6px 12px; cursor: pointer; font-size: 0.8rem; margin-top: .4rem; }
</style></head><body><main class="adm">
<h1>Stats 📊</h1>
<div class="nav2"><a href="index.php">Owner home</a> <a href="subscribers.php">Subscribers</a> <a href="members.php">Members</a> <a href="unlocks.php">Video sales</a> <a href="confessions.php">Confessions</a> <a href="kneeling-wall.php">Kneeling Wall<?= kneeling_nav_badge() ?></a> <a href="downloads.php">Downloads</a> <a href="advent.php">Advent</a> <a href="applications.php">Applications</a> <a href="stats.php"><strong>Stats</strong></a> <?php if (($admin['via'] ?? '') === 'owner'): ?><a href="../account.php">Back to site</a><?php else: ?><a href="subscribers.php?logout=1">Log out</a><?php endif; ?></div>
<?php if ($err): ?><div class="msg"><?= e($err) ?></div><?php endif; ?>
<?php if ($data): $t = $data['Today']; ?>
<div class="big">
  <div class="tile"><b><?= e($num($t['views'])) ?></b><span>Page views today</span></div>
  <div class="tile"><b><?= e($num($t['uniq'])) ?></b><span>Visitors today</span></div>
  <div class="tile"><b><?= e($num($t['apply_views'])) ?></b><span>Apply page views today</span></div>
  <div class="tile"><b><?= e($num($t['apps'])) ?></b><span>Applications today</span></div>
</div>
<section class="panel"><h2>Overview (UK time)</h2>
<table class="st"><thead><tr><th></th><?php foreach ($data as $name => $_): ?><th><?= e($name) ?></th><?php endforeach; ?></tr></thead><tbody>
<?php foreach ($rows as [$label, $key, $hl]): ?>
<tr<?= $hl ? ' class="hl"' : '' ?>><td><?= e($label) ?></td><?php foreach ($data as $r): ?><td><?= e($num($r[$key])) ?></td><?php endforeach; ?></tr>
<?php endforeach; ?>
</tbody></table>
<p class="dim">Visitors are counted per day (a visitor who comes on 3 days counts 3 times in the 7-day and all-time columns). Conversion = applications ÷ unique apply visitors. Applications and Advent submissions are counted from the database, so they cover all time. Page views and visitors only start from the first tracked visit<?= $first ? ' (' . e(dl_london_time_s((string)$first)) . ' UK time)' : ', which has not happened yet' ?>.</p></section>
<section class="panel"><h2>Page views, last 7 days</h2>
<div class="bars"><?php foreach ($daily as [$dd, $n]): ?><div class="bar"><em><?= (int)$n ?></em><i style="height:<?= (int)round(80 * $n / $maxDaily) ?>%"></i><small><?= e((new DateTimeImmutable($dd))->format('D j')) ?></small></div><?php endforeach; ?></div></section>
<div class="two">
<section class="panel"><h2>Top pages today</h2>
<?php if ($topPages): ?><table class="st"><thead><tr><th>Page</th><th>Views</th><th>Visitors</th></tr></thead><tbody>
<?php foreach ($topPages as $r): ?><tr><td class="k"><?= e((string)$r['path']) ?></td><td><?= (int)$r['n'] ?></td><td><?= (int)$r['u'] ?></td></tr><?php endforeach; ?></tbody></table>
<?php else: ?><p class="dim">No views counted yet today.</p><?php endif; ?></section>
<section class="panel"><h2>Top referrers today</h2>
<?php if ($topRefs): ?><table class="st"><thead><tr><th>Where from</th><th>Views</th></tr></thead><tbody>
<?php foreach ($topRefs as $r): ?><tr><td class="k"><?= e((string)$r['r']) ?></td><td><?= (int)$r['n'] ?></td></tr><?php endforeach; ?></tbody></table>
<?php else: ?><p class="dim">No views counted yet today.</p><?php endif; ?></section>
</div>
<?php if ($clickLabels): ?><section class="panel"><h2>Apply link clicks today</h2><table class="st"><tbody>
<?php $names = ['apply_button' => 'Homepage "APPLY TO SERVE" button', 'apply_nav' => 'APPLY 👑 nav link', 'apply_link' => 'Other apply links']; foreach ($clickLabels as $r): ?><tr><td><?= e($names[(string)$r['label']] ?? (string)$r['label']) ?></td><td><?= (int)$r['n'] ?></td></tr><?php endforeach; ?></tbody></table></section><?php endif; ?>
<?php endif; ?>
<section class="panel"><h2>Hostinger stats (before tracking)</h2>
<p class="dim">Hostinger's own website analytics (visitors and page views for this week) are only shown inside hPanel. Hostinger doesn't offer them through its API, and this hosting plan doesn't keep raw access logs that the site can read, so they can't be pulled onto this page. To see them: log in to <a href="https://hpanel.hostinger.com/" target="_blank" rel="noopener">hPanel</a> &rarr; Websites &rarr; your site &rarr; Dashboard &rarr; Analytics. The numbers above start counting from the first tracked visit.</p></section>
<section class="panel"><h2>Your own visits</h2>
<p class="dim">Counting uses no cookies and no IP addresses: just a random id your browser keeps, mixed with the date so it can't be linked across days. Bots, admin pages and browsers with Do Not Track are skipped.</p>
<button type="button" class="mini" id="trkToggle">…</button></section>
<script>
(function(){var b=document.getElementById('trkToggle');function r(){var off=false;try{off=localStorage.getItem('wj_notrack')==='1'}catch(e){}b.textContent=off?'Not counting my visits on this device (tap to count again)':'Counting my visits on this device (tap to stop)';}
b.addEventListener('click',function(){try{if(localStorage.getItem('wj_notrack')==='1')localStorage.removeItem('wj_notrack');else localStorage.setItem('wj_notrack','1');}catch(e){}r();});r();})();
</script>
</main></body></html>
