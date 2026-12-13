<?php
// Member -> Jorja private messages (1-on-1 thread). Members only. The owner replies from admin/messages.php.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

$m = member_current();
if (!$m) { header('Location: login.php?next=messages'); exit; }
if (is_owner($m)) { header('Location: admin/messages.php'); exit; }
$mid = (int)$m['id'];
messages_schema();

$error = '';
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    try {
        $body = messages_clean((string)($_POST['body'] ?? ''));
        if (!same_origin_ok() || !csrf_ok()) {
            $error = 'Your session timed out. Please try again.';
        } elseif (trim((string)($_POST['website'] ?? '')) !== '') {
            $error = 'Something went wrong. Please try again.';   // honeypot
        } elseif ($body === '') {
            $error = 'Write something to Jorja first.';
        } elseif (mb_strlen($body, 'UTF-8') > MSG_MAX_CHARS) {
            $error = 'That message is too long. Max ' . MSG_MAX_CHARS . ' characters, please.';
        } elseif (messages_member_allowance($mid) < 1) {
            $error = 'Slow down, toy. You can send ' . MSG_RATE_MAX . ' messages every 10 minutes. Try again in a bit.';
        } else {
            messages_add($mid, 'member', $body);
            header('Location: messages.php?sent=1#end');
            exit;
        }
    } catch (Throwable $ex) {
        error_log('messages error: ' . $ex->getMessage());
        $error = 'Something went wrong on our side. Please try again in a moment.';
    }
}

$thread = messages_thread($mid);
$newIds = [];
foreach ($thread as $t) { if ($t['sender_role'] === 'owner' && !(int)$t['is_read_by_member']) { $newIds[(int)$t['id']] = true; } }
if ($newIds) { messages_mark_read_by_member($mid); }   // opening the page marks her replies as read
$vb = tribute_badge($mid);
$draft = $error !== '' ? (string)($_POST['body'] ?? '') : '';

page_head('Messages', '', '<link rel="stylesheet" href="css/messages.css?v=1">');
?>
    <h1>Messages 💌</h1>
    <?= push_optin_html('default') ?>
    <p class="store-sub">Private line to Goddess Jorja. No Twitter/X needed. Only you and me can see this.</p>
    <div class="store-card">
        <?php if (($_GET['sent'] ?? '') === '1' && $error === ''): ?><div class="st-alert ok msg-flash" role="status">Sent 💖 I'll reply when I'm ready. Don't chase me.</div><?php endif; ?>
        <?php if ($error !== ''): ?><div class="st-alert" role="alert"><?= e($error) ?></div><?php endif; ?>
        <?php if (!$thread): ?>
            <p class="msg-empty">Nothing here yet. Be brave and say hello 💋<br><span class="st-fine">Tributes, questions, confessions, whatever you need to get off your chest.</span></p>
        <?php else: ?>
        <div class="msg-thread" aria-live="polite">
            <?php foreach ($thread as $t): $own = $t['sender_role'] === 'member'; ?>
            <div class="msg-row <?= $own ? 'from-member' : 'from-owner' ?>">
                <div class="msg-who"><?= $own ? 'YOU' : '👑 GODDESS JORJA' ?><?= (!$own && isset($newIds[(int)$t['id']])) ? '<span class="msg-new">NEW</span>' : '' ?></div>
                <div class="msg-bubble"><?= e((string)$t['body']) ?></div>
                <div class="msg-time"><?= e(messages_uk_time((string)$t['created_at'])) ?> (UK time)</div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
        <div id="end"></div>
        <form method="post" action="messages.php" class="msg-compose" novalidate>
            <?= csrf_field() ?>
            <div class="hp" aria-hidden="true"><label for="mWeb">Leave this empty</label><input id="mWeb" name="website" type="text" tabindex="-1" autocomplete="off"></div>
            <label class="st-label" for="mBody">Your message<?= $vb ? ' ' . e($vb['emoji']) : '' ?></label>
            <textarea class="st-input" id="mBody" name="body" maxlength="<?= MSG_MAX_CHARS ?>" rows="4" required placeholder="Write to Goddess Jorja…"><?= e($draft) ?></textarea>
            <p class="msg-count"><span id="mCount"><?= mb_strlen($draft, 'UTF-8') ?></span> / <?= MSG_MAX_CHARS ?></p>
            <p class="st-fine">Up to <?= MSG_MAX_CHARS ?> characters, <?= MSG_RATE_MAX ?> messages every 10 minutes. I read everything, I reply when I feel like it. Nothing here is posted publicly.</p>
            <button class="st-btn" type="submit">SEND TO JORJA 💌</button>
        </form>
        <div class="st-links"><a href="account.php">My account</a><a href="apply.php#already-tributed">Claim your badge 👑</a></div>
    </div>
    <script>(function(){var t=document.getElementById('mBody'),c=document.getElementById('mCount');if(t&&c){t.addEventListener('input',function(){c.textContent=t.value.length;});}if(location.hash==='#end'){var e=document.getElementById('end');if(e&&e.scrollIntoView){e.scrollIntoView();}}})();</script>
<?php page_foot();
