<?php
// Admin: freebie download counts (total + per freebie). Shares the login session with the other owner pages.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';
require __DIR__ . '/../private/freebie_downloads.php';

$admin = admin_boot(false);

$notice = $error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'reset') {
    if (!admin_csrf_ok()) {
        $error = 'Session expired, please try again.';
    } else {
        try {
            freebie_downloads_schema();
            db()->exec('DELETE FROM freebie_downloads');
            $notice = 'Download counts reset to zero.';
        } catch (Throwable $ex) {
            error_log('admin downloads reset error: ' . $ex->getMessage());
            $error = 'Could not reset the counts right now.';
        }
    }
}
$tot = ['total' => 0, 'members' => 0, 'last' => null, 'week' => 0];
$byItem = [];
$dbErr = '';
try {
    $tot = freebie_download_totals();
    $byItem = freebie_download_by_item();
} catch (Throwable $ex) {
    error_log('admin downloads error: ' . $ex->getMessage());
    $dbErr = 'Could not load the download counts right now.';
}

// Rows = every freebie in the manifest (with a file), in manifest order, plus any counted ids no longer in the manifest.
$rows = [];
$seen = [];
foreach (freebies_manifest() as $sec) {
    foreach ($sec['items'] as $it) {
        if (empty($it['file'])) { continue; }
        $id = (string)$it['id'];
        $seen[$id] = true;
        $c = $byItem[$id] ?? ['downloads' => 0, 'members' => 0, 'last' => null];
        $rows[] = ['title' => (string)$it['title'], 'section' => (string)$sec['title'], 'gone' => false] + $c;
    }
}
foreach ($byItem as $id => $c) {
    if (!isset($seen[$id])) { $rows[] = ['title' => $id, 'section' => 'Removed from Freebies', 'gone' => true] + $c; }
}
$top = 0;
foreach ($rows as $r) { $top = max($top, $r['downloads']); }
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<title>Downloads • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6">
<style>
 .adm { max-width: 1000px; margin: 0 auto; padding: 2rem 1.2rem 4rem; } .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 1rem; }
 .adm .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; } .adm .err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; } .adm .ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
 .stats { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 1.2rem; } .stat { flex: 1 1 140px; background: var(--glass); border: 1px solid var(--glass-border); border-radius: 16px; padding: 14px; text-align: center; } .stat b { display: block; font-size: 1.8rem; font-family: 'Space Grotesk', sans-serif; color: var(--pink); }
 .tbl { overflow-x: auto; } .tbl table { width: 100%; border-collapse: collapse; font-size: 0.9rem; } .tbl th, .tbl td { text-align: left; padding: 10px 8px; border-bottom: 1px solid rgba(255,105,180,0.18); vertical-align: middle; word-break: break-word; } .tbl th { color: #ff9ed2; }
 .tbl form { display: inline; } .mini { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 6px 12px; cursor: pointer; font-size: 0.8rem; } .mini.del { border-color: #ff3c5a; color: #ff8aa0; } .dim { color: #999; }
 .nav2 { margin-bottom: 1rem; } .nav2 a { color: #ff9ed2; margin-right: 1rem; }
 .bar { background: rgba(255,0,170,0.55); height: 8px; border-radius: 9999px; min-width: 0; }
</style></head><body><main class="adm">
<h1>Downloads ⬇</h1>
<div class="nav2"><a href="index.php">Owner home</a> <a href="subscribers.php">Subscribers</a> <a href="members.php">Members</a> <a href="unlocks.php">Video sales</a> <a href="confessions.php">Confessions</a> <a href="kneeling-wall.php">Kneeling Wall<?= kneeling_nav_badge() ?></a> <a href="downloads.php"><strong>Downloads</strong></a> <a href="advent.php">Advent</a> <a href="applications.php">Applications</a> <a href="stats.php">Stats</a> <?php if (($admin['via'] ?? '') === 'owner'): ?><a href="../account.php">Back to site</a><?php else: ?><a href="subscribers.php?logout=1">Log out</a><?php endif; ?></div>
<?php if ($dbErr): ?><div class="msg err"><?= e($dbErr) ?></div><?php endif; ?>
<?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="msg ok"><?= e($notice) ?></div><?php endif; ?>
<div class="stats">
  <div class="stat"><b><?= $tot['total'] ?></b>Total downloads</div>
  <div class="stat"><b><?= $tot['members'] ?></b>Different members</div>
  <div class="stat"><b><?= $tot['week'] ?></b>Last 7 days</div>
  <div class="stat"><b style="font-size:1.05rem;line-height:1.9"><?= e(dl_london_time($tot['last'])) ?></b>Last download (UK time)</div>
</div>
<div class="tbl"><table><thead><tr><th>Freebie</th><th>Section</th><th>Downloads</th><th>Different members</th><th>Last downloaded (UK time)</th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr>
 <td><?= e($r['title']) ?></td><td class="dim"><?= e($r['section']) ?></td>
 <td><?= $r['downloads'] ?><?php if ($top > 0 && $r['downloads'] > 0): ?><div class="bar" style="width:<?= (int)round(100 * $r['downloads'] / $top) ?>%"></div><?php endif; ?></td>
 <td><?= $r['members'] ?></td><td><?= e(dl_london_time($r['last'])) ?></td>
</tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="5" class="dim">No freebies yet.</td></tr><?php endif; ?>
</tbody></table></div>
<p class="dim" style="margin-top:1.2rem">Counts every download a logged-in member makes from the Freebies page (preview pictures are not counted). Counting started on 7 Dec 2026; earlier downloads were not recorded.</p>
<form method="post" onsubmit="return confirm('Reset all download counts to zero?');" style="margin-top:0.6rem"><input type="hidden" name="csrf" value="<?= e((string)$admin['csrf']) ?>"><input type="hidden" name="action" value="reset"><button class="mini del" type="submit">Reset counts to zero</button></form>
</main></body></html>
