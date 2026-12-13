<?php
// Admin: member accounts (count + emails). Shares the login session with subscribers.php.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';

$admin = admin_boot(false);
$pdo = db();
$notice = $error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!admin_csrf_ok()) {
        $error = 'Session expired, please try again.';
    } elseif (($_POST['action'] ?? '') === 'delete') {
        $id = (int)($_POST['id'] ?? 0);
        $st = $pdo->prepare('SELECT email FROM members WHERE id = ?');
        $st->execute([$id]);
        $email = strtolower((string)$st->fetchColumn());
        if ($email === OWNER_EMAIL) {
            $error = 'The owner account cannot be deleted.';
        } else {
            goon_delete_for_member($id);
            confessions_delete_for_member($id);
            kneeling_delete_for_member($id);
            tribute_delete_for_member($id);
            $pdo->prepare('DELETE FROM members WHERE id = ?')->execute([$id]);
            $notice = 'Account deleted.';
        }
    }
}
$tot = (int)$pdo->query('SELECT COUNT(*) FROM members')->fetchColumn();
$week = (int)$pdo->query('SELECT COUNT(*) FROM members WHERE created_at > (UTC_TIMESTAMP() - INTERVAL 7 DAY)')->fetchColumn();
$mk = (int)$pdo->query('SELECT COUNT(*) FROM members WHERE marketing_consent_at IS NOT NULL')->fetchColumn();
$rows = $pdo->query('SELECT id, email, display_name, role, created_at, last_login_at, marketing_consent_at FROM members ORDER BY id DESC LIMIT 1000')->fetchAll();
$csrf = e((string)$_SESSION['csrf']);
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<title>Members • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6">
<style>
 .adm { max-width: 1000px; margin: 0 auto; padding: 2rem 1.2rem 4rem; } .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 1rem; }
 .adm .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; } .adm .err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; } .adm .ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
 .stats { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 1.2rem; } .stat { flex: 1 1 140px; background: var(--glass); border: 1px solid var(--glass-border); border-radius: 16px; padding: 14px; text-align: center; } .stat b { display: block; font-size: 1.8rem; font-family: 'Space Grotesk', sans-serif; color: var(--pink); }
 .tbl { overflow-x: auto; } .tbl table { width: 100%; border-collapse: collapse; font-size: 0.9rem; } .tbl th, .tbl td { text-align: left; padding: 10px 8px; border-bottom: 1px solid rgba(255,105,180,0.18); vertical-align: middle; word-break: break-word; } .tbl th { color: #ff9ed2; }
 .tbl form { display: inline; } .mini { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 6px 12px; cursor: pointer; font-size: 0.8rem; } .mini.del { border-color: #ff3c5a; color: #ff8aa0; } .dim { color: #999; }
 .nav2 { margin-bottom: 1rem; } .nav2 a { color: #ff9ed2; margin-right: 1rem; }
</style></head><body><main class="adm">
<h1>Members 🎁</h1>
<div class="nav2"><a href="index.php">Owner home</a> <a href="subscribers.php">Subscribers</a> <a href="members.php"><strong>Members</strong></a> <a href="unlocks.php">Video sales</a> <a href="confessions.php">Confessions</a> <a href="kneeling-wall.php">Kneeling Wall<?= kneeling_nav_badge() ?></a> <a href="downloads.php">Downloads</a> <a href="advent.php">Advent</a> <a href="applications.php">Applications</a> <a href="stats.php">Stats</a> <?php if (($admin['via'] ?? '') === 'owner'): ?><a href="../account.php">Back to site</a><?php else: ?><a href="subscribers.php?logout=1">Log out</a><?php endif; ?></div>
<?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="msg ok"><?= e($notice) ?></div><?php endif; ?>
<div class="stats">
  <div class="stat"><b><?= $tot ?></b>members</div>
  <div class="stat"><b><?= $week ?></b>joined in last 7 days</div>
  <div class="stat"><b><?= $mk ?></b>ticked marketing</div>
</div>
<p class="dim" style="margin-bottom:1rem;">Only email people for marketing if they're “subscribed” on the Subscribers page. Having an account is not marketing consent. Emails here aren't verified.</p>
<div class="tbl"><table><thead><tr><th>Email</th><th>Name</th><th>Role</th><th>Joined (UTC)</th><th>Last login (UTC)</th><th>Marketing?</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><?= e($r['email']) ?></td><td><?= e($r['display_name']) ?></td><td><?= e((string)($r['role'] ?? 'member')) ?></td><td><?= e($r['created_at']) ?></td><td><?= e((string)$r['last_login_at']) ?></td><td><?= $r['marketing_consent_at'] ? 'yes' : '<span class="dim">no</span>' ?></td>
<td><?php if (strtolower((string)$r['email']) !== OWNER_EMAIL): ?><form method="post" onsubmit="return confirm('Delete this member account for good?');"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="delete"><button class="mini del" type="submit">Delete</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="7" class="dim">No members yet.</td></tr><?php endif; ?>
</tbody></table></div>
</main></body></html>
