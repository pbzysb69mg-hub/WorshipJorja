<?php
// Admin: sub / slave applications. Shares the login session with the other owner pages.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';
require __DIR__ . '/../private/applications.php';
require_once __DIR__ . '/../private/freebie_downloads.php';

$admin = admin_boot(false);

$notice = $error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!admin_csrf_ok()) {
        $error = 'Session expired, please try again.';
    } else {
        $act = (string)($_POST['action'] ?? '');
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id !== false && $id !== null && $id > 0) {
            try {
                app_schema();
                if ($act === 'status') {
                    $s = (string)($_POST['status'] ?? '');
                    if (isset(app_statuses()[$s])) {
                        db()->prepare('UPDATE sub_applications SET status = ? WHERE id = ?')->execute([$s, $id]);
                        $notice = 'Marked as ' . strtolower(app_statuses()[$s]) . '.';
                    }
                } elseif ($act === 'delete') {
                    $st = db()->prepare('DELETE FROM sub_applications WHERE id = ?');
                    $st->execute([$id]);
                    $notice = $st->rowCount() ? 'Application deleted.' : 'That application was already gone.';
                }
            } catch (Throwable $ex) {
                error_log('admin applications error: ' . $ex->getMessage());
                $error = 'Could not do that right now.';
            }
        }
    }
}

$filter = (string)($_GET['status'] ?? '');
if (!isset(app_statuses()[$filter])) { $filter = ''; }
$rows = []; $counts = []; $total = 0; $dbErr = '';
try {
    app_schema();
    foreach (db()->query('SELECT status, COUNT(*) AS n FROM sub_applications GROUP BY status')->fetchAll() as $r) { $counts[(string)$r['status']] = (int)$r['n']; }
    $total = array_sum($counts);
    $sql = 'SELECT * FROM sub_applications' . ($filter ? ' WHERE status = ?' : '') . ' ORDER BY created_at DESC, id DESC LIMIT 500';
    $st = db()->prepare($sql);
    $st->execute($filter ? [$filter] : []);
    $rows = $st->fetchAll();
} catch (Throwable $ex) {
    error_log('admin applications load error: ' . $ex->getMessage());
    $dbErr = 'Could not load the applications right now.';
}
$fmap = app_fetishes(); $mmap = app_monitor_options(); $emap = app_experience(); $bmap = app_budgets();
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<title>Applications • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6">
<style>
 .adm { max-width: 1000px; margin: 0 auto; padding: 2rem 1.2rem 4rem; } .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 1rem; }
 .adm .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; } .adm .err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; } .adm .ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
 .stats { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 1.2rem; } .stat { flex: 1 1 120px; background: var(--glass); border: 1px solid var(--glass-border); border-radius: 16px; padding: 14px; text-align: center; } .stat b { display: block; font-size: 1.8rem; font-family: 'Space Grotesk', sans-serif; color: var(--pink); }
 .nav2 { margin-bottom: 1rem; } .nav2 a { color: #ff9ed2; margin-right: 1rem; }
 .days { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 1.2rem; } .days a { color: #fff; text-decoration: none; border: 1px solid rgba(255,105,180,.45); border-radius: 9999px; padding: 6px 11px; font-size: .85rem; background: rgba(255,105,180,.08); } .days a.on { background: #ff00aa; border-color: #ff00aa; font-weight: 700; }
 .app { background: var(--glass); border: 1px solid var(--glass-border); border-radius: 16px; padding: 14px 16px; margin-bottom: 14px; }
 .app-head { display: flex; flex-wrap: wrap; gap: 8px 14px; align-items: baseline; justify-content: space-between; margin-bottom: 8px; }
 .app-name { font-weight: 800; font-size: 1.1rem; } .dim { color: #999; font-size: .85rem; }
 .pill { display: inline-block; border-radius: 9999px; padding: 2px 10px; font-size: .78rem; font-weight: 700; margin: 0 6px 6px 0; background: rgba(255,0,170,.25); }
 .pill.mon { background: rgba(120,200,255,.22); } .pill.st-new { background: #ff00aa; } .pill.st-accepted { background: #1f9d55; } .pill.st-rejected { background: #7a2b3a; }
 .app h3 { font-size: .8rem; text-transform: uppercase; letter-spacing: .06em; color: #ff9ed2; margin: 10px 0 4px; }
 .app p.txt { white-space: pre-wrap; overflow-wrap: anywhere; color: #eee; font-size: .92rem; }
 .app-actions { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; } .app-actions form { display: inline; }
 .mini { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 6px 12px; cursor: pointer; font-size: 0.8rem; } .mini.go { border-color: #50dc8c; color: #8cf0b8; } .mini.del { border-color: #ff3c5a; color: #ff8aa0; }
</style></head><body><main class="adm">
<h1>Applications 👑</h1>
<div class="nav2"><a href="index.php">Owner home</a> <a href="subscribers.php">Subscribers</a> <a href="members.php">Members</a> <a href="unlocks.php">Video sales</a> <a href="confessions.php">Confessions</a> <a href="kneeling-wall.php">Kneeling Wall<?= kneeling_nav_badge() ?></a> <a href="downloads.php">Downloads</a> <a href="advent.php">Advent</a> <a href="applications.php"><strong>Applications</strong></a> <a href="stats.php">Stats</a> <?php if (($admin['via'] ?? '') === 'owner'): ?><a href="../account.php">Back to site</a><?php else: ?><a href="subscribers.php?logout=1">Log out</a><?php endif; ?></div>
<?php if ($dbErr): ?><div class="msg err"><?= e($dbErr) ?></div><?php endif; ?>
<?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="msg ok"><?= e($notice) ?></div><?php endif; ?>
<div class="stats">
  <div class="stat"><b><?= (int)$total ?></b>Total</div>
<?php foreach (app_statuses() as $k => $label): ?>
  <div class="stat"><b><?= (int)($counts[$k] ?? 0) ?></b><?= e($label) ?></div>
<?php endforeach; ?>
</div>
<nav class="days" aria-label="Filter by status">
  <a href="applications.php" class="<?= $filter ? '' : 'on' ?>">All (<?= (int)$total ?>)</a>
<?php foreach (app_statuses() as $k => $label): ?>
  <a href="applications.php?status=<?= e($k) ?>" class="<?= $filter === $k ? 'on' : '' ?>"><?= e($label) ?> (<?= (int)($counts[$k] ?? 0) ?>)</a>
<?php endforeach; ?>
</nav>
<?php foreach ($rows as $r): $fets = app_labels((string)$r['fetishes'], $fmap); $mons = app_labels((string)($r['monitoring_options'] ?? ''), $mmap); $st = (string)$r['status']; ?>
<article class="app" id="app-<?= (int)$r['id'] ?>">
  <div class="app-head">
    <span class="app-name"><?= e((string)$r['name']) ?> <span class="pill st-<?= e($st) ?>"><?= e(app_statuses()[$st] ?? $st) ?></span><?= !empty($r['tributed']) ? ' <span class="pill">💖 says they tributed</span>' : '' ?></span>
    <span class="dim"><?= e(dl_london_time((string)$r['created_at'])) ?> UK time</span>
  </div>
  <p class="dim">Handle: <?= e((string)$r['contact']) ?> · Location: <?= e((string)$r['country']) ?> · Experience: <?= e($emap[(string)$r['experience']] ?? (string)$r['experience']) ?> · Can tribute: <?= e($bmap[(string)$r['budget']] ?? (string)$r['budget']) ?></p>
  <h3>Why they want to serve</h3><p class="txt"><?= e((string)$r['why_serve']) ?></p>
  <h3>Fetishes</h3><p><?php foreach ($fets as $f): ?><span class="pill"><?= e($f) ?></span><?php endforeach; if (!$fets): ?><span class="dim">none ticked</span><?php endif; ?></p>
  <?php if (!empty($r['other_interests'])): ?><h3>Anything else they're into</h3><p class="txt"><?= e((string)$r['other_interests']) ?></p><?php endif; ?>
  <?php if (!empty($r['hard_limits'])): ?><h3>Hard limits</h3><p class="txt"><?= e((string)$r['hard_limits']) ?></p><?php endif; ?>
  <?php if (!empty($r['safeword'])): ?><h3>Safeword</h3><p class="txt"><?= e((string)$r['safeword']) ?></p><?php endif; ?>
  <h3>Device monitoring</h3>
  <p><?php if (!empty($r['monitoring_opt_in'])): ?><span class="pill mon">Opted in<?= !empty($r['device_type']) ? ' · ' . e((string)$r['device_type']) : '' ?></span><?php foreach ($mons as $m): ?><span class="pill mon"><?= e($m) ?></span><?php endforeach; else: ?><span class="dim">Not opted in</span><?php endif; ?></p>
  <div class="app-actions">
<?php foreach (app_statuses() as $k => $label): if ($k === $st) { continue; } ?>
    <form method="post"><input type="hidden" name="csrf" value="<?= e((string)$admin['csrf']) ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="status" value="<?= e($k) ?>"><button class="mini <?= $k === 'accepted' ? 'go' : ($k === 'rejected' ? 'del' : '') ?>" type="submit">Mark <?= e(strtolower($label)) ?></button></form>
<?php endforeach; ?>
    <form method="post" onsubmit="return confirm('Delete this application?');"><input type="hidden" name="csrf" value="<?= e((string)$admin['csrf']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="mini del" type="submit">Delete</button></form>
  </div>
</article>
<?php endforeach; if (!$rows): ?><p class="dim">No applications<?= $filter ? ' with that status' : '' ?> yet.</p><?php endif; ?>
<p class="dim" style="margin-top:1.2rem">Applications from the Apply page. Newest first. Private to you; nothing is emailed.</p>
</main></body></html>
