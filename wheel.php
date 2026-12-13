<?php
// Wheel of Ruin 🎡 public. Fetish-mode spin wheel + shareable "MY FATE" card, all client-side (canvas). Consensual 18+ fantasy roleplay only.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

const WOR_THRONE = 'https://throne.com/worshipjorja/item/EA5E5353-6C4C-4023-8BE4-E9D401A2A579';

// [title, instruction, bailout £]
$modes = [
    ['id' => 'cuck', 'label' => 'Cuck / CEI', 'slices' => [
        ['Brutal CEI Clean-Up', 'Eat every last drop off your fingers while staring at my photo and thanking me for keeping you pathetic.', 10],
        ['Ruined Orgasm & Cry', 'Edge for 15 mins, ruin it with zero pleasure, lick up the mess and send £10.', 10],
        ['BBC Cuck Confession', "Write 'TOO SMALL FOR JORJA' across your chest, stare in the mirror and admit you'll never satisfy a real woman.", 10],
        ['Denied & Begging', 'Kneel naked staring at my page for 20 mins without touching once.', 10],
        ['Cuck Voice Note', "Record yourself admitting you love funding a girl who'd never touch you.", 10],
        ['Public Cuck Shame', "Post 'I am Worship Jorja's pathetic little cuck' tagging @WorshipJorja.", 10],
        ['72hr Denial Lock', 'Zero release for 72 hours: beg for permission + £10.', 10],
        ['Instant £10 Cuck Tax', 'Send £10 right now just for breathing the same air as me.', 10],
    ]],
    ['id' => 'hard', 'label' => 'Hardcore Humiliation', 'slices' => [
        ['Toilet Kneel & Beg', "Get on your knees next to the toilet for 10 mins, stare into the bowl where you belong, and chant 'I am Worship Jorja's worthless toy'.", 10],
        ['Scrub & Grovel', 'Grab a spare brush, scrub the toilet rim on your knees like the little cleaner you are. Wash your hands after, and never put it in your mouth.', 10],
        ['Sole Worship', "Get face-down on the floor and lick your own (clean!) shoe sole, pretending it's my dirty heel.", 10],
        ['Forehead Ownership', "Write 'JORJA'S BITCH' across your forehead in washable marker for the next 2 hours.", 10],
        ['Dog Mode', 'On all fours for 15 mins: bark every time you think about touching yourself.', 10],
        ['Humiliation Lines', "Write 'I am a pathetic loser who exists to fund Worship Jorja' 30 times by hand.", 10],
        ['Public Shame Post', 'Post your Fate Card tagging @WorshipJorja and call yourself a worthless mug.', 10],
        ['Instant £10 Loser Tax', "Send £10 right now for even thinking you're worth my time.", 10],
    ]],
    ['id' => 'sissy', 'label' => 'Sissy / Chastity', 'slices' => [
        ['Full Sissy Shame', "Put on panties and lipstick, kneel in front of the mirror and call yourself Jorja's pretty little sissy slut for 10 mins.", 10],
        ['72hr Cage Lock', 'Lock up for 72 hours straight + send £10 key tax.', 10],
        ['Ruined Sissy Clean-Up', 'Edge 15 mins, ruin it pathetically, and eat every drop like a good sissy.', 10],
        ['Sissy Begging Voice Note', 'Record a 20-second high-pitched begging voice note thanking me for ruining your manhood.', 10],
        ['Sissy Mantra x30', "Write 'I am Jorja's dumb little sissy toy' 30 times.", 10],
        ['Panty Kneel', 'Kneel in panties staring at my photos for 15 mins, hands behind your back.', 10],
        ['Denied Until Next Week', 'Zero release for 5 days + £10 obedience fee.', 10],
        ['Instant £10 Pink Tax', 'Send £10 to fund my pink wardrobe right now.', 10],
    ]],
    ['id' => 'foot', 'label' => 'Foot Boy', 'slices' => [
        ['15-Min Floor Worship', 'On your knees worshipping my feet pics for 15 mins straight, no touching.', 10],
        ['Clean My Heels Fantasy', "Kiss and lick your own (clean!) shoe for 2 mins, pretending you're licking dust off my heels.", 10],
        ['Pedicure Tax £10', 'Send £10 towards my fresh French tips right now.', 10],
        ['Beg Under My Soles', 'Reply to my latest post begging to be stepped on + £10 send.', 10],
        ['Edge To My Toes', 'Edge for 15 mins staring at my feet, ruin it, no satisfaction.', 10],
        ['Foot Boy Oath', "Post 'I belong face-down under @WorshipJorja's heels' tagging me.", 10],
        ['Floor Kisses x30', "Kiss the floor 30 times saying 'Thank you Worship Jorja' every time.", 10],
        ['Heel Fund £10', 'Send £10 right now to fund my next pair of heels.', 10],
    ]],
    ['id' => 'pay', 'label' => 'Paypig Drain', 'slices' => [
        ['Instant £10 Drain', 'Send £10 right now before I lose interest.', 10],
        ['£10 Coffee Tax', 'Fund my iced coffee, mug: £10 now.', 10],
        ['£10 Pretty Privilege', "Send £10 just because I'm out of your league.", 10],
        ['£10 + Public Thank You', 'Send £10 and post thanking @WorshipJorja for emptying your wallet.', 10],
        ['Double £10 Drain', "Hit my £10 Throne item TWICE right now, don't hesitate.", 10],
        ['£10 Lunch Tax', 'Cover my lunch, loser: £10 on Throne now.', 10],
        ['£10 Midnight Drain', "Send £10 right now and admit you're addicted to being broke.", 10],
        ['£10 Good Lil Toy Tax', 'Be a good lil toy and click pay: £10 now.', 10],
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
                <a class="wor-go wor-pay" id="worPay" href="<?= e(WOR_THRONE) ?>" target="_blank" rel="noopener noreferrer">Pay £10 Bailout on Throne 💸</a>
                <button type="button" class="wor-go" id="worDownload" disabled>⬇ Download My Fate Card (PNG)</button>
                <a class="wor-go alt" id="worShare" href="https://twitter.com/intent/tweet" target="_blank" rel="noopener noreferrer">🐦 Post My Fate &amp; Tag @WorshipJorja</a>
            </div>
            <p class="wor-note"><b>Download your card first, then attach it to your post!</b></p>
        </section>
    </div>

    <script type="application/json" id="worData"><?= json_encode($modes, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE) ?></script>
    <p class="wor-fine">18+ only. Consensual adult fantasy roleplay and findom play, always within your limits. Nobody is ever forced to do anything: skip any slice you don't fancy, stop whenever you like, and only ever spend what you can comfortably afford. Bailout tributes are optional and never owed. 💋 <a href="sub-id.php">Sub ID Card Generator →</a></p>
    <script src="js/wheel.js?v=3" defer></script>
<?php page_foot();
