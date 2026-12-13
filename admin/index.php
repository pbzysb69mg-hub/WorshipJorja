<?php
// Owner / admin hub. Reachable via the owner's member session or the admin password.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';
require __DIR__ . '/../private/control_admin.php';

$admin = admin_boot(false);
tribute_schema();
messages_schema();
$pdo = db();
$vbHolders = (int)$pdo->query('SELECT COUNT(*) FROM member_badges b JOIN members m ON m.id = b.member_id WHERE m.is_test = 0')->fetchColumn();
$pendProofs = tribute_pending_count();
$unreadMsgs = messages_unread_for_owner();
$ctlAlerts = [];
$ctlPending = 0;
try { control_schema(); $ctlAlerts = control_missed(); $ctlPending = control_pending_count(); } catch (Throwable $ex) { error_log('admin index control: ' . $ex->getMessage()); }
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<title>Owner • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6">
<style>
 .adm { max-width: 720px; margin: 0 auto; padding: 2rem 1.2rem 4rem; }
 .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 0.6rem; }
 .adm .sub { color: #c9c9c9; margin-bottom: 1.6rem; }
 .hub { display: flex; flex-direction: column; gap: 12px; }
 .hub a { display: block; padding: 16px 20px; border-radius: 16px; background: var(--glass); border: 1px solid var(--glass-border); color: #fff; text-decoration: none; font-family: 'Space Grotesk', sans-serif; }
 .hub a:hover { border-color: var(--pink); color: var(--pink); }
 .hub span { display: block; font-family: 'Inter', sans-serif; font-size: 0.9rem; color: #bbb; font-weight: 400; margin-top: 4px; }
 .cards { display: grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)); gap: 12px; margin-bottom: 1.4rem; }
 .cards a { text-align: center; padding: 14px 10px; } .cards b { display: block; font-size: 2rem; color: var(--pink); line-height: 1.1; } .cards a.hot { border-color: #ffd86b; box-shadow: 0 0 16px rgba(255,216,107,0.25); } .cards a.hot b { color: #ffd86b; } .cards small { display: block; font-family: 'Inter', sans-serif; font-size: 0.8rem; color: #bbb; margin-top: 4px; }
 .cards a.red { border-color: #ff3c78; box-shadow: 0 0 16px rgba(255,40,110,0.3); } .cards a.red b { color: #ff5c86; }
 <?= CTL_ADMIN_CSS ?>
 .dim { color: #999; margin-top: 1.6rem; }
 .dim a { color: #ff9ed2; }
</style></head><body><main class="adm">
<h1>Owner tools</h1>
<p class="sub"><?= ($admin['via'] ?? '') === 'owner' ? "You're signed in as the owner." : 'Signed in with the admin password.' ?></p>
<?= control_alert_card($ctlAlerts, (string)$admin['csrf'], 'control.php', 'home') ?>
<div class="hub cards">
  <a href="members.php?f=badges"><b><?= $vbHolders ?></b>👑 Verified Badge Holders<small>See who has a badge →</small></a>
  <a href="tribute-proofs.php" class="<?= $pendProofs > 0 ? 'hot' : '' ?>"><b><?= $pendProofs ?></b>⏳ Pending Proofs<small>Waiting for your approval →</small></a>
  <a href="messages.php" class="<?= $unreadMsgs > 0 ? 'hot' : '' ?>"><b><?= $unreadMsgs ?></b>💌 Unread Messages<small>Reply to members →</small></a>
  <a href="control.php" class="<?= $ctlAlerts ? 'red' : ($ctlPending > 0 ? 'hot' : '') ?>"><b><?= $ctlPending ?></b>🎀📱 Control App<small><?= $ctlAlerts ? count($ctlAlerts) . ' missed · ' : '' ?>pending to review →</small></a>
</div>
<div class="hub">
  <a href="control.php">Control App 🎀📱<?= ($n = count($ctlAlerts) + $ctlPending) > 0 ? ' <span style="background:#ff2f6d;color:#fff;border-radius:9999px;padding:1px 8px;font-size:0.75rem;font-weight:700">' . $n . '</span>' : '' ?><span>Toy files, payment proofs, tasks, lockdowns, check-ins with maps, missed alerts, prices and Throne links.</span></a>
  <a href="messages.php">Member Messages 💌<?= messages_nav_badge() ?><span>Private messages from members (great for subs without X). Unread first. Open a thread to read it and reply.</span></a>
  <a href="members.php">Members<span>Member accounts, roles, sign-up dates, and who holds a Verified Badge (use the Verified Badges tab).</span></a>
  <a href="subscribers.php">Subscribers<span>Mailing list, unsubscribes, and CSV export.</span></a>
  <a href="unlocks.php">Video sales<span>Paid unlocks, revoke or restore access.</span></a>
  <a href="confessions.php">Confessions<span>Approve, reject, delete, and review reported posts.</span></a>
  <a href="kneeling-wall.php">Kneeling Wall<?= kneeling_nav_badge() ?><span>Approve or remove the kneeling pics subs upload. Nothing shows on the wall until you approve it.</span></a>
  <a href="downloads.php">Downloads<span>How many times each freebie has been downloaded, in total and by different members.</span></a>
  <a href="advent.php">Advent<span>"I did it" messages from the Advent Tasks calendar, with counts per day.</span></a>
  <a href="tribute-proofs.php">Tribute Proofs &amp; Member Badges<?= tribute_nav_badge() ?><span>Proof-of-tribute screenshots from the Apply page. View each proof, pick a tier and approve to grant the Verified Member Badge, or reject. Nobody is verified until you approve.</span></a>
  <a href="applications.php">Applications<span>Sub / slave applications from the Apply page: fetishes, monitoring opt-ins, accept or reject.</span></a>
  <a href="stats.php">Stats<span>Visitors and page views today, 7 days and all time, plus apply page views, applications and conversion.</span></a>
</div>
<p class="dim"><?php if (($admin['via'] ?? '') === 'owner'): ?><a href="../account.php">Back to your account</a><?php else: ?><a href="subscribers.php?logout=1">Log out</a><?php endif; ?></p>
</main></body></html>
