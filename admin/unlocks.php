<?php
// Admin: video purchases / unlocks. Shares the login session with subscribers.php.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';

$admin = admin_boot(false);

$pdo = db();
$notice = $error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!hash_equals((string)$_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        $error = 'Session expired, please try again.';
    } else {
        $id = (int)($_POST['id'] ?? 0);
        switch ($_POST['action'] ?? '') {
            case 'revoke':  $pdo->prepare('UPDATE unlocks SET revoked_at = ? WHERE id = ? AND revoked_at IS NULL')->execute([now_utc(), $id]); $notice = 'Access revoked.'; break;
            case 'restore': $pdo->prepare('UPDATE unlocks SET revoked_at = NULL WHERE id = ?')->execute([$id]); $notice = 'Access restored.'; break;
            case 'delete':  $pdo->prepare('DELETE FROM unlocks WHERE id = ?')->execute([$id]); $notice = 'Deleted.'; break;
        }
    }
}
$rows = $pdo->query('SELECT * FROM unlocks ORDER BY id DESC LIMIT 500')->fetchAll();
$tot = (int)$pdo->query("SELECT COUNT(*) FROM unlocks WHERE source <> 'test' AND revoked_at IS NULL")->fetchColumn();
$sum = (float)$pdo->query("SELECT COALESCE(SUM(amount_gbp),0) FROM unlocks WHERE source <> 'test' AND revoked_at IS NULL")->fetchColumn();
$csrf = e((string)$_SESSION['csrf']);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<title>Video sales • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6">
<style>
 .adm { max-width: 1100px; margin: 0 auto; padding: 2rem 1.2rem 4rem; } .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 1rem; }
 .adm .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; } .adm .err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; } .adm .ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
 .tbl { overflow-x: auto; } .tbl table { width: 100%; border-collapse: collapse; font-size: 0.9rem; } .tbl th, .tbl td { text-align: left; padding: 10px 8px; border-bottom: 1px solid rgba(255,105,180,0.18); vertical-align: middle; word-break: break-word; } .tbl th { color: #ff9ed2; }
 .tbl form { display: inline; } .mini { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 6px 12px; cursor: pointer; font-size: 0.8rem; } .mini.del { border-color: #ff3c5a; color: #ff8aa0; } .dim { color: #999; }
 .nav2 { margin-bottom: 1rem; } .nav2 a { color: #ff9ed2; margin-right: 1rem; }
</style></head><body><main class="adm">
<h1>Video sales 🎬</h1>
<div class="nav2"><a href="index.php">Owner home</a> <a href="subscribers.php">Subscribers</a> <a href="members.php">Members</a> <a href="unlocks.php"><strong>Video sales</strong></a> <a href="confessions.php">Confessions</a> <a href="kneeling-wall.php">Kneeling Wall<?= kneeling_nav_badge() ?></a> <a href="downloads.php">Downloads</a> <a href="advent.php">Advent</a> <a href="applications.php">Applications</a> <a href="stats.php">Stats</a> <?php if (($admin['via'] ?? '') === 'owner'): ?><a href="../account.php">Back to site</a><?php else: ?><a href="subscribers.php?logout=1">Log out</a><?php endif; ?></div>
<?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="msg ok"><?= e($notice) ?></div><?php endif; ?>
<p>Mode: <strong><?= e(pay_mode()) ?></strong> &middot; Real sales: <strong><?= $tot ?></strong> (<?= e(price_label($sum)) ?>). Test unlocks are not counted.</p>
<div class="tbl"><table><thead><tr><th>When (UTC)</th><th>Email</th><th>Video</th><th>Source</th><th>Ref</th><th>Status</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): $v = video_find((string)$r['video_id']); ?>
<tr>
 <td><?= e((string)$r['created_at']) ?></td><td><?= e((string)$r['email']) ?></td><td><?= e($v ? (string)$v['title'] : (string)$r['video_id']) ?></td>
 <td><?= e((string)$r['source']) ?></td><td class="dim"><?= e((string)($r['txn_id'] ?? '')) ?></td>
 <td><?= $r['revoked_at'] === null ? 'active' : 'revoked' ?></td>
 <td>
  <a class="mini" href="<?= e(access_url((string)$r['token'])) ?>" target="_blank" rel="noopener">Open link</a>
  <?php if ($r['revoked_at'] === null): ?>
  <form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="revoke"><button class="mini" type="submit">Revoke</button></form>
  <?php else: ?>
  <form method="post"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="restore"><button class="mini" type="submit">Restore</button></form>
  <?php endif; ?>
  <form method="post" onsubmit="return confirm('Delete this record for good?');"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="delete"><button class="mini del" type="submit">Delete</button></form>
 </td>
</tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="dim">No unlocks yet.</td></tr><?php endif; ?>
</tbody></table></div>
</main></body></html>
