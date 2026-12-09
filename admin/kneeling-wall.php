<?php
// Admin: approve / reject pending Kneeling Wall pics, and remove approved ones.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';

$admin = admin_boot(false);
kneeling_schema();
$pdo = db();
$notice = $error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!admin_csrf_ok()) {
        $error = 'Session expired, please try again.';
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $act = (string)($_POST['action'] ?? '');
        if ($id < 1) {
            $error = 'Missing photo.';
        } elseif ($act === 'approve') {
            $pdo->prepare("UPDATE kneeling_wall SET status = 'approved', reviewed_at = ? WHERE id = ? AND status = 'pending'")->execute([now_utc(), $id]);
            $notice = 'Approved. It’s on the wall now.';
        } elseif ($act === 'reject' || $act === 'remove') {
            kneeling_delete($id);
            $notice = $act === 'reject' ? 'Rejected and deleted.' : 'Removed from the wall and deleted.';
        } else {
            $error = 'Unknown action.';
        }
    }
}
$pending = $pdo->query("SELECT k.*, m.display_name FROM kneeling_wall k LEFT JOIN members m ON m.id = k.member_id WHERE k.status = 'pending' ORDER BY k.created_at ASC LIMIT 200")->fetchAll();
$approved = $pdo->query("SELECT k.*, m.display_name FROM kneeling_wall k LEFT JOIN members m ON m.id = k.member_id WHERE k.status = 'approved' ORDER BY COALESCE(k.reviewed_at, k.created_at) DESC, k.id DESC LIMIT 300")->fetchAll();
$csrf = e((string)$admin['csrf']);

function adm_kw_card(array $r, string $csrf): string {
    $id = (int)$r['id'];
    $form = static fn(string $act, string $label, string $cls, string $confirm = ''): string =>
        '<form method="post"' . ($confirm !== '' ? ' onsubmit="return confirm(\'' . $confirm . '\');"' : '') . '><input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $id . '"><input type="hidden" name="action" value="' . $act . '"><button class="mini ' . $cls . '" type="submit">' . $label . '</button></form>';
    $btns = $r['status'] === 'pending'
        ? $form('approve', 'Approve', 'ok') . $form('reject', 'Reject &amp; delete', 'del', 'Reject and delete this photo for good?')
        : $form('remove', 'Remove', 'del', 'Remove this photo from the wall and delete it for good?');
    $who = 'Member #' . (int)$r['member_id'] . ((string)$r['display_name'] !== '' ? ' (' . e((string)$r['display_name']) . ')' : '');
    return '<div class="kcard"><a href="kneeling-img.php?id=' . $id . '&amp;t=full" target="_blank" rel="noopener"><img src="kneeling-img.php?id=' . $id . '&amp;t=thumb" alt="Upload #' . $id . '" loading="lazy" width="' . (int)$r['thumb_w'] . '" height="' . (int)$r['thumb_h'] . '"></a>'
         . '<div class="kinfo"><div class="who">' . $who . '</div><div class="dim">' . e((string)$r['created_at']) . ' UTC</div>'
         . ((string)$r['caption'] !== '' ? '<div class="cap">“' . e((string)$r['caption']) . '”</div>' : '')
         . '<div class="acts">' . $btns . '</div></div></div>';
}
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<title>Kneeling Wall • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6">
<style>
 .adm { max-width: 1000px; margin: 0 auto; padding: 2rem 1.2rem 4rem; } .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 0.6rem; }
 .adm h2 { font-family: 'Space Grotesk', sans-serif; font-size: 1.2rem; color: #ff9ed2; margin: 1.6rem 0 0.7rem; }
 .adm .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; } .adm .err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; } .adm .ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
 .dim { color: #999; font-size: 0.82rem; margin-top: 2px; } .who { color: #ff9ed2; font-weight: 700; } .cap { margin-top: 6px; word-break: break-word; }
 .kgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 14px; }
 .kcard { background: var(--glass); border: 1px solid var(--glass-border); border-radius: 16px; overflow: hidden; display: flex; flex-direction: column; }
 .kcard img { width: 100%; height: auto; display: block; max-height: 420px; object-fit: cover; }
 .kinfo { padding: 10px 12px 12px; } .acts { margin-top: 10px; display: flex; gap: 6px; flex-wrap: wrap; } .acts form { display: inline; }
 .mini { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 6px 12px; cursor: pointer; font-size: 0.8rem; }
 .mini.ok { border-color: #50dc8c; color: #7dffb8; } .mini.del { border-color: #ff3c5a; color: #ff8aa0; }
 .nav2 { margin-bottom: 1rem; } .nav2 a { color: #ff9ed2; margin-right: 1rem; }
</style></head><body><main class="adm">
<h1>Kneeling Wall 🧎</h1>
<div class="nav2"><a href="index.php">Owner home</a> <a href="subscribers.php">Subscribers</a> <a href="members.php">Members</a> <a href="unlocks.php">Video sales</a> <a href="confessions.php">Confessions</a> <a href="kneeling-wall.php"><strong>Kneeling Wall</strong><?= kneeling_nav_badge() ?></a> <a href="downloads.php">Downloads</a> <a href="advent.php">Advent</a> <a href="applications.php">Applications</a> <a href="stats.php">Stats</a>
<?php if (($admin['via'] ?? '') === 'owner'): ?><a href="../account.php">Back to site</a><?php else: ?><a href="subscribers.php?logout=1">Log out</a><?php endif; ?></div>
<?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="msg ok"><?= e($notice) ?></div><?php endif; ?>
<p class="dim">Nothing shows on the public wall until you approve it. Check every pic for faces before approving. Click a picture to open it full size. Members’ emails are never shown.</p>

<h2>Pending (<?= count($pending) ?>)</h2>
<?php if (!$pending): ?><p class="dim">Nothing waiting.</p><?php else: ?><div class="kgrid"><?php foreach ($pending as $r) { echo adm_kw_card($r, $csrf); } ?></div><?php endif; ?>

<h2>On the wall (<?= count($approved) ?>)</h2>
<?php if (!$approved): ?><p class="dim">Nothing approved yet.</p><?php else: ?><div class="kgrid"><?php foreach ($approved as $r) { echo adm_kw_card($r, $csrf); } ?></div><?php endif; ?>
</main></body></html>
