<?php
// Admin: Advent "I did it, tell Goddess Jorja" submissions. Shares the login session with the other owner pages.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';
require __DIR__ . '/../private/advent_submissions.php';
require_once __DIR__ . '/../private/freebie_downloads.php';

$admin = admin_boot(false);

$notice = $error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (!admin_csrf_ok()) {
        $error = 'Session expired, please try again.';
    } else {
        $id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
        if ($id !== false && $id !== null && $id > 0) {
            try {
                advent_sub_schema();
                $st = db()->prepare('DELETE FROM advent_submissions WHERE id = ?');
                $st->execute([$id]);
                $notice = $st->rowCount() ? 'Submission deleted.' : 'That submission was already gone.';
            } catch (Throwable $ex) {
                error_log('admin advent delete error: ' . $ex->getMessage());
                $error = 'Could not delete that right now.';
            }
        }
    }
}

$filter = filter_var($_GET['day'] ?? null, FILTER_VALIDATE_INT);
if ($filter === false || $filter === null || $filter < ADVENT_FIRST || $filter > ADVENT_LAST) { $filter = 0; }
$rows = []; $counts = []; $total = 0; $dbErr = '';
try {
    advent_sub_schema();
    $counts = advent_sub_counts();
    $total = array_sum($counts);
    if ($filter) {
        $st = db()->prepare('SELECT id, day, name, message, proof_url, shot_name, shot_mime, created_at FROM advent_submissions WHERE day = ? ORDER BY created_at DESC, id DESC LIMIT 1000');
        $st->execute([$filter]);
    } else {
        $st = db()->query('SELECT id, day, name, message, proof_url, shot_name, shot_mime, created_at FROM advent_submissions ORDER BY created_at DESC, id DESC LIMIT 1000');
    }
    $rows = $st->fetchAll();
} catch (Throwable $ex) {
    error_log('admin advent error: ' . $ex->getMessage());
    $dbErr = 'Could not load the submissions right now.';
}
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<title>Advent submissions • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6">
<style>
 .adm { max-width: 1000px; margin: 0 auto; padding: 2rem 1.2rem 4rem; } .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 1rem; }
 .adm .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; } .adm .err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; } .adm .ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
 .stats { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 1.2rem; } .stat { flex: 1 1 140px; background: var(--glass); border: 1px solid var(--glass-border); border-radius: 16px; padding: 14px; text-align: center; } .stat b { display: block; font-size: 1.8rem; font-family: 'Space Grotesk', sans-serif; color: var(--pink); }
 .tbl { overflow-x: auto; } .tbl table { width: 100%; border-collapse: collapse; font-size: 0.9rem; } .tbl th, .tbl td { text-align: left; padding: 10px 8px; border-bottom: 1px solid rgba(255,105,180,0.18); vertical-align: top; word-break: break-word; } .tbl th { color: #ff9ed2; }
 .tbl form { display: inline; } .mini { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 6px 12px; cursor: pointer; font-size: 0.8rem; } .mini.del { border-color: #ff3c5a; color: #ff8aa0; } .dim { color: #999; }
 .nav2 { margin-bottom: 1rem; } .nav2 a { color: #ff9ed2; margin-right: 1rem; }
 .days { display: flex; flex-wrap: wrap; gap: 6px; margin: 0 0 1.2rem; } .days a { color: #fff; text-decoration: none; border: 1px solid rgba(255,105,180,.45); border-radius: 9999px; padding: 6px 11px; font-size: .85rem; background: rgba(255,105,180,.08); } .days a.on { background: #ff00aa; border-color: #ff00aa; font-weight: 700; } .days a.zero { opacity: .5; }
 .sub-msg { white-space: pre-wrap; min-width: 220px; } .day-pill { display: inline-block; background: rgba(255,0,170,.25); border-radius: 9999px; padding: 2px 10px; font-weight: 700; white-space: nowrap; }
 td a { color: #ff9ed2; }
</style></head><body><main class="adm">
<h1>Advent submissions 🎄</h1>
<div class="nav2"><a href="index.php">Owner home</a> <a href="subscribers.php">Subscribers</a> <a href="members.php">Members</a> <a href="unlocks.php">Video sales</a> <a href="confessions.php">Confessions</a> <a href="kneeling-wall.php">Kneeling Wall<?= kneeling_nav_badge() ?></a> <a href="downloads.php">Downloads</a> <a href="advent.php"><strong>Advent</strong></a> <a href="applications.php">Applications</a> <a href="stats.php">Stats</a> <?php if (($admin['via'] ?? '') === 'owner'): ?><a href="../account.php">Back to site</a><?php else: ?><a href="subscribers.php?logout=1">Log out</a><?php endif; ?></div>
<?php if ($dbErr): ?><div class="msg err"><?= e($dbErr) ?></div><?php endif; ?>
<?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="msg ok"><?= e($notice) ?></div><?php endif; ?>
<div class="stats">
  <div class="stat"><b><?= (int)$total ?></b>Total submissions</div>
  <div class="stat"><b><?= count($counts) ?></b>Days with submissions</div>
</div>
<nav class="days" aria-label="Filter by day">
  <a href="advent.php" class="<?= $filter ? '' : 'on' ?>">All (<?= (int)$total ?>)</a>
<?php for ($d = ADVENT_FIRST; $d <= ADVENT_LAST; $d++): $n = $counts[$d] ?? 0; ?>
  <a href="advent.php?day=<?= $d ?>" class="<?= $filter === $d ? 'on' : ($n ? '' : 'zero') ?>">Day <?= $d ?> (<?= $n ?>)</a>
<?php endfor; ?>
</nav>
<div class="tbl"><table><thead><tr><th>When (UK time)</th><th>Day</th><th>Name / handle</th><th>Message</th><th>Screenshot</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $proof = (string)($r['proof_url'] ?? ''); $proofOk = $proof !== '' && preg_match('#^https?://#i', $proof) && advent_sub_url_problem($proof) === null; $hasShot = !empty($r['shot_name']); ?>
<tr>
 <td style="white-space:nowrap"><?= e(dl_london_time((string)$r['created_at'])) ?></td>
 <td><span class="day-pill">Day <?= (int)$r['day'] ?></span></td>
 <td><?= e((string)$r['name']) ?></td>
 <td class="sub-msg"><?= e((string)$r['message']) ?></td>
 <td><?php if ($hasShot): ?><a href="advent-shot.php?id=<?= (int)$r['id'] ?>" target="_blank" rel="noopener"><img class="shot-thumb" src="advent-shot.php?id=<?= (int)$r['id'] ?>&amp;thumb=1" alt="Screenshot from <?= e((string)$r['name']) ?>" loading="lazy"></a><?php elseif ($proofOk): ?><a href="<?= e($proof) ?>" target="_blank" rel="noopener nofollow">Open proof ↗</a><?php elseif ($proof !== ''): ?><span class="dim">invalid link</span><?php else: ?><span class="dim">—</span><?php endif; ?></td>
 <td><form method="post" onsubmit="return confirm('Delete this submission?');"><input type="hidden" name="csrf" value="<?= e((string)$admin['csrf']) ?>"><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><button class="mini del" type="submit">Delete</button></form></td>
</tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="6" class="dim">No submissions<?= $filter ? ' for Day ' . $filter : '' ?> yet.</td></tr><?php endif; ?>
</tbody></table></div>
<p class="dim" style="margin-top:1.2rem">Messages visitors send from the Advent Tasks page ("I did it, tell Goddess Jorja"). Newest first. Submissions are private to you; nothing is emailed.</p>
</main></body></html>
