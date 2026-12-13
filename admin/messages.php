<?php
// Admin: private member messages. Conversation list (unread first) + the open thread with a reply box.
declare(strict_types=1);
require __DIR__ . '/../private/admin_auth.php';

$admin = admin_boot(false);
messages_schema();
tribute_schema();
$pdo = db();
$notice = $error = '';
$sel = (int)($_GET['m'] ?? 0);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $act = (string)($_POST['action'] ?? '');
    $pm = (int)($_POST['member_id'] ?? 0);
    if (!admin_csrf_ok()) {
        $error = 'Session expired, please try again.';
        $sel = $pm ?: $sel;
    } else {
        try {
            if ($act === 'reply') {
                $body = messages_clean((string)($_POST['body'] ?? ''));
                $st = $pdo->prepare('SELECT COUNT(*) FROM members WHERE id = ?');
                $st->execute([$pm]);
                if ($pm < 1 || !(int)$st->fetchColumn()) { $error = 'That member no longer exists.'; }
                elseif ($body === '') { $error = 'Write a reply first.'; }
                elseif (mb_strlen($body, 'UTF-8') > MSG_MAX_CHARS) { $error = 'Too long (max ' . MSG_MAX_CHARS . ' characters).'; }
                else { messages_add($pm, 'owner', $body); header('Location: messages.php?m=' . $pm . '&sent=1#end'); exit; }
                $sel = $pm;
            } elseif ($act === 'delete_msg') {
                $id = (int)($_POST['id'] ?? 0);
                if ($id > 0) { messages_delete_one($id); }
                header('Location: messages.php?m=' . $pm . '&deleted=1'); exit;
            } elseif ($act === 'delete_thread') {
                if ($pm > 0) { messages_delete_for_member($pm); }
                header('Location: messages.php?deleted=1'); exit;
            } else {
                $error = 'Unknown action.';
            }
        } catch (Throwable $ex) {
            error_log('admin messages error: ' . $ex->getMessage());
            $error = 'Something went wrong. Please try again.';
        }
    }
}
if (($_GET['sent'] ?? '') === '1') { $notice = 'Reply sent.'; }
if (($_GET['deleted'] ?? '') === '1') { $notice = 'Deleted.'; }



$cur = null; $thread = []; $newIds = [];
if ($sel > 0) {
    $st = $pdo->prepare('SELECT m.id, m.email, m.display_name, b.tier AS badge_tier FROM members m LEFT JOIN member_badges b ON b.member_id = m.id WHERE m.id = ?');
    $st->execute([$sel]);
    $cur = $st->fetch() ?: null;
    if ($cur) {
        $thread = messages_thread($sel);
        foreach ($thread as $t) { if ($t['sender_role'] === 'member' && !(int)$t['is_read_by_owner']) { $newIds[(int)$t['id']] = true; } }
        if ($newIds) { messages_mark_read_by_owner($sel); }   // opening the thread marks it read
    }
}
// Conversation list (after the open thread was marked read, so its unread count is already cleared).
$convos = $pdo->query("SELECT x.member_id, x.last_at, x.unread, x.total, m.email, m.display_name, b.tier AS badge_tier, lm.body AS last_body, lm.sender_role AS last_role
    FROM (SELECT member_id, MAX(id) AS last_id, MAX(created_at) AS last_at, SUM(sender_role = 'member' AND is_read_by_owner = 0) AS unread, COUNT(*) AS total FROM member_messages GROUP BY member_id) x
    JOIN members m ON m.id = x.member_id AND m.is_test = 0
    JOIN member_messages lm ON lm.id = x.last_id
    LEFT JOIN member_badges b ON b.member_id = x.member_id
    ORDER BY (x.unread > 0) DESC, x.last_at DESC LIMIT 300")->fetchAll();
$totalUnread = messages_unread_for_owner();
$csrf = e((string)$admin['csrf']);
$tierLabel = static function (?string $k): string { if (!$k) { return ''; } $t = tribute_tier($k); return $t['emoji']; };
$snip = static function (string $s): string { $s = preg_replace('/\s+/u', ' ', $s) ?? ''; return mb_strlen($s, 'UTF-8') > 70 ? mb_substr($s, 0, 70, 'UTF-8') . '…' : $s; };
?><!DOCTYPE html>
<html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><meta name="robots" content="noindex, nofollow"><meta name="rating" content="adult">
<title>Member Messages • WORSHIP JORJA</title><link rel="stylesheet" href="../css/shared.css?v=6"><link rel="stylesheet" href="../css/messages.css?v=1">
<style>
 .adm { max-width: 1100px; margin: 0 auto; padding: 2rem 1.2rem 4rem; } .adm h1 { font-family: 'Space Grotesk', sans-serif; margin-bottom: 0.6rem; }
 .adm .msg { padding: 12px 16px; border-radius: 12px; margin: 0 0 1rem; } .adm .err { background: rgba(255,60,90,0.15); border: 1px solid #ff3c5a; } .adm .ok { background: rgba(80,220,140,0.12); border: 1px solid #50dc8c; }
 .nav2 { margin-bottom: 1rem; } .nav2 a { color: #ff9ed2; margin-right: 1rem; } .dim { color: #aaa; font-size: 0.82rem; word-break: break-word; }
 .mgrid { display: grid; grid-template-columns: 320px 1fr; gap: 16px; align-items: start; }
 @media (max-width: 760px) { .mgrid { grid-template-columns: 1fr; } }
 .clist { display: flex; flex-direction: column; gap: 8px; max-height: 70vh; overflow-y: auto; }
 .citem { display: block; padding: 10px 12px; border-radius: 14px; background: var(--glass); border: 1px solid var(--glass-border); color: #fff; text-decoration: none; }
 .citem:hover, .citem.on { border-color: #ff00aa; }
 .citem.unread { border-color: #ffd86b; box-shadow: 0 0 14px rgba(255,216,107,0.2); }
 .citem .nm { font-weight: 700; color: #ff9ed2; } .citem .snip { color: #ddd; font-size: 0.85rem; margin-top: 3px; word-break: break-word; }
 .ubadge { background: #ff00aa; color: #fff; border-radius: 9999px; padding: 1px 8px; font-size: 0.75rem; font-weight: 700; margin-left: 6px; }
 .pane { background: var(--glass); border: 1px solid var(--glass-border); border-radius: 18px; padding: 16px; }
 .pane h2 { font-family: 'Space Grotesk', sans-serif; font-size: 1.15rem; color: #ff9ed2; margin: 0 0 4px; word-break: break-word; }
 .mini { background: transparent; color: #fff; border: 1px solid rgba(255,255,255,0.35); border-radius: 9999px; padding: 4px 10px; cursor: pointer; font-size: 0.75rem; } .mini.del { border-color: #ff3c5a; color: #ff8aa0; }
 .mini.ok { border-color: #ffd86b; color: #4a0030; background: linear-gradient(135deg,#fff2b8,#ffd86b); font-weight: 700; padding: 9px 20px; font-size: 0.9rem; }
 .row-act { display: flex; align-items: center; gap: 8px; margin-top: 3px; } .row-act form { display: inline; }
 .from-member .row-act, .from-owner .row-act { }
 .reply textarea { width: 100%; min-height: 6rem; padding: 12px; background: rgba(0,0,0,0.4); border: 1px solid #ff00aa; border-radius: 12px; color: #fff; font-size: 16px; font-family: inherit; resize: vertical; box-sizing: border-box; }
 .thread-scroll { max-height: 55vh; overflow-y: auto; padding-right: 4px; }
</style></head><body><main class="adm">
<h1>Member Messages 💌<?= $totalUnread > 0 ? ' <span class="ubadge">' . $totalUnread . ' unread</span>' : '' ?></h1>
<div class="nav2"><a href="index.php">Owner home</a> <a href="members.php">Members</a> <a href="messages.php"><strong>Messages</strong><?= $totalUnread > 0 ? ' <span class="ubadge">' . $totalUnread . '</span>' : '' ?></a> <a href="tribute-proofs.php">Tribute Proofs<?= tribute_nav_badge() ?></a> <a href="applications.php">Applications</a> <a href="kneeling-wall.php">Kneeling Wall<?= kneeling_nav_badge() ?></a>
<?php if (($admin['via'] ?? '') === 'owner'): ?><a href="../account.php">Back to site</a><?php else: ?><a href="subscribers.php?logout=1">Log out</a><?php endif; ?></div>
<?php if ($error): ?><div class="msg err"><?= e($error) ?></div><?php endif; ?>
<?php if ($notice): ?><div class="msg ok"><?= e($notice) ?></div><?php endif; ?>
<div class="mgrid">
  <div class="clist">
    <?php if (!$convos): ?><p class="dim">No messages yet. Members can write to you from <strong>messages.php</strong> on the site.</p><?php endif; ?>
    <?php foreach ($convos as $c): $u = (int)$c['unread']; $nm = (string)$c['display_name'] !== '' ? (string)$c['display_name'] : (string)$c['email']; ?>
    <a class="citem<?= $u > 0 ? ' unread' : '' ?><?= (int)$c['member_id'] === $sel ? ' on' : '' ?>" href="messages.php?m=<?= (int)$c['member_id'] ?>">
      <div class="nm"><?= e($tierLabel($c['badge_tier'])) ?> <?= e($nm) ?><?= $u > 0 ? '<span class="ubadge">' . $u . ' new</span>' : '' ?></div>
      <div class="dim"><?= e((string)$c['email']) ?> · <?= e(messages_uk_time((string)$c['last_at'])) ?></div>
      <div class="snip"><?= $c['last_role'] === 'owner' ? 'You: ' : '' ?><?= e($snip((string)$c['last_body'])) ?></div>
    </a>
    <?php endforeach; ?>
  </div>
  <div class="pane">
  <?php if (!$cur): ?>
    <p class="dim" style="margin:0">Pick a conversation on the left. Unread ones are at the top.</p>
  <?php else: $bt = $cur['badge_tier'] ? tribute_tier((string)$cur['badge_tier']) : null; ?>
    <h2><?= e($bt ? $bt['emoji'] . ' ' : '') ?><?= e((string)($cur['display_name'] !== '' ? $cur['display_name'] : $cur['email'])) ?></h2>
    <p class="dim"><?= e((string)$cur['email']) ?> · member #<?= (int)$cur['id'] ?><?= $bt ? ' · ' . e($bt['label']) . ' · WJ-' . str_pad((string)(int)$cur['id'], 5, '0', STR_PAD_LEFT) : '' ?> · times in UK time</p>
    <div class="thread-scroll"><div class="msg-thread">
      <?php foreach ($thread as $t): $fromMember = $t['sender_role'] === 'member'; ?>
      <div class="msg-row <?= $fromMember ? 'from-owner' : 'from-member' ?>">
        <div class="msg-who"><?= $fromMember ? e((string)($cur['display_name'] !== '' ? $cur['display_name'] : 'MEMBER')) : '👑 YOU' ?><?= isset($newIds[(int)$t['id']]) ? '<span class="msg-new">NEW</span>' : '' ?></div>
        <div class="msg-bubble"><?= e((string)$t['body']) ?></div>
        <div class="row-act"><span class="msg-time" style="margin:0"><?= e(messages_uk_time((string)$t['created_at'])) ?></span>
          <form method="post" onsubmit="return confirm('Delete this message?');"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="delete_msg"><input type="hidden" name="member_id" value="<?= (int)$cur['id'] ?>"><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><button class="mini del" type="submit">Delete</button></form></div>
      </div>
      <?php endforeach; if (!$thread): ?><p class="dim">Empty thread.</p><?php endif; ?>
    </div><div id="end"></div></div>
    <form method="post" class="reply">
      <input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="reply"><input type="hidden" name="member_id" value="<?= (int)$cur['id'] ?>">
      <textarea name="body" maxlength="<?= MSG_MAX_CHARS ?>" required placeholder="Reply to <?= e((string)($cur['display_name'] !== '' ? $cur['display_name'] : 'this member')) ?>…"><?= $error !== '' && ($_POST['action'] ?? '') === 'reply' ? e((string)($_POST['body'] ?? '')) : '' ?></textarea>
      <div class="row-act" style="justify-content:space-between;margin-top:8px"><button class="mini ok" type="submit">Send reply 💌</button></div>
    </form>
    <form method="post" onsubmit="return confirm('Delete this whole conversation for good?');" style="margin-top:10px"><input type="hidden" name="csrf" value="<?= $csrf ?>"><input type="hidden" name="action" value="delete_thread"><input type="hidden" name="member_id" value="<?= (int)$cur['id'] ?>"><button class="mini del" type="submit">Delete whole conversation</button></form>
  <?php endif; ?>
  </div>
</div>
<script>(function(){var e=document.getElementById('end');if(e){var s=e.parentNode;if(s&&s.scrollHeight){s.scrollTop=s.scrollHeight;}}})();</script>
</main></body></html>
