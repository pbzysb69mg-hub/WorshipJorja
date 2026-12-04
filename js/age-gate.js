(function (global) {
    var AGE_GATE_KEY = 'worshipjorja-18plus';
    var GATE_HTML =
        '<div id="ageGate" role="dialog" aria-modal="true" aria-labelledby="ageGateHeading" aria-describedby="ageGateText">' +
        '    <div class="age-gate-card">' +
        '        <div class="age-gate-brand">WORSHIP JORJA</div>' +
        '        <h1 id="ageGateHeading">18+ only</h1>' +
        '        <p id="ageGateText">This site contains adult content intended only for adults aged 18 or over. By entering you confirm you are 18 or over and that viewing adult content is legal where you are.</p>' +
        '        <div class="age-gate-actions">' +
        '            <button type="button" id="ageGateEnter" class="btn btn-pink" onclick="enterAgeGate()">I\'m 18 or over, enter</button>' +
        '            <button type="button" id="ageGateLeave" class="btn btn-secondary" onclick="leaveAgeGate()">I\'m under 18, leave</button>' +
        '        </div>' +
        '    </div>' +
        '</div>';

    function isAgeVerified() {
        try { return sessionStorage.getItem(AGE_GATE_KEY) === '1'; } catch (e) { return false; }
    }

    function ensureAgeGate() {
        if (document.body && !document.getElementById('ageGate')) {
            document.body.insertAdjacentHTML('afterbegin', GATE_HTML);
        }
    }

    function setSiteInert(inert) {
        document.querySelectorAll('body > *:not(#ageGate)').forEach(function (el) {
            el.inert = inert;
        });
    }

    function syncAgeGate() {
        ensureAgeGate();
        if (isAgeVerified()) {
            document.documentElement.classList.remove('age-gated');
            setSiteInert(false);
        } else {
            document.documentElement.classList.add('age-gated');
            setSiteInert(true);
            var enter = document.getElementById('ageGateEnter');
            if (enter) enter.focus();
        }
    }

    function enterAgeGate() {
        try { sessionStorage.setItem(AGE_GATE_KEY, '1'); } catch (e) {}
        syncAgeGate();
    }

    function leaveAgeGate() {
        window.location.replace('https://www.google.com/');
    }

    global.isAgeVerified = isAgeVerified;
    global.syncAgeGate = syncAgeGate;
    global.enterAgeGate = enterAgeGate;
    global.leaveAgeGate = leaveAgeGate;

    function boot() {
        ensureAgeGate();
        syncAgeGate();
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', boot);
    } else {
        boot();
    }
})(window);
