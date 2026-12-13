<?php
// Install guide: save Worship Jorja to your home screen (installable web app). Public, static content.
declare(strict_types=1);
require __DIR__ . '/private/lib.php';
require __DIR__ . '/private/layout.php';

page_head('Get the App 🎀', 'wide app-main', '<link rel="stylesheet" href="css/pwa.css?v=1">', [
    'path' => '/app.php',
    'title' => 'Get the WorshipJorja App 🎀 • Worship Jorja',
    'description' => 'Save Worship Jorja to your home screen. Step-by-step for iPhone and Android. 18+.',
    'index' => true,
]);

$share = '<svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="#6cb6ff" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3v12"/><path d="M8 7l4-4 4 4"/><path d="M5 12v8h14v-8"/></svg>';
$plus = '<svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="#ffe3f0" stroke-width="2.2"><rect x="3" y="3" width="18" height="18" rx="4"/><path d="M12 8v8M8 12h8"/></svg>';

// Phone screen pieces
$page = '<div class="mk-page"><div class="mk-logo">WORSHIP JORJA</div><div class="mk-pic"></div><div class="mk-bar"></div><div class="mk-bar s"></div><div class="mk-bar"></div></div>';
$home = '<div class="mk-wall"></div><div class="mk-time">9:41</div><div class="mk-grid">'
      . '<div class="mk-app"><i></i><b>Photos</b></div><div class="mk-app"><i></i><b>Music</b></div><div class="mk-app wj"><i></i><b>WorshipJorja</b></div><div class="mk-app"><i></i><b>Mail</b></div>'
      . '<div class="mk-app"><i></i><b>Notes</b></div><div class="mk-app"><i></i><b>Clock</b></div><div class="mk-app"><i></i><b>Maps</b></div><div class="mk-app"><i></i><b>Files</b></div></div><div class="mk-dock"></div>';
?>
    <div class="app-hero">
        <img src="images/app/icon-192.png" alt="WorshipJorja app icon" width="120" height="120">
        <div><span class="app-kicker">📲 NEW · WORSHIPJORJA APP</span></div>
        <h1>Get the WorshipJorja app 🎀</h1>
        <p class="app-lead">Save me to your home screen, toy. I want to live on your phone. One tap on my pink WJ icon and you're straight back in front of me, full screen, no digging through tabs. It's free, it's instant, and there's nothing to download from a store.</p>
        <div class="app-install" id="appInstallWrap" hidden><button type="button" class="st-btn" id="appInstallBtn" style="display:inline-block;width:auto;padding:14px 30px">INSTALL THE APP 📲</button></div>
    </div>

    <div class="app-tabs" role="tablist">
        <button type="button" class="app-tab" role="tab" id="tabIos" aria-controls="stepsIos" aria-selected="true"> IPHONE 🍎</button>
        <button type="button" class="app-tab" role="tab" id="tabAnd" aria-controls="stepsAnd" aria-selected="false">ANDROID 🤖</button>
    </div>

    <!-- iPhone -->
    <div class="app-steps" id="stepsIos" role="tabpanel" aria-labelledby="tabIos">
        <div class="app-step">
            <span class="app-num">1</span>
            <h3>Open me in Safari</h3>
            <p>Go to <b>worshipjorja.co.uk</b> in Safari, then tap the <b>Share</b> button at the bottom.</p>
            <div class="mk"><div class="mk-s"><div class="mk-notch"></div><?= $page ?>
                <div class="mk-url"><span>worshipjorja.co.uk</span><?= $share ?></div>
                <span class="mk-pulse" style="right:2px;bottom:8px"></span>
            </div></div>
        </div>
        <div class="app-step">
            <span class="app-num">2</span>
            <h3>Add to Home Screen</h3>
            <p>Scroll down the Share menu and tap <b>Add to Home Screen</b>.</p>
            <div class="mk"><div class="mk-s"><div class="mk-notch"></div><?= $page ?><div class="mk-dim"></div>
                <div class="mk-sheet">
                    <div class="mk-row"><span>Copy</span><span>⧉</span></div>
                    <div class="mk-row"><span>Add to Favourites</span><span>☆</span></div>
                    <div class="mk-row hl"><span>Add to Home Screen</span><?= $plus ?></div>
                    <div class="mk-row"><span>Find on Page</span><span>⌕</span></div>
                </div>
            </div></div>
        </div>
        <div class="app-step">
            <span class="app-num">3</span>
            <h3>Tap Add. Done, toy.</h3>
            <p>Tap <b>Add</b> top right. My WJ icon is now on your home screen, right where you belong.</p>
            <div class="mk"><div class="mk-s"><div class="mk-notch"></div><?= $home ?></div></div>
        </div>
    </div>

    <!-- Android -->
    <div class="app-steps" id="stepsAnd" role="tabpanel" aria-labelledby="tabAnd" hidden>
        <div class="app-step">
            <span class="app-num">1</span>
            <h3>Open me in Chrome</h3>
            <p>Go to <b>worshipjorja.co.uk</b> in Chrome. If you see an <b>Install</b> button, tap it. If not, tap the <b>⋮</b> menu top right.</p>
            <div class="mk mk-and"><div class="mk-s"><div class="mk-notch"></div>
                <div class="mk-url top"><span>worshipjorja.co.uk</span><span style="font-size:12px;line-height:1">⋮</span></div>
                <div class="mk-page" style="padding-top:62px"><div class="mk-logo">WORSHIP JORJA</div><div class="mk-pic"></div><div class="mk-bar"></div><div class="mk-bar s"></div></div>
                <span class="mk-pulse" style="right:-1px;top:22px"></span>
            </div></div>
        </div>
        <div class="app-step">
            <span class="app-num">2</span>
            <h3>Install app</h3>
            <p>Tap <b>Install app</b> (or <b>Add to Home screen</b>), then confirm <b>Install</b>.</p>
            <div class="mk mk-and"><div class="mk-s"><div class="mk-notch"></div>
                <div class="mk-url top"><span>worshipjorja.co.uk</span><span style="font-size:12px;line-height:1">⋮</span></div>
                <div class="mk-page" style="padding-top:62px"><div class="mk-logo">WORSHIP JORJA</div><div class="mk-pic"></div><div class="mk-bar"></div></div>
                <div class="mk-menu">
                    <div class="mk-row"><span>New tab</span></div>
                    <div class="mk-row"><span>History</span></div>
                    <div class="mk-row hl"><span>Install app</span><span>⤓</span></div>
                    <div class="mk-row"><span>Settings</span></div>
                </div>
            </div></div>
        </div>
        <div class="app-step">
            <span class="app-num">3</span>
            <h3>I'm on your phone</h3>
            <p>My WJ icon lands on your home screen. Tap it whenever you need reminding who owns you.</p>
            <div class="mk mk-and"><div class="mk-s"><div class="mk-notch"></div><?= str_replace('9:41', '21:41', $home) ?></div></div>
        </div>
    </div>

    <p class="app-note">Free, no app store needed. Your login, messages and tributes work exactly the same inside the app.<br>18+ only. Consensual fantasy play.</p>

    <script>
    (function () {
      var ti = document.getElementById('tabIos'), ta = document.getElementById('tabAnd');
      var si = document.getElementById('stepsIos'), sa = document.getElementById('stepsAnd');
      function pick(ios) {
        ti.setAttribute('aria-selected', ios ? 'true' : 'false'); ta.setAttribute('aria-selected', ios ? 'false' : 'true');
        si.hidden = !ios; sa.hidden = ios;
      }
      ti.addEventListener('click', function () { pick(true); });
      ta.addEventListener('click', function () { pick(false); });
      if (/Android/i.test(navigator.userAgent)) pick(false);
      function wire() {
        if (!window.wjInstallPrompt) return;
        document.getElementById('appInstallWrap').hidden = false;
      }
      document.getElementById('appInstallBtn').addEventListener('click', function () {
        var p = window.wjInstallPrompt; if (!p) return;
        p.prompt();
        p.userChoice.then(function () { window.wjInstallPrompt = null; document.getElementById('appInstallWrap').hidden = true; }).catch(function () {});
      });
      document.addEventListener('wj-install-available', wire);
      wire();
    })();
    </script>
<?php page_foot();
