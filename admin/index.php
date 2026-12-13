<?php
// Owner / admin hub. Reachable via the owner's member session or the admin password.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';

$admin = admin_boot(false);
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
 .dim { color: #999; margin-top: 1.6rem; }
 .dim a { color: #ff9ed2; }
</style></head><body><main class="adm">
<h1>Owner tools</h1>
<p class="sub"><?= ($admin['via'] ?? '') === 'owner' ? "You're signed in as the owner." : 'Signed in with the admin password.' ?></p>
<div class="hub">
  <a href="members.php">Members<span>Member accounts, roles, and sign-up dates.</span></a>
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
