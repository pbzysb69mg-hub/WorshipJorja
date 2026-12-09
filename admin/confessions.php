<?php
// Admin: approve, reject or delete confession-wall posts.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';

$admin = admin_boot(false);
confessions_schema();
$pdo = db();
$notice = $error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!admin_csrf_ok()) {
        $error = 'Session expired, please try again.';
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $act = (string)($_POST['action'] ?? '');
        if ($id < 1) {
            $error = 'Missing post.';
        } elseif ($act === 'approve') {
            $pdo->prepare("UPDATE confessions SET status = 'approved', decided_at = ? WHERE id = ?")->execute([now_utc(), $id]);
            $notice = 'Approved.';
        } elseif ($act === 'reject') {
            $pdo->prepare("UPDATE confessions SET status = 'rejected', decided_at = ? WHERE id = ?")->execute([now_utc(), $id]);
            $notice = 'Rejected.';
        } elseif ($act === 'delete') {
            $pdo->prepare('DELETE FROM confessions WHERE id = ?')->execute([$id]);
            $notice = 'Deleted.';
        } elseif ($act === 'clear_report') {
            $pdo->prepare('UPDATE confessions SET report_count = 0, reported_at = NULL WHERE id = ?')->execute([$id]);
            $notice = 'Report flag cleared.';
        } else {
            $error = 'Unknown action.';
        }
    }
}
$pending = $pdo->query("SELECT * FROM confessions WHERE status = 'pending' ORDER BY created_at ASC LIMIT 200")->fetchAll();
$flagged = $pdo->query("SELECT * FROM confessions WHERE report_count > 0 AND status = 'approved' ORDER BY reported_at DESC LIMIT 200")->fetchAll();
$recent = $pdo->query("SELECT * FROM confessions WHERE status IN ('approved','rejected') ORDER BY COALESCE(decided_at, created_at) DESC LIMIT 150")->fetchAll();
$csrf = e((string)$_SESSION['csrf']);

function adm_conf_row(array $r, string $csrf, bool $pending): string {
    $alias = 'Anonymous sub #' . str_pad((string)$r['alias_num'], 4, '0', STR_PAD_LEFT);
    $status = e((string)$r['status']);
    $when = e((string)$r['created_at']) . ' UTC';
    $body = e((string)$r['body']);
    $id = (int)$r['id'];
    $rep = (int)$r['report_count'];
    $btns = '';
    if (($r['status'] ?? '') === 'pending') {
        $btns .= '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="approve"><button class="mini ok" type="submit">Approve</button></form>';
        $btns .= '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="reject"><button class="mini" type="submit">Reject</button></form>';
    }
    if ($rep > 0 && ($r['status'] ?? '') === 'approved') {
        $btns .= '<form method="post"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="clear_report"><button class="mini" type="submit">Clear flag</button></form>';
    }
    $btns .= '<form method="post" onsubmit="return confirm(\'Delete this confession for good?\');"><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="delete"><button class="mini del" type="submit">Delete</button></form>';
    $flag = $rep > 0 ? '<span class="flag">' . $rep . ' report' . ($rep === 1 ? '' : 's') . '</span>' : '';
    return '<tr><td><div class="who">' . e($alias) . '</div><div class="dim">' . $when . ' · ' . $status . ' ' . $flag . '</div><div class="body">' . $body . '</div></td><td class="acts">' . $btns . '</td></tr>';
}
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<title>Confessions • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6">
<style>
 .adm { max-width: 980px; margin: 0 auto; padding: 2rem 1.2rem 4rem; } .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 0.6rem; }
 .adm h2 { font-family: 'Space Grotesk', sans-serif; font-size: 1.2rem; color: #ff9ed2; margin: 1.6rem 0 0.7rem; }
 .adm .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; } .adm .err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; } .adm .ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
 .dim { color: #999; font-size: 0.82rem; margin-top: 2px; } .who { color: #ff9ed2; font-weight: 700; }
 .body { margin-top: 8px; white-space: pre-wrap; word-break: break-word; }
 .flag { color: #ff8aa0; font-weight: 700; }
 .tbl { overflow-x: auto; } .tbl table { width: 100%; border-collapse: collapse; } .tbl td { text-align: left; padding: 12px 8px; border-bottom: 1px solid rgba(255,105,180,0.18); vertical-align: top; }
 .acts { width: 210px; white-space: nowrap; } .acts form { display: inline; margin-right: 4px; }
 .mini { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 6px 12px; cursor: pointer; font-size: 0.8rem; }
 .mini.ok { border-color: #50dc8c; color: #7dffb8; } .mini.del { border-color: #ff3c5a; color: #ff8aa0; }
 .nav2 { margin-bottom: 1rem; } .nav2 a { color: #ff9ed2; margin-right: 1rem; }
</style></head><body><main class="adm">
<h1>Confessions 💌</h1>
<div class="nav2"><a href="index.php">Owner home</a> <a href="subscribers.php">Subscribers</a> <a href="members.php">Members</a> <a href="unlocks.php">Video sales</a> <a href="confessions.php"><strong>Confessions</strong></a> <a href="kneeling-wall.php">Kneeling Wall<?= kneeling_nav_badge() ?></a> <a href="downloads.php">Downloads</a> <a href="advent.php">Advent</a> <a href="applications.php">Applications</a> <a href="stats.php">Stats</a>
<?php if (($admin['via'] ?? '') === 'owner'): ?><a href="../account.php">Back to site</a><?php else: ?><a href="subscribers.php?logout=1">Log out</a><?php endif; ?></div>
<?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="msg ok"><?= e($notice) ?></div><?php endif; ?>
<p class="dim">Aliases are random. Member emails and names are never shown here or on the wall. Approve pending posts to publish them.</p>

<h2>Pending (<?= count($pending) ?>)</h2>
<div class="tbl"><table>
<?php if (!$pending): ?><tr><td class="dim">Nothing waiting.</td></tr><?php endif; ?>
<?php foreach ($pending as $r) { echo adm_conf_row($r, $csrf, true); } ?>
</table></div>

<h2>Flagged (<?= count($flagged) ?>)</h2>
<div class="tbl"><table>
<?php if (!$flagged): ?><tr><td class="dim">No reports on approved posts.</td></tr><?php endif; ?>
<?php foreach ($flagged as $r) { echo adm_conf_row($r, $csrf, false); } ?>
</table></div>

<h2>Recent decided</h2>
<div class="tbl"><table>
<?php if (!$recent): ?><tr><td class="dim">None yet.</td></tr><?php endif; ?>
<?php foreach ($recent as $r) { echo adm_conf_row($r, $csrf, false); } ?>
</table></div>
</main></body></html>
