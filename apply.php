<?php
// Sub / slave application. Public page; the form posts to api/apply-submit.php.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';
require __DIR__ . '/private/applications.php';

const APPLY_THRONE = 'https://throne.com/worshipjorja';
const APPLY_THRONE_INITIAL = 'https://throne.com/worshipjorja/item/D5508F3B-33DC-4A5E-BB1D-E4FFEA7FB5AD'; // £40 initial tribute

$fonts = '<link rel="preconnect" href="https://fonts.googleapis.com"><link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
       . '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bagel+Fat+One&amp;family=Fredoka:wght@500;600;700&amp;display=swap">'
       . '<link rel="stylesheet" href="css/apply.css?v=3">';
page_head('Apply to serve 👑', 'wide apply-main', $fonts, [
    'index' => true,
    'path' => '/apply.php',
    'title' => 'Apply to Serve | Worship Jorja – Sub Application',
    'description' => 'Apply to serve Worship Jorja, a spoilt Scouse findom and femdom princess. Read what it takes to be her sub. A £40 initial tribute is mandatory with every application. 18+.',
]);

$rules = [
    ['👑', 'Devotion', "You don't get to be half in. I want you thinking about me, checking in with me and being grateful that I let you. Worship is the minimum, not the bonus."],
    ['🎀', 'Obedience', "When I say jump, you ask how high and whether I'd like it filmed. You follow my rules, my protocol and my tasks without whining, and I'm allowed to change them whenever I like."],
    ['💸', 'Regular tributes', "Findom means my wallet is the point. You tribute regularly, you tribute within what you can actually afford, and you're honest when you can't. Spoilt girls get spoilt. That's the deal."],
    ['🗣️', 'Honesty', "Tell me the truth about your budget, your limits and your situation. Lying to me is the fastest way to get dropped. I can handle the truth. I can't handle a time-waster."],
    ['⏰', 'Respect my time', "I'm a busy, spoilt scouse princess. You don't pester, you don't spam, you don't demand replies. I'll talk to you when I want to, and being patient is part of serving."],
    ['📋', 'Do the tasks', "Daily tasks, advent tasks, lines, silly outfits, humiliating little jobs. You do them, you prove it, and you thank me for the privilege. Skipping them has consequences."],
    ['🚫', 'No time-wasters', "No \"hi babe\", no sob stories, no asking for freebies, no haggling, no tribute-and-ghost. Bored boys with empty wallets get blocked and laughed at."],
    ['⚖️', 'My rules, my way', "I own the rules. I decide who I accept, when I reject, and when I release. Applying is a request, not a right, and being accepted starts with a trial."],
];
$steps = [
    ['1', 'Read all of it', "Yes, all of it. If you skim this page I'll know, and so will your application."],
    ['2', 'Send your £40 initial tribute', "A £40 initial tribute is mandatory with every application. No tribute, no application. Send it on Throne before you submit."],
    ['3', 'Fill in the application', "Be honest, be detailed, and tick your kinks. The more I know, the more fun I can have with you."],
    ['4', 'Wait for me', "I read applications when I choose to. If you're accepted you start on trial and have to earn your place."],
];
$tips = [
    ['🔒', 'Kidslox (main pick, Android + iPhone)', "You install Kidslox on your phone and link it to my Kidslox parent account. From then on I control it remotely from my own phone: app blocking, daily limits, schedules, instant lock and optional location. You set it up yourself and can unlink or switch it off. It also has a content-monitoring add-on that can flag images, which I'd leave switched off."],
    ['🛡️', 'Qustodio (alternative, Android + iPhone)', "Same idea: you install it on your phone and link it to my parent account, and I manage screen time, app blocking, location and web filtering remotely from my phone. On Android it can also be protected so the app is harder to remove."],
    ['📲', 'Chastify (Android only)', "A chastity and keyholding app. You set up its Device Control on your Android phone and grant control to me as your keyholder. I then manage app blocks and screen-time rules remotely from my side."],
    ['✅', 'Vow or Kneel (both phones)', "Task, habit and reward trackers made for D/s. They don't control the phone, but they handle the daily tasks and check-ins, with consent and pausing built in."],
];
?>
    <header class="ap-hero">
        <p class="ap-kicker">✦ Applications are open ✦</p>
        <h1 class="ap-title">Become<br>my sub <span aria-hidden="true">👑</span></h1>
        <p class="ap-lead">So you want to be my subby bitch? Cute. Everybody wants a spoilt Scouse princess to worship. Very few are willing to do the work, spend the money and shut up while they do it.</p>
        <p class="ap-lead big">This is where you find out whether you're one of them.</p>
        <a class="ap-btn gold" href="#apply-form">APPLY NOW ⬇</a>
        <a class="ap-handbook" href="api/handbook.php" download>
            <span class="ap-hb-ic" aria-hidden="true">📖</span>
            <span class="ap-hb-tx"><b>Read my FREE Paypig Handbook first</b><i>£40 before you talk, no exceptions 😈 · free PDF, no login</i></span>
            <span class="ap-hb-dl" aria-hidden="true">⬇</span>
        </a>
    </header>

    <section class="ap-sec" aria-labelledby="apWhat">
        <h2 id="apWhat">What it takes to be my subby bitch</h2>
        <p class="ap-sub">Read this properly. It's not a menu, it's the standard.</p>
        <ul class="ap-cards">
<?php foreach ($rules as [$icon, $title, $text]): ?>
            <li class="ap-card"><span class="ap-ic" aria-hidden="true"><?= $icon ?></span><h3><?= e($title) ?></h3><p><?= e($text) ?></p></li>
<?php endforeach; ?>
        </ul>
    </section>

    <section class="ap-sec" aria-labelledby="apHow">
        <h2 id="apHow">How applying works</h2>
        <ol class="ap-steps">
<?php foreach ($steps as [$n, $title, $text]): ?>
            <li><span class="ap-n"><?= e($n) ?></span><div><h3><?= e($title) ?></h3><p><?= e($text) ?></p></div></li>
<?php endforeach; ?>
        </ol>
        <div class="ap-tribute">
            <p><strong>A £40 initial tribute is mandatory with every application.</strong> No tribute, no application. It's final and non-refundable, and it doesn't guarantee you a place, it just earns you the privilege of being considered. Only send what you can comfortably afford.</p>
            <a class="ap-btn gold" href="<?= e(APPLY_THRONE_INITIAL) ?>" target="_blank" rel="noopener">🎁 SEND £40 INITIAL TRIBUTE</a>
        </div>
    </section>

    <section class="ap-sec ap-safe" aria-labelledby="apSafe">
        <h2 id="apSafe">Limits &amp; safety 💗</h2>
        <ul class="ap-list">
            <li><strong>18+ only.</strong> No exceptions, no "nearly".</li>
            <li><strong>Everything is consensual.</strong> It's fantasy play between adults. You choose to be here and nobody can make you do anything.</li>
            <li><strong>Your limits are respected.</strong> Tell me your hard limits and a safeword in the form and I'll work with them. Not knowing yet is fine, just say so.</li>
            <li><strong>Stop anytime.</strong> You can pause or withdraw whenever you like, including from device monitoring. Say so and it ends.</li>
            <li><strong>Be financially sensible.</strong> Never tribute money you need for rent, bills, food or debts. A good sub looks after himself so he can keep serving.</li>
        </ul>
    </section>

    <section class="ap-sec" id="apply-form" aria-labelledby="apForm">
        <h2 id="apForm">The application</h2>
        <p class="ap-sub">Fields marked * are required. Be honest. I'll know if you're not.</p>
        <form class="ap-form" id="apForm2" novalidate>
            <fieldset class="ap-fs">
                <legend>About you</legend>
                <label class="ap-lab" for="apName">Name or handle *</label>
                <input class="ap-in" id="apName" name="name" type="text" maxlength="60" required autocomplete="nickname" placeholder="What should I call you?">
                <label class="ap-lab" for="apContact">X or other handle *</label>
                <input class="ap-in" id="apContact" name="contact" type="text" maxlength="100" required placeholder="@yourhandle">
                <label class="ap-lab" for="apCountry">Country / timezone *</label>
                <input class="ap-in" id="apCountry" name="country" type="text" maxlength="80" required placeholder="e.g. UK, GMT">
                <label class="ap-lab" for="apExp">Experience *</label>
                <select class="ap-in" id="apExp" name="experience" required>
                    <option value="">Choose one...</option>
<?php foreach (app_experience() as $k => $v): ?>
                    <option value="<?= e($k) ?>"><?= e($v) ?></option>
<?php endforeach; ?>
                </select>
                <label class="ap-lab" for="apBudget">What can you realistically tribute? *</label>
                <select class="ap-in" id="apBudget" name="budget" required>
                    <option value="">Choose one...</option>
<?php foreach (app_budgets() as $k => $v): ?>
                    <option value="<?= e($k) ?>"><?= e($v) ?></option>
<?php endforeach; ?>
                </select>
                <p class="ap-hint">Only what you can comfortably afford. Honest beats impressive.</p>
                <label class="ap-lab" for="apWhy">Why do you want to serve me? *</label>
                <textarea class="ap-in ap-ta" id="apWhy" name="why" maxlength="2000" rows="5" required placeholder="Be specific. What caught your eye, and what would you give me?"></textarea>
                <p class="ap-count"><span id="apWhyCount">0</span>/2000</p>
            </fieldset>

            <fieldset class="ap-fs">
                <legend>What are you into?</legend>
                <p class="ap-hint">Tick everything you're curious about or already love. Ticking is not a promise, it just helps me plan.</p>
                <div class="ap-chips" id="apChips">
<?php foreach (app_fetishes() as $k => $label): ?>
                    <label class="ap-chip"><input type="checkbox" name="fetishes[]" value="<?= e($k) ?>"><span><?= e($label) ?></span></label>
<?php endforeach; ?>
                </div>
                <label class="ap-lab" for="apOther">Anything else you're into?</label>
                <textarea class="ap-in ap-ta" id="apOther" name="other" maxlength="1500" rows="3" placeholder="Anything not on the list..."></textarea>
                <label class="ap-lab" for="apLimits">Hard limits</label>
                <textarea class="ap-in ap-ta" id="apLimits" name="limits" maxlength="1500" rows="3" placeholder="Things that are a firm no. If you don't know yet, say so."></textarea>
                <label class="ap-lab" for="apSafeword">Safeword</label>
                <input class="ap-in" id="apSafeword" name="safeword" type="text" maxlength="40" placeholder="Optional. e.g. a word that means stop">
            </fieldset>

            <fieldset class="ap-fs ap-mon">
                <legend>Device monitoring 📱 <span class="ap-opt">(opt-in)</span></legend>
                <p>I can keep an eye on your phone remotely, from my own phone: limits, blocked apps, who's allowed to spend what. It's completely optional, it only happens with your clear consent, and you can revoke it at any time. I'll never use hidden spyware or read your private messages.</p>
                <label class="ap-check"><input type="checkbox" id="apMon" name="monitoring" value="1"><span>Yes, I'd like to opt in to device monitoring.</span></label>
                <div class="ap-mon-body" id="apMonBody" hidden>
                    <label class="ap-lab" for="apDevice">Your phone</label>
                    <select class="ap-in" id="apDevice" name="device">
                        <option value="">Choose one...</option>
                        <option value="iphone">iPhone</option>
                        <option value="android">Android</option>
                        <option value="other">Something else</option>
                    </select>
                    <p class="ap-lab">What would you accept?</p>
                    <div class="ap-chips ap-chips-mon">
<?php foreach (app_monitor_options() as $k => $label): ?>
                        <label class="ap-chip"><input type="checkbox" name="mon_opts[]" value="<?= e($k) ?>"><span><?= e($label) ?></span></label>
<?php endforeach; ?>
                    </div>
                    <label class="ap-check"><input type="checkbox" id="apMonConsent" name="mon_consent" value="1"><span>I understand this is my choice and I can revoke it at any time.</span></label>
                </div>
                <details class="ap-det">
                    <summary>Which app should we use?</summary>
                    <p class="ap-hint">Whichever you pick, it should be visible on your phone, something you set up yourself and can switch off. Nothing hidden.</p>
                    <ul class="ap-apps">
<?php foreach ($tips as [$ic, $t, $d]): ?>
                        <li><span aria-hidden="true"><?= $ic ?></span><div><strong><?= e($t) ?></strong><p><?= e($d) ?></p></div></li>
<?php endforeach; ?>
                    </ul>
                    <p class="ap-hint">Heads up: Google Family Link is built for children and teens, and anyone 18 or over can switch it off without a parent's approval, so it won't work for this.</p>
                </details>
            </fieldset>

            <fieldset class="ap-fs">
                <legend>Final bits</legend>
                <p class="ap-hint ap-mandatory"><strong>A £40 initial tribute is mandatory. No tribute, no application.</strong> <a href="<?= e(APPLY_THRONE_INITIAL) ?>" target="_blank" rel="noopener">Send it on Throne 🎁</a></p>
                <label class="ap-check"><input type="checkbox" id="apTributed" name="tributed" value="1" required><span>I've sent my £40 initial tribute. *</span></label>
                <label class="ap-check"><input type="checkbox" id="apAdult" name="adult" value="1" required><span>I confirm I am 18 or over. *</span></label>
                <label class="ap-check"><input type="checkbox" id="apAgree" name="agree" value="1" required><span>I understand this is consensual fantasy play, I can stop anytime, and applying doesn't guarantee a place. *</span></label>
                <div class="ap-hp" aria-hidden="true"><label for="apWebsite">Leave empty</label><input id="apWebsite" name="website" type="text" tabindex="-1" autocomplete="off"></div>
                <p class="ap-err" id="apErr" role="alert" hidden></p>
                <button type="submit" class="ap-btn gold ap-send" id="apSend">SEND MY APPLICATION 💖</button>
            </fieldset>
        </form>

        <div class="ap-success" id="apSuccess" hidden role="status" tabindex="-1">
            <div class="ap-success-emoji" aria-hidden="true">👑💖✨</div>
            <h3>Application received</h3>
            <p>Good boy. Goddess Jorja will read your application when she's ready.</p>
            <a class="ap-btn gold" href="<?= e(APPLY_THRONE_INITIAL) ?>" target="_blank" rel="noopener">🎁 SEND £40 INITIAL TRIBUTE</a>
        </div>
    </section>

    <p class="ap-fine">18+ only. The £40 initial tribute is mandatory with every application, tributes are final, and everything here is consensual fantasy play; stop anytime. See the <a href="refund.html">refund policy</a>.</p>
    <script src="js/apply.js?v=2" defer></script>
<?php page_foot();
