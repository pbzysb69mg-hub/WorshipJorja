<?php
// Admin: member accounts (count + emails). Shares the login session with subscribers.php.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';

$admin = admin_boot(false);
tribute_schema();
messages_schema();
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
            messages_delete_for_member($id);
            require_once __DIR__ . '/../private/control_lib.php';
            control_delete_for_member($id);
            $pdo->prepare('DELETE FROM members WHERE id = ?')->execute([$id]);
            $notice = 'Account deleted.';
        }
    }
}
$tot = (int)$pdo->query('SELECT COUNT(*) FROM members WHERE is_test = 0')->fetchColumn();
$week = (int)$pdo->query('SELECT COUNT(*) FROM members WHERE is_test = 0 AND created_at > (UTC_TIMESTAMP() - INTERVAL 7 DAY)')->fetchColumn();
$mk = (int)$pdo->query('SELECT COUNT(*) FROM members WHERE is_test = 0 AND marketing_consent_at IS NOT NULL')->fetchColumn();
$vbHolders = (int)$pdo->query('SELECT COUNT(*) FROM member_badges b JOIN members m ON m.id = b.member_id WHERE m.is_test = 0')->fetchColumn();
$pendMembers = (int)$pdo->query("SELECT COUNT(DISTINCT t.member_id) FROM tribute_proofs t JOIN members m ON m.id = t.member_id WHERE t.status = 'pending'")->fetchColumn();
$filter = (string)($_GET['f'] ?? 'all');
if (!in_array($filter, ['all', 'badges', 'pending'], true)) { $filter = 'all'; }
$where = $filter === 'badges' ? 'WHERE b.member_id IS NOT NULL AND m.is_test = 0' : ($filter === 'pending' ? 'WHERE pp.n > 0 AND m.is_test = 0' : 'WHERE m.is_test = 0');
$order = $filter === 'badges' ? 'b.granted_at DESC' : 'm.id DESC';
$rows = $pdo->query("SELECT m.id, m.email, m.display_name, m.role, m.created_at, m.last_login_at, m.marketing_consent_at, b.tier AS badge_tier, COALESCE(pp.n, 0) AS pend_n, COALESCE(um.n, 0) AS unread_msgs
    FROM members m
    LEFT JOIN member_badges b ON b.member_id = m.id
    LEFT JOIN (SELECT member_id, COUNT(*) AS n FROM tribute_proofs WHERE status = 'pending' GROUP BY member_id) pp ON pp.member_id = m.id
    LEFT JOIN (SELECT member_id, COUNT(*) AS n FROM member_messages WHERE sender_role = 'member' AND is_read_by_owner = 0 GROUP BY member_id) um ON um.member_id = m.id
    $where ORDER BY $order LIMIT 1000")->fetchAll();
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
 .tabs { display: flex; gap: 8px; flex-wrap: wrap; margin-bottom: 1rem; } .tabs a { border: 1px solid rgba(255,105,180,0.4); border-radius: 9999px; padding: 6px 14px; color: #ff9ed2; text-decoration: none; font-size: 0.88rem; } .tabs a.on { background: linear-gradient(135deg,#fff2b8,#ffd86b); color: #4a0030; border-color: #ffd86b; font-weight: 700; } .tabs a.alt { border-color: #ffd86b; color: #ffd86b; }
 .bdg { display: inline-block; border-radius: 9999px; padding: 2px 10px; font-size: 0.78rem; font-weight: 700; background: rgba(255,216,107,0.18); color: #ffd86b; white-space: nowrap; } .bdg.pend { background: rgba(255,158,210,0.16); color: #ff9ed2; }
 .nav2 { margin-bottom: 1rem; } .nav2 a { color: #ff9ed2; margin-right: 1rem; }
</style></head><body><main class="adm">
<h1>Members 🎁</h1>
<div class="nav2"><a href="index.php">Owner home</a> <a href="subscribers.php">Subscribers</a> <a href="members.php"><strong>Members</strong></a> <a href="messages.php">Messages<?= messages_nav_badge() ?></a> <a href="tribute-proofs.php">Tribute Proofs<?= tribute_nav_badge() ?></a> <a href="unlocks.php">Video sales</a> <a href="confessions.php">Confessions</a> <a href="kneeling-wall.php">Kneeling Wall<?= kneeling_nav_badge() ?></a> <a href="downloads.php">Downloads</a> <a href="advent.php">Advent</a> <a href="applications.php">Applications</a> <a href="stats.php">Stats</a> <?php if (($admin['via'] ?? '') === 'owner'): ?><a href="../account.php">Back to site</a><?php else: ?><a href="subscribers.php?logout=1">Log out</a><?php endif; ?></div>
<?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="msg ok"><?= e($notice) ?></div><?php endif; ?>
<div class="stats">
  <div class="stat"><b><?= $tot ?></b>members</div>
  <div class="stat"><b><?= $week ?></b>joined in last 7 days</div>
  <div class="stat"><b><?= $mk ?></b>ticked marketing</div>
  <div class="stat"><b><?= $vbHolders ?></b>verified badge holders 👑</div>
  <div class="stat"><b><?= $pendMembers ?></b>pending proofs ⏳</div>
</div>
<div class="tabs"><a href="members.php"<?= $filter === 'all' ? ' class="on"' : '' ?>>All members (<?= $tot ?>)</a><a href="members.php?f=badges"<?= $filter === 'badges' ? ' class="on"' : '' ?>>👑 Verified Badges (<?= $vbHolders ?>)</a><a href="members.php?f=pending"<?= $filter === 'pending' ? ' class="on"' : '' ?>>⏳ Pending Proof (<?= $pendMembers ?>)</a><a href="tribute-proofs.php" class="alt">Review proofs →</a></div>
<p class="dim" style="margin-bottom:1rem;">Only email people for marketing if they're “subscribed” on the Subscribers page. Having an account is not marketing consent. Emails here aren't verified.</p>
<div class="tbl"><table><thead><tr><th>Email</th><th>Name</th><th>Badge</th><th>Role</th><th>Joined (UTC)</th><th>Last login (UTC)</th><th>Marketing?</th><th>Msgs</th><th></th></tr></thead><tbody>
<?php foreach ($rows as $r): ?>
<tr><td><?= e($r['email']) ?></td><td><?= e($r['display_name']) ?></td><td><?php if ($r['badge_tier']): $bt = tribute_tier((string)$r['badge_tier']); ?><a class="bdg" href="tribute-proofs.php" title="Verified Member Badge"><?= e($bt['emoji'] . ' ' . $bt['label']) ?></a><div class="dim">WJ-<?= str_pad((string)(int)$r['id'], 5, '0', STR_PAD_LEFT) ?></div><?php endif; ?><?php if ((int)$r['pend_n'] > 0): ?><a class="bdg pend" href="tribute-proofs.php">Pending Proof ⏳</a><?php endif; ?><?php if (!$r['badge_tier'] && (int)$r['pend_n'] === 0): ?><span class="dim">-</span><?php endif; ?></td><td><?= e((string)($r['role'] ?? 'member')) ?></td><td><?= e($r['created_at']) ?></td><td><?= e((string)$r['last_login_at']) ?></td><td><?= $r['marketing_consent_at'] ? 'yes' : '<span class="dim">no</span>' ?></td><td><a href="messages.php?m=<?= (int)$r['id'] ?>" title="Open conversation">💌<?= (int)$r['unread_msgs'] > 0 ? ' <span class="bdg pend">' . (int)$r['unread_msgs'] . ' new</span>' : '' ?></a></td>
<td><?php if (strtolower((string)$r['email']) !== OWNER_EMAIL): ?><form method="post" onsubmit="return confirm('Delete this member account for good?');"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="action" value="delete"><button class="mini del" type="submit">Delete</button></form><?php endif; ?></td></tr>
<?php endforeach; if (!$rows): ?><tr><td colspan="9" class="dim"><?= $filter === 'badges' ? 'No verified badge holders yet.' : ($filter === 'pending' ? 'No pending proofs.' : 'No members yet.') ?></td></tr><?php endif; ?>
</tbody></table></div>
</main></body></html>
