<?php
// Wheel of Ruin 🎡 public. Fetish-mode spin wheel + shareable "MY FATE" card, all client-side (canvas). Consensual 18+ fantasy roleplay only.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

const WOR_THRONE = 'https://throne.com/worshipjorja';

// [title, instruction, bailout £]
$modes = [
    ['id' => 'cuck', 'label' => 'Cuck / CEI', 'slices' => [
        ['CEI Clean-Up Duty', 'Eat every drop off your own fingers while staring at my pic.', 45],
        ['Ruined & Pathetic', 'Ruin your orgasm on the edge, zero touch for 2 mins, then send £25.', 50],
        ['BBC Reality Check', "Write 'NOT ENOUGH' on your chest & send £30 tribute.", 55],
        ['Cuck Hold & Beg', 'Kneel for 10 mins staring at my page without touching.', 35],
        ['Double Tribute Cuck', 'Send £40 right now and thank me for taking your money.', 65],
        ['CEI + Confession', "Cum-eating clean-up + post 'I am Worship Jorja's pathetic cuck'.", 60],
        ['Locked & Denied', 'No release for 48 hours + £25 denial tax.', 50],
        ['Clear a Throne Gift', 'Go clear any £35+ item off my Throne right now.', 60],
    ]],
    ['id' => 'hard', 'label' => 'Hardcore Humiliation', 'slices' => [
        ['Toilet Brush Dare', 'Grab a spare toothbrush & scrub the toilet rim for 10 secs, like the filthy little cleaner you are. Wash your hands after, and never put it in your mouth.', 50],
        ['Dirty Sole Lick', "Kiss & lick the sole of your own (clean!) trainer, pretending it's my heel.", 40],
        ['Forehead Branding', "Write 'JORJA'S TOY' on your forehead in washable marker for 1 hour.", 45],
        ['Dog Bowl Kneel', 'Kneel on the floor for 15 mins & bark on a voice note.', 35],
        ['Slap & Thank Me', "5 firm slaps to your own face (never hard enough to hurt), say 'Thank you Worship Jorja'.", 40],
        ['Floor Worship', 'Kiss the floor 20 times & send £25 humiliation tax.', 45],
        ['Public Loser Post', "Post 'I just got ruined by @WorshipJorja's Wheel of Ruin'.", 35],
        ['Emptied Pockets', "Send £50 right now for even thinking you're worth my time.", 75],
    ]],
    ['id' => 'sissy', 'label' => 'Sissy / Chastity', 'slices' => [
        ['Panties & Lipstick', 'Put on panties/lipstick & kneel for 15 mins.', 40],
        ['48hr Cage Lock', 'Stay locked 48 hours + send £25 key fee.', 55],
        ['Ruined Sissy Edge', 'Edge 15 mins, ruin it, clean up every drop.', 50],
        ['Sissy Lines x25', "Write 'I am Jorja's pretty little sissy toy' 25 times.", 30],
        ['Sissy Tax £35', 'Send £35 pink wardrobe tax right now.', 55],
        ['High-Pitched Beg', 'Record a 15-sec begging voice note in a sissy voice.', 40],
        ['Denied Until Sunday', 'Zero touch until Sunday night + £20 fee.', 45],
        ['Throne Pink Tribute', 'Clear a cute pink item off my Throne.', 50],
    ]],
    ['id' => 'foot', 'label' => 'Foot Boy', 'slices' => [
        ['10-Min Foot Worship', 'Kneel in front of my feet pics for 10 mins straight.', 30],
        ['Pedicure Tax £35', 'Pay for my fresh French tips right now.', 55],
        ['Shoe Worship', "Kiss & lick your own (clean!) shoe, pretending it's my heel.", 40],
        ['Barefoot Begging', "Send £25 + reply 'Please let me worship your soles'.", 45],
        ['Heel Tribute £40', 'Fund my next pair of heels: £40, send now.', 65],
        ['Foot Boy Oath', "Post 'I belong under @WorshipJorja's heels'.", 35],
        ['Edge to My Toes', 'Edge for 10 mins to my feet pics, zero release.', 40],
        ['Throne Shoe Fund', 'Clear a £30+ item off my Throne.', 55],
    ]],
    ['id' => 'pay', 'label' => 'Paypig Drain', 'slices' => [
        ['Coffee Tax £20', 'Send £20 right now before I get bored.', 35],
        ['Lunch Reimburse £35', 'Cover my lunch today, mug.', 55],
        ['Double Your Last Send', 'Match your last tribute x2 right now.', 75],
        ['Throne Clearout £40+', 'Go clear a £40+ item off my Throne.', 65],
        ['Pretty Privilege £50', 'Send £50 just because I exist.', 80],
        ['Random Number Drain', 'Send your age in £ right now.', 60],
        ['Midnight Tax £30', "Send £30 & say 'Thank you for draining me'.", 50],
        ['VIP Loser Tax £75', 'Big boy drain: £75 on Throne or LoyalFans.', 100],
    ]],
];

page_head('Wheel of Ruin 🎡', 'wide wor-main', '<link rel="stylesheet" href="css/wheel.css?v=1">', [
    'index' => true,
    'path' => '/wheel.php',
    'title' => 'Wheel of Ruin 🎡 | Worship Jorja',
    'description' => "Worship Jorja's Wheel of Ruin. Pick your fetish, spin the wheel, and take your punishment like a good lil toy, or pay the bailout tribute. 18+.",
]);
?>
    <header class="wor-hero">
        <p class="wor-kicker">✦ Worship Jorja Presents ✦</p>
        <h1>Wheel of<br>Ruin <span aria-hidden="true">🎡</span></h1>
        <p class="wor-sub">Pick your fetish, spin the wheel, and take your punishment like a good lil toy. Too scared? Pay the bailout tribute. 💅</p>
    </header>

    <section class="wor-panel wor-setup" aria-labelledby="worModeTitle">
        <h2 id="worModeTitle">1. Pick Your Poison 😈</h2>
        <div class="wor-tabs" role="tablist" aria-label="Fetish mode">
        <?php foreach ($modes as $i => $m): ?>
            <button type="button" class="wor-tab<?= $i === 0 ? ' is-on' : '' ?>" role="tab" aria-selected="<?= $i === 0 ? 'true' : 'false' ?>" data-mode="<?= e($m['id']) ?>"><?= e($m['label']) ?></button>
        <?php endforeach; ?>
        </div>
        <label class="wor-label" for="worName">2. Your X @handle <em>(optional, gets printed on your Fate Card)</em></label>
        <input type="text" id="worName" class="wor-input" maxlength="24" placeholder="@loser_sub" autocomplete="off" autocapitalize="off" spellcheck="false">
    </section>

    <div class="wor-layout">
        <section class="wor-panel wor-wheelpanel" aria-labelledby="worWheelTitle">
            <h2 id="worWheelTitle">3. Spin It 🎡</h2>
            <div class="wor-wheelwrap"><canvas id="worWheel" width="900" height="900" role="img" aria-label="Wheel of Ruin with eight punishment slices"></canvas></div>
            <button type="button" class="wor-go wor-spin" id="worSpin">🎡 SPIN THE WHEEL</button>
            <p class="wor-note" id="worStatus" aria-live="polite">Pick a mode, then spin. No re-spins without a tribute.</p>
        </section>

        <section class="wor-panel wor-result" aria-labelledby="worResTitle">
            <h2 id="worResTitle">Your Fate 🔥</h2>
            <div class="wor-empty" id="worEmpty">Spin the wheel and your fate lands here, loser. 💋</div>
            <div class="wor-fate" id="worFate" hidden>
                <span class="wor-badge" id="worBadge"></span>
                <h3 class="wor-fatetitle" id="worFateTitle"></h3>
                <p class="wor-fatetext" id="worFateText"></p>
                <p class="wor-bail">BAILOUT TRIBUTE: <b id="worBailAmt">£0</b></p>
                <div class="wor-canvaswrap"><canvas id="worCard" width="1200" height="750" role="img" aria-label="Your Wheel of Ruin Fate Card preview"></canvas></div>
            </div>
            <div class="wor-actions">
                <a class="wor-go wor-pay" id="worPay" href="<?= e(WOR_THRONE) ?>" target="_blank" rel="noopener noreferrer">Pay Bailout Tribute on Throne 💸</a>
                <button type="button" class="wor-go" id="worDownload" disabled>⬇ Download My Fate Card (PNG)</button>
                <a class="wor-go alt" id="worShare" href="https://twitter.com/intent/tweet" target="_blank" rel="noopener noreferrer">🐦 Post My Fate &amp; Tag @WorshipJorja</a>
            </div>
            <p class="wor-note"><b>Download your card first, then attach it to your post!</b></p>
        </section>
    </div>

    <script type="application/json" id="worData"><?= json_encode($modes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
    <p class="wor-fine">18+ only. Consensual adult fantasy roleplay and findom play, always within your limits. Nobody is ever forced to do anything: skip any slice you don't fancy, stop whenever you like, and only ever spend what you can comfortably afford. Bailout tributes are optional and never owed. 💋 <a href="sub-id.php">Sub ID Card Generator →</a></p>
    <script src="js/wheel.js?v=2" defer></script>
<?php page_foot();
