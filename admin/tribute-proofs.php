<?php
// Admin: Tribute Proofs & Member Badges. Approve (pick a tier) to grant the Verified Member Badge, reject, revoke, delete.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';

$admin = admin_boot(false);
tribute_schema();
$pdo = db();
$notice = $error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!admin_csrf_ok()) {
        $error = 'Session expired, please try again.';
    } else {
        $id = (int)($_POST['id'] ?? 0);
        $act = (string)($_POST['action'] ?? '');
        try {
            if ($id < 1) {
                $error = 'Missing submission.';
            } elseif ($act === 'approve') {
                $tier = (string)($_POST['tier'] ?? '');
                if (!isset(TP_TIERS[$tier])) { $error = 'Pick a tier first.'; }
                elseif (tribute_approve($id, $tier)) { $notice = 'Approved. Badge granted: ' . TP_TIERS[$tier]['emoji'] . ' ' . TP_TIERS[$tier]['label'] . '.'; }
                else { $error = 'That one was already reviewed.'; }
            } elseif ($act === 'reject') {
                $notice = tribute_reject($id) ? 'Rejected. No badge.' : 'That one was already reviewed.';
            } elseif ($act === 'revoke') {
                tribute_revoke_badge($id);   // $id is the member id here
                $notice = 'Badge revoked.';
            } elseif ($act === 'delete') {
                tribute_delete($id);
                $notice = 'Submission and screenshot deleted.';
            } else {
                $error = 'Unknown action.';
            }
        } catch (Throwable $ex) {
            error_log('admin tribute proofs error: ' . $ex->getMessage());
            $error = 'Something went wrong. Please try again.';
        }
    }
}
$sel = 'SELECT t.*, m.email, m.display_name, b.tier AS badge_tier FROM tribute_proofs t LEFT JOIN members m ON m.id = t.member_id LEFT JOIN member_badges b ON b.member_id = t.member_id';
$pending = $pdo->query($sel . " WHERE t.status = 'pending' ORDER BY t.created_at ASC LIMIT 200")->fetchAll();
$reviewed = $pdo->query($sel . " WHERE t.status <> 'pending' ORDER BY COALESCE(t.reviewed_at, t.created_at) DESC, t.id DESC LIMIT 200")->fetchAll();
$badges = $pdo->query('SELECT b.*, m.email, m.display_name FROM member_badges b LEFT JOIN members m ON m.id = b.member_id WHERE COALESCE(m.is_test, 0) = 0 ORDER BY b.granted_at DESC LIMIT 500')->fetchAll();
$csrf = e((string)$admin['csrf']);

function tp_card(array $r, string $csrf): string {
    $id = (int)$r['id'];
    $hid = '<input type="hidden" name="csrf" value="' . $csrf . '"><input type="hidden" name="id" value="' . $id . '">';
    $plat = TP_PLATFORMS[(string)$r['platform']] ?? 'Other';
    $who = e((string)($r['email'] ?? '(deleted member)')) . ((string)($r['display_name'] ?? '') !== '' ? ' · ' . e((string)$r['display_name']) : '');
    $html = '<div class="kcard"><a href="tribute-proof-img.php?id=' . $id . '&amp;t=full" target="_blank" rel="noopener" title="Open full screenshot"><img src="tribute-proof-img.php?id=' . $id . '&amp;t=thumb" alt="Proof #' . $id . '" loading="lazy" width="' . (int)$r['thumb_w'] . '" height="' . (int)$r['thumb_h'] . '"></a>'
          . '<div class="kinfo"><div class="amt">' . e(price_label((float)$r['amount_gbp'])) . ' <span>via ' . e($plat) . '</span></div>'
          . '<div class="who">' . e((string)$r['handle']) . '</div><div class="dim">' . $who . ' · member #' . (int)$r['member_id'] . '</div>'
          . '<div class="dim">Sent ' . e((string)$r['created_at']) . ' UTC</div>'
          . ((string)$r['note'] !== '' ? '<div class="cap">“' . e((string)$r['note']) . '”</div>' : '')
          . ($r['badge_tier'] ? '<div class="dim">Current badge: ' . e(tribute_tier((string)$r['badge_tier'])['emoji'] . ' ' . tribute_tier((string)$r['badge_tier'])['label']) . '</div>' : '');
    if ($r['status'] === 'pending') {
        $opts = '';
        foreach (TP_TIERS as $k => $t) { $opts .= '<option value="' . e($k) . '">' . e($t['label'] . ' ' . $t['emoji']) . '</option>'; }
        $html .= '<form method="post" class="acts">' . $hid . '<input type="hidden" name="action" value="approve"><select name="tier" aria-label="Tier">' . $opts . '</select><button class="mini ok" type="submit">Approve &amp; Grant Badge</button></form>'
               . '<form method="post" class="acts" onsubmit="return confirm(\'Reject this proof? No badge will be granted.\');">' . $hid . '<input type="hidden" name="action" value="reject"><button class="mini del" type="submit">Reject</button></form>';
    } else {
        $st = $r['status'] === 'approved' ? '<span class="pill ok">Approved · ' . e(tribute_tier((string)$r['tier'])['label']) . '</span>' : '<span class="pill del">Rejected</span>';
        $html .= '<div class="acts">' . $st . ' <span class="dim">' . e((string)$r['reviewed_at']) . ' UTC</span></div>'
               . '<form method="post" class="acts" onsubmit="return confirm(\'Delete this submission and its screenshot for good? (Any badge stays.)\');">' . $hid . '<input type="hidden" name="action" value="delete"><button class="mini" type="submit">Delete screenshot</button></form>';
    }
    return $html . '</div></div>';
}
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<title>Tribute Proofs • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6">
<style>
 .adm { max-width: 1100px; margin: 0 auto; padding: 2rem 1.2rem 4rem; } .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 0.6rem; }
 .adm h2 { font-family: 'Space Grotesk', sans-serif; font-size: 1.2rem; color: #ff9ed2; margin: 1.6rem 0 0.7rem; }
 .adm .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; } .adm .err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; } .adm .ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
 .dim { color: #aaa; font-size: 0.82rem; margin-top: 2px; word-break: break-word; } .who { color: #ff9ed2; font-weight: 700; margin-top: 4px; word-break: break-word; } .cap { margin-top: 6px; word-break: break-word; }
 .amt { font-family: 'Space Grotesk', sans-serif; font-size: 1.4rem; color: #ffd86b; font-weight: 700; } .amt span { font-size: 0.85rem; color: #ddd; font-weight: 400; }
 .kgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 14px; }
 .kcard { background: var(--glass); border: 1px solid var(--glass-border); border-radius: 16px; overflow: hidden; display: flex; flex-direction: column; }
 .kcard img { width: 100%; height: auto; display: block; max-height: 360px; object-fit: contain; background: #000; }
 .kinfo { padding: 10px 12px 12px; } .acts { margin-top: 10px; display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }
 .acts select { background: #1a0012; color: #fff; border: 1px solid #ff9ed2; border-radius: 9999px; padding: 6px 10px; font-size: 0.82rem; }
 .mini { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 6px 12px; cursor: pointer; font-size: 0.8rem; }
 .mini.ok { border-color: #ffd86b; color: #4a0030; background: linear-gradient(135deg,#fff2b8,#ffd86b); font-weight: 700; } .mini.del { border-color: #ff3c5a; color: #ff8aa0; }
 .pill { border-radius: 9999px; padding: 3px 10px; font-size: 0.78rem; font-weight: 700; } .pill.ok { background: rgba(255,216,107,0.18); color: #ffd86b; } .pill.del { background: rgba(255,60,90,0.18); color: #ff8aa0; }
 table { width: 100%; border-collapse: collapse; font-size: 0.88rem; } th, td { text-align: left; padding: 8px 6px; border-bottom: 1px solid rgba(255,255,255,0.1); word-break: break-word; } th { color: #ff9ed2; }
 .nav2 { margin-bottom: 1rem; } .nav2 a { color: #ff9ed2; margin-right: 1rem; }
</style></head><body><main class="adm">
<h1>Tribute Proofs &amp; Member Badges 👑</h1>
<div class="nav2"><a href="index.php">Owner home</a> <a href="members.php">Members</a> <a href="messages.php">Messages<?= messages_nav_badge() ?></a> <a href="tribute-proofs.php"><strong>Tribute Proofs</strong><?= tribute_nav_badge() ?></a> <a href="applications.php">Applications</a> <a href="kneeling-wall.php">Kneeling Wall<?= kneeling_nav_badge() ?></a>
<?php if (($admin['via'] ?? '') === 'owner'): ?><a href="../account.php">Back to site</a><?php else: ?><a href="subscribers.php?logout=1">Log out</a><?php endif; ?></div>
<?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="msg ok"><?= e($notice) ?></div><?php endif; ?>
<p class="dim">Subs upload proof from the "Already tributed?" box on the Apply page. Nobody gets a badge until you approve. Check each screenshot against your real Throne / LoyalFans / bank records before approving (screenshots are easy to fake). Click a screenshot to open it full size.</p>

<h2>Pending (<?= count($pending) ?>)</h2>
<?php if (!$pending): ?><p class="dim">Nothing waiting.</p><?php else: ?><div class="kgrid"><?php foreach ($pending as $r) { echo tp_card($r, $csrf); } ?></div><?php endif; ?>

<h2>Verified members (<?= count($badges) ?>)</h2>
<?php if (!$badges): ?><p class="dim">No badges granted yet.</p><?php else: ?>
<table><tr><th>Member</th><th>Handle</th><th>Tier</th><th>Granted (UTC)</th><th></th></tr>
<?php foreach ($badges as $b): $t = tribute_tier((string)$b['tier']); ?>
<tr><td><?= e((string)($b['email'] ?? '(deleted)')) ?></td><td><?= e((string)$b['handle']) ?></td><td><?= e($t['emoji'] . ' ' . $t['label']) ?></td><td><?= e((string)$b['granted_at']) ?></td>
<td><form method="post" onsubmit="return confirm('Revoke this badge?');"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="id" value="<?= (int)$b['member_id'] ?>"><input type="hidden" name="action" value="revoke"><button class="mini del" type="submit">Revoke</button></form></td></tr>
<?php endforeach; ?></table><?php endif; ?>

<h2>Reviewed (<?= count($reviewed) ?>)</h2>
<?php if (!$reviewed): ?><p class="dim">Nothing reviewed yet.</p><?php else: ?><div class="kgrid"><?php foreach ($reviewed as $r) { echo tp_card($r, $csrf); } ?></div><?php endif; ?>
</main></body></html>
