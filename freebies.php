<?php
// Members-only Freebies. Items come from private/freebies.json.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

$m = member_current();
if (!$m) { header('Location: login.php?next=freebies'); exit; }
page_head('Freebies', 'wide');
?>
    <h1>Freebies 🎁</h1>
    <?= push_optin_html('default') ?>
    <p class="store-sub">Members only<?= $m['display_name'] !== '' ? ', thanks for being here ' . e((string)$m['display_name']) : '' ?> 💖 Tap to download.</p>
    <?php if (($_GET['welcome'] ?? '') === '1'): ?><div class="st-alert ok" role="status">You're in! Welcome to the inner circle 💖</div><?php endif; ?>
    <p class="member-shortcuts"><a href="my-stats.php">My stats &amp; badges</a><a href="confessions.php">Confession wall</a><a href="kneeling-wall.php">Kneeling Wall</a><a href="account.php">My account</a></p>
    <p style="text-align:center;margin:0 0 1.2rem"><a href="advent.php" style="display:inline-block;padding:12px 22px;border-radius:9999px;background:linear-gradient(135deg,#ff2fb3,#ff8fd0);color:#fff;font-weight:800;text-decoration:none;box-shadow:0 4px 18px rgba(255,47,179,.5)">🎄 NEW: Advent Tasks, a new door every day ✨</a></p>
<?php foreach (freebies_manifest() as $sec): $phone = ($sec['layout'] ?? '') === 'phone'; $doc = ($sec['layout'] ?? '') === 'doc'; ?>
    <section class="fb-section" id="<?= e((string)$sec['id']) ?>">
        <h2><?= e((string)$sec['title']) ?></h2>
        <?php if (!empty($sec['blurb'])): ?><p class="fb-blurb"><?= e((string)$sec['blurb']) ?></p><?php endif; ?>
        <div class="fb-grid<?= $phone ? ' phone' : ($doc ? ' doc' : '') ?>">
        <?php foreach ($sec['items'] as $it):
            $has = !empty($it['file']) && is_file(freebie_path((string)$it['file']));
            $type = (string)($it['type'] ?? 'image');
            $id = rawurlencode((string)$it['id']);
            $locked = $has && freebie_locked($it); ?>
            <div class="fb-card<?= $locked ? ' fb-locked' : '' ?>">
            <?php if ($has && $type === 'audio'): ?>
                <audio controls preload="none" src="api/freebie.php?id=<?= $id ?>&amp;inline=1"></audio>
            <?php elseif ($has && $type === 'video'): ?>
                <video class="fb-thumb" controls playsinline preload="none"<?= !empty($it['thumb']) ? ' poster="api/freebie.php?id=' . $id . '&amp;thumb=1"' : '' ?> src="api/freebie.php?id=<?= $id ?>&amp;inline=1"></video>
            <?php elseif ($has && !empty($it['thumb'])): ?>
                <div class="fb-thumbwrap"><img class="fb-thumb" loading="lazy" alt="<?= e((string)$it['title']) ?>" src="api/freebie.php?id=<?= $id ?>&amp;thumb=1">
                <?php if ($locked): ?><div class="fb-lock-ov" aria-hidden="true"><span class="fb-lock-ic">🔒</span><span class="fb-lock-txt">UNLOCKS 13 DEC</span></div><?php endif; ?></div>
            <?php else: ?>
                <div class="fb-soon" aria-hidden="true">✨</div>
            <?php endif; ?>
                <div class="fb-title"><?= e((string)$it['title']) ?><?= $locked ? '<span class="fb-lock-badge">🔒 UNLOCKS 13 DEC · 12 DAYS BEFORE CHRISTMAS</span>' : (!empty($it['new']) ? '<span class="fb-new">NEW</span>' : '') ?></div>
                <?php if (!empty($it['desc'])): ?><div class="fb-desc"><?= e((string)$it['desc']) ?></div><?php endif; ?>
                <?php if ($locked): ?><span class="st-btn fb-lock-btn" aria-disabled="true">🔒 UNLOCKS 13 DEC</span>
                <?php elseif ($has): ?><a class="st-btn" href="api/freebie.php?id=<?= $id ?>" download>DOWNLOAD ⬇</a>
                <?php else: ?><span class="st-btn soon">COMING SOON</span><?php endif; ?>
            </div>
        <?php endforeach; ?>
        </div>
    </section>
<?php endforeach; ?>
    <p class="st-fine" style="text-align:center;margin-top:2.2rem">For personal use only, please don't share or resell. New freebies are added regularly, so check back 💖</p>
<?php page_foot();
