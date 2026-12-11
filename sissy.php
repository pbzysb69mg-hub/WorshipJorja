<?php
// Sissy tab 🎀 public. Sissy Uniform Generator (Ellie's curated Amazon UK looks), name generator, dress-code dare spinner. All client-side.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

$A = 'https://www.amazon.co.uk/dp/';
// item = [name, url, isBoobs, image ASIN, role tag]
$BOOBS = ['Silicone Boobs (extra)', $A . 'B0F482BN8B', true, 'B0F482BN8B', 'Extra 🍒'];
$uniforms = [
    ['id' => 'cheer', 'name' => 'Pink Sissy Cheerleader', 'emoji' => '📣', 'colours' => ['pink'], 'tag' => 'Pink',
     'quip' => "Pom-poms optional, obedience mandatory. Give me a J-O-R-J-A, loser. 📣",
     'items' => [['Pink Silky Sleeveless Overall Cheer Bodycon Mini Dress', $A . 'B0CH7V35PW', false, 'B0CH7V35PW', 'Outfit'], ['Sissy Print Thigh-High Stockings', $A . 'B0HGY4WDVX', false, 'B0HGY4WDVX', 'Stockings'], ['Lolita Straight Ponytails Cosplay Wig', $A . 'B00JM8Z59C', false, 'B00JM8Z59C', 'Wig'], $BOOBS]],
    ['id' => 'uni', 'name' => 'Sissy University', 'emoji' => '🎓', 'colours' => ['pink'], 'tag' => 'Pink',
     'quip' => "Welcome to Sissy University, fresh meat. Tuition is paid to me, obviously. 🎓",
     'items' => [['Camisole, Bralette & Panties Loungewear Set', $A . 'B0DMNDY1Z2', false, 'B0DMNDY1Z2', 'Outfit'], ['Synthetic Cosplay Wig', $A . 'B0F8NZVQDT', false, 'B0F8NZVQDT', 'Wig'], ['Lingerie G-String', $A . 'B0GZK2BWPZ', false, 'B0GZK2BWPZ', 'Underwear'], $BOOBS]],
    ['id' => 'femboy', 'name' => 'Femboy', 'emoji' => '🦊', 'colours' => ['black'], 'tag' => 'Black',
     'quip' => "Cute little fox. Shame you're such a desperate one. 🦊",
     'items' => [["Men's Fox Cosplay Thong Lingerie Set", $A . 'B0H6JD3PY4', false, 'B0H6JD3PY4', 'Outfit'], ['Lingerie G-String', $A . 'B0GZK2BWPZ', false, 'B0GZK2BWPZ', 'Underwear'], $BOOBS]],
    ['id' => 'maid', 'name' => 'Sissy Maid', 'emoji' => '🧹', 'colours' => ['pink', 'black'], 'tag' => 'Pink or Black',
     'quip' => "On your knees, maid. My floors don't clean themselves, and neither does your wallet. 🧹",
     'items' => [['Patent Leather French Maid Uniform (Black)', $A . 'B0D22BVY3K', false, 'B0D22BVY3K', 'Outfit · Black'], ['Patent Leather French Maid Uniform (Pink)', 'https://amzn.eu/d/0ejfYH7h', false, 'B0D227LHPX', 'Outfit · Pink'], ['Unisex Thigh-High Sissy Stockings', $A . 'B0GT9JXM3W', false, 'B0GT9JXM3W', 'Stockings'], ['Lingerie G-String', $A . 'B0GZK2BWPZ', false, 'B0GZK2BWPZ', 'Underwear'], ['Blonde Cosplay Wig', $A . 'B0DBF7ZJ28', false, 'B0DBF7ZJ28', 'Wig'], $BOOBS]],
];
$allImgs = [];
foreach ($uniforms as $u) { foreach ($u['items'] as $it) { $allImgs[$it[3]] = true; } }

page_head('Sissy Uniform Generator 🎀', 'wide sissy-main', '<link rel="stylesheet" href="css/sissy.css?v=4">', [
    'index' => true,
    'path' => '/sissy.php',
    'title' => 'Sissy Uniform Generator 🎀 | Worship Jorja',
    'description' => "Worship Jorja's Sissy Uniform Generator. Pick pink, black or let Jorja choose, and get your sissy uniform with links to buy. Plus a sissy name generator and dress-code dares. 18+.",
]);

function sissy_img(string $asin, string $alt, bool $eager = false): string {
    return '<img src="images/sissy/' . e($asin) . '.webp" alt="' . e($alt) . '" width="450" height="450" loading="' . ($eager ? 'eager' : 'lazy') . '" decoding="async">';
}

function sissy_card(array $u, bool $all): void { ?>
        <article class="sy-uniform<?= $all ? '' : ' sy-result' ?>" data-id="<?= e($u['id']) ?>">
            <p class="sy-tag"><?= e($u['tag']) ?></p>
            <h3 class="sy-uname"><span aria-hidden="true"><?= $u['emoji'] ?></span> <?= e($u['name']) ?></h3>
            <p class="sy-quip"><?= e($u['quip']) ?></p>
            <ul class="sy-items">
            <?php foreach ($u['items'] as $it): ?>
                <li<?= $it[2] ? ' class="sy-boobs"' : '' ?>>
                    <a href="<?= e($it[1]) ?>" target="_blank" rel="noopener noreferrer">
                        <span class="sy-pic"><?= sissy_img($it[3], $it[0]) ?><span class="sy-role"><?= e($it[4]) ?></span></span>
                        <span class="sy-iname"><?= e($it[0]) ?></span>
                        <span class="sy-buy">Buy on Amazon →</span>
                    </a>
                </li>
            <?php endforeach; ?>
            </ul>
        </article>
<?php }
?>
    <header class="sy-hero">
        <p class="sy-kicker">✦ Jorja's Dressing Room ✦</p>
        <h1>Sissy<br>Uniform Generator <span aria-hidden="true">🎀</span></h1>
        <p class="sy-sub">Pick your colour, let me dress you, then go and buy it like the obedient little thing you are. 💅</p>
    </header>

    <aside class="sy-mandatory" aria-labelledby="syMandTitle">
        <p class="sy-mand-badge">🎀 HOUSE RULE 🎀</p>
        <h2 id="syMandTitle">Uniform Is Mandatory for Serving Sissies</h2>
        <p>If you want to serve me as a sissy, you dress the part, babe. No lazy hoodies, no boring boy clothes, not when you're on your knees for me or sending your tribute. Pick your uniform from the generator below, put it on properly, and look exactly how I expect. Anything less and you're not serving, you're just embarrassing yourself. 💅</p>
    </aside>

    <a class="sy-manual" href="freebies.php">
        <span class="sy-manual-icon" aria-hidden="true">📖</span>
        <span class="sy-manual-txt"><b>Jorja's Sissy Manual 🎀</b><small>Uniform, makeup, etiquette &amp; 7 days of sissy training. Members only, free to download.</small></span>
        <span class="sy-manual-btn">Download Jorja's Sissy Manual FREE on the Freebies page →</span>
    </a>

    <section class="sy-panel" aria-labelledby="syGenTitle">
        <h2 id="syGenTitle">1. Pick your colour</h2>
        <div class="sy-colours" role="radiogroup" aria-label="Uniform colour">
            <button type="button" class="sy-colour pink is-on" role="radio" aria-checked="true" data-colour="pink">💖 Pink</button>
            <button type="button" class="sy-colour black" role="radio" aria-checked="false" data-colour="black">🖤 Black</button>
            <button type="button" class="sy-colour surprise" role="radio" aria-checked="false" data-colour="surprise">🎲 Surprise Me<span>Let Jorja pick</span></button>
        </div>
        <label class="sy-toggle"><input type="checkbox" id="syBoobs" checked> <span class="sy-switch" aria-hidden="true"></span> <span>Include Silicone Boobs 🍒 <em>(Recommended)</em></span></label>
        <button type="button" class="sy-go" id="syGen">✨ GENERATE MY UNIFORM ✨</button>
        <div class="sy-stage" id="syStage" hidden aria-hidden="true">
            <div class="sy-reels">
            <?php for ($r = 0; $r < 4; $r++): $k = array_keys($allImgs); $a = $k[$r * 3 % count($k)]; ?>
                <div class="sy-reel"><img src="images/sissy/<?= e($a) ?>.webp" alt="" width="450" height="450" decoding="async"></div>
            <?php endfor; ?>
            </div>
            <p class="sy-spin" id="sySpin">Jorja is dressing you... 💅</p>
        </div>
        <p class="sy-sr" id="syLive" role="status" aria-live="polite"></p>
        <div id="syOut" aria-live="polite"></div>
        <div class="sy-after" id="syAfter" hidden>
            <button type="button" class="sy-again" id="syAgain">🎰 Spin Again</button>
            <a class="sy-again ghost" href="#syAll">👀 See all 4 uniforms</a>
        </div>
        <noscript><p class="sy-note">Turn on JavaScript to spin the generator, or just browse all 4 uniforms below.</p></noscript>
    </section>

    <section class="sy-all" id="syAll" aria-labelledby="syAllTitle">
        <h2 id="syAllTitle">All 4 Uniforms 👗</h2>
        <p class="sy-note">Tap any item to open it on Amazon UK. Sizes and colours are picked on Amazon.</p>
        <div class="sy-grid">
        <?php foreach ($uniforms as $u) sissy_card($u, true); ?>
        </div>
    </section>

    <section class="sy-two">
        <div class="sy-panel" aria-labelledby="syNameTitle">
            <h2 id="syNameTitle">Sissy Name Generator 💄</h2>
            <p class="sy-note">You don't get to pick your name. I do.</p>
            <p class="sy-nameout" id="syNameOut" aria-live="polite">???</p>
            <button type="button" class="sy-go sm" id="syNameBtn">💋 NAME ME, JORJA</button>
        </div>
        <div class="sy-panel" aria-labelledby="syDareTitle">
            <h2 id="syDareTitle">Dress-Code Dare Spinner 🎡</h2>
            <p class="sy-note">Spin for your task once your uniform arrives.</p>
            <div class="sy-wheel" id="syWheel" aria-hidden="true">🎀</div>
            <p class="sy-dareout" id="syDareOut" aria-live="polite">Ready when you are, princess.</p>
            <button type="button" class="sy-go sm" id="syDareBtn">🎡 SPIN THE DARE</button>
        </div>
    </section>

    <section class="sy-panel sy-rules" aria-labelledby="syRulesTitle">
        <h2 id="syRulesTitle">Jorja's Sissy Rules 👑</h2>
        <ol>
            <li>The uniform is worn properly, or not at all. Half-dressed is for amateurs.</li>
            <li>Kneel when you're dressed. Always.</li>
            <li>No faces in pics. I don't want your face, I want your submission.</li>
            <li>Every uniform comes with a thank-you tribute. Manners cost money, babe.</li>
            <li>Only ever spend what you can comfortably afford. Broke sissies are no fun.</li>
        </ol>
        <div class="sy-cta">
            <a class="sy-go sm" href="kneeling-wall.php">🧎 SHOW JORJA ON THE KNEELING WALL</a>
            <a class="sy-go sm gold" href="https://throne.com/worshipjorja" target="_blank" rel="noopener noreferrer">🎁 TRIBUTE ON THRONE</a>
        </div>
        <p class="sy-fine">18+ only. Amazon links open Amazon UK in a new tab. Fantasy dress-up play only, always within your limits.</p>
    </section>
    <script src="js/sissy.js?v=3" defer></script>
<?php page_foot();
