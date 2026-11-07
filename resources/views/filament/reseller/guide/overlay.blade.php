{{--
    The portal's video guide (ResellerPanelProvider::guideOverlay(), App\Support\ResellerPortalGuide, owner request 2026-11-09):
    a player that plays the guide steps on drawn copies of the portal's screens, and -- once, for a new reseller -- a
    welcome pop-up that offers the one-minute overview. The Guide buttons in the page headers ask this player for
    one page's steps. $steps = every step (translated), $showWelcome, $name, $seenUrl, $currency.
--}}
@php
    $config = [
        'steps' => $steps,
        'showWelcome' => $showWelcome,
        'seenUrl' => $seenUrl,
        'csrf' => csrf_token(),
        'dur' => ['overview' => \App\Support\ResellerPortalGuide::OVERVIEW_STEP_MS, 'page' => \App\Support\ResellerPortalGuide::PAGE_STEP_MS],
        'text' => [
            'overview' => __('One-minute overview'),
            'guide' => __('Guide: :page', ['page' => ':page']),
            'step' => __('Step :current of :total', ['current' => ':current', 'total' => ':total']),
            'pages' => collect(\App\Support\ResellerPortalGuide::pageKeys())->mapWithKeys(fn (string $key): array => [$key => \App\Support\ResellerPortalGuide::pageTitle($key)])->all(),
        ],
    ];
@endphp
<div class="rg" data-rg-root>
    <script type="application/json" data-rg-config>{!! json_encode($config, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
    @include('filament.reseller.guide.scenes', ['currency' => $currency])

    @if ($showWelcome)
        <div class="rg-modal" data-rg-welcome role="dialog" aria-modal="true" aria-labelledby="rg-welcome-title" hidden>
            <div class="rg-dialog rg-welcome">
                <div class="rg-mark">{{ \Illuminate\Support\Str::of($name)->substr(0, 2)->upper() }}</div>
                <h2 id="rg-welcome-title">{{ __('Welcome, :name!', ['name' => $name]) }}</h2>
                <p>{{ __('A one-minute video shows the whole portal: setting up your store, placing an order, and withdrawing your earnings.') }}</p>
                <p class="rg-hint">{{ __('Every page also has a Guide button at the top. Press it any time to watch that task again.') }}</p>
                <button type="button" class="rg-primary" data-rg-welcome-watch>▶ {{ __('Watch the video (1 minute)') }}</button>
                <button type="button" class="rg-link" data-rg-welcome-skip>{{ __('Skip for now') }}</button>
            </div>
        </div>
    @endif

    <div class="rg-modal" data-rg-player role="dialog" aria-modal="true" aria-labelledby="rg-player-title" hidden>
        <div class="rg-dialog rg-player">
            <div class="rg-head">
                <b id="rg-player-title" data-rg-title></b>
                <button type="button" class="rg-x" data-rg-close aria-label="{{ __('Close') }}">✕</button>
            </div>
            <div class="rg-stage" data-rg-stage>
                <div class="rg-fit" data-rg-fit>
                    <div class="rg-phone"><div class="rg-screen" data-rg-screen></div></div>
                </div>
            </div>
            <div class="rg-bar" data-rg-bar></div>
            <div class="rg-ctrl">
                <button type="button" data-rg-prev aria-label="{{ __('Previous') }}">←</button>
                <button type="button" class="rg-primary" data-rg-play></button>
                <button type="button" data-rg-next aria-label="{{ __('Next') }}">→</button>
            </div>
            <div class="rg-count" data-rg-count aria-live="polite"></div>
        </div>
    </div>
</div>
<script>
(function () {
    var root = document.querySelector('[data-rg-root]');
    if (!root || root.__rg) { return; }
    root.__rg = true;

    var cfg = JSON.parse(root.querySelector('[data-rg-config]').textContent);
    var q = function (sel, ctx) { return (ctx || root).querySelector(sel); };
    var player = q('[data-rg-player]'), welcome = q('[data-rg-welcome]');
    var screenEl = q('[data-rg-screen]'), fit = q('[data-rg-fit]'), stage = q('[data-rg-stage]');
    var barEl = q('[data-rg-bar]'), playBtn = q('[data-rg-play]'), countEl = q('[data-rg-count]');
    var reduce = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var labels = { play: '▶', pause: '❚❚', replay: '↻' };

    var list = [], idx = 0, playing = false, dur = 3000, timers = [], autoT = null, opener = null, mode = 'page';
    var spot = document.createElement('div'); spot.className = 'rg-spot';
    var tap = document.createElement('div'); tap.className = 'rg-tap';
    var note = document.createElement('div'); note.className = 'rg-note';

    function later(fn, ms) { timers.push(setTimeout(fn, ms)); }
    function clearTimers() { timers.forEach(clearTimeout); timers = []; }

    /* what happens on a screen when its step plays */
    function typeIn(names, gap) {
        names.forEach(function (n, k) {
            later(function () { var e = q('[data-rg-type="' + n + '"]', screenEl); if (e) { e.classList.add('go'); var h = e.parentNode.querySelector('[data-rg-hint]'); if (h) { h.style.display = 'none'; } } }, k * gap);
        });
    }
    function swapValues(key) {
        var list = screenEl.querySelectorAll('[data-rg-' + key + ']');
        for (var k = 0; k < list.length; k++) { list[k].textContent = list[k].getAttribute('data-rg-' + key); }
    }
    var ACT = {
        'type-name': function () { typeIn(['name'], 0); },
        'type-customer': function () { typeIn(['c1', 'c2', 'c3'], 450); },
        'type-search': function () { typeIn(['s1'], 0); },
        'show-fraud': function () { var f = q('[data-rg-fraud]', screenEl); if (f) { f.style.visibility = 'visible'; } },
        'type-fraud': function () { typeIn(['f1'], 0); },
        'type-payout': function () { typeIn(['p1'], 0); },
        'type-withdraw': function () { typeIn(['w1'], 0); },
        'switch-on': function () { var s = q('#rg-sw0', screenEl); if (s) { s.classList.add('on'); } var p = q('#rg-p0 [data-rg-profit]', screenEl); if (p) { p.style.visibility = 'visible'; } },
        'set-qty': function () { var e = q('[data-rg-qty]', screenEl); if (e) { e.textContent = '2'; } },
        'set-price': function () { swapValues('v1'); },
        'pick-percent': function () { swapValues('v2'); var c = q('[data-rg-pc20]', screenEl); if (c) { c.classList.add('sel'); } }
    };
    var PRE = {
        'pick-percent': function () { swapValues('v1'); },
        'show-profit': function () { [0, 1].forEach(function (k) { var s = q('#rg-sw' + k, screenEl), p = q('#rg-p' + k + ' [data-rg-profit]', screenEl); if (s) { s.classList.add('on'); } if (p) { p.style.visibility = 'visible'; } }); }
    };

    function sceneNode(name) {
        var t = q('template[data-rg-scene="' + name + '"]');
        return t ? t.content.cloneNode(true) : document.createDocumentFragment();
    }
    function scale() { var k = screenEl.getBoundingClientRect().width / (screenEl.offsetWidth || 1); return k || 1; }
    function resize() {
        var phoneW = 340, phoneH = 660;
        var s = Math.min(1, (window.innerHeight - 230) / phoneH, (Math.min(window.innerWidth, 440) - 40) / phoneW);
        s = Math.max(0.5, s);
        fit.style.transform = 'scale(' + s + ')';
        stage.style.height = Math.round(phoneH * s) + 'px';
    }

    function focusStep(step) {
        var el = q(step.target, screenEl); if (!el) { return; }
        var a = screenEl.getBoundingClientRect(), b = el.getBoundingClientRect(), k = scale();
        var x = (b.left - a.left) / k, y = (b.top - a.top) / k, w = b.width / k, h = b.height / k, pad = 4;
        spot.style.left = (x - pad) + 'px'; spot.style.top = (y - pad) + 'px';
        spot.style.width = (w + pad * 2) + 'px'; spot.style.height = (h + pad * 2) + 'px'; spot.style.opacity = 1;
        note.classList.toggle('top', (y + h) > 360);
        var act = step.act && ACT[step.act];
        if (reduce) { tap.style.opacity = 0; if (act) { act(); } return; }
        tap.style.opacity = 1; tap.style.left = (screenEl.offsetWidth - 40) + 'px'; tap.style.top = '540px';
        later(function () { tap.style.left = (x + w * 0.72) + 'px'; tap.style.top = (y + h * 0.5) + 'px'; }, 30);
        later(function () { tap.classList.add('pulse'); if (act) { act(); } }, 550);
    }

    function show(n) {
        clearTimers();
        idx = Math.max(0, Math.min(list.length - 1, n));
        var step = list[idx];
        screenEl.innerHTML = '';
        screenEl.appendChild(sceneNode(step.scene));
        var pg = q('.rg-pg', screenEl); if (pg) { pg.classList.add('rg-fade'); }
        screenEl.appendChild(spot); screenEl.appendChild(tap); screenEl.appendChild(note);
        spot.style.opacity = 0; tap.style.opacity = 0; tap.classList.remove('pulse');
        note.innerHTML = '<b></b><span></span>'; note.firstChild.textContent = step.title; note.lastChild.textContent = step.text;
        if (step.act && PRE[step.act]) { PRE[step.act](); }
        later(function () { focusStep(step); }, 200);
        progress();
    }
    function progress() {
        var bars = barEl.children;
        for (var k = 0; k < bars.length; k++) {
            var f = bars[k].firstChild; bars[k].classList.toggle('full', k < idx);
            f.style.transition = 'none'; f.style.width = k < idx ? '100%' : '0';
        }
        if (playing && bars[idx]) { var c = bars[idx].firstChild; void c.offsetWidth; c.style.transition = 'width ' + dur + 'ms linear'; c.style.width = '100%'; }
        countEl.textContent = cfg.text.step.replace(':current', idx + 1).replace(':total', list.length);
        var last = idx === list.length - 1 && !playing;
        playBtn.textContent = playing ? labels.pause : (last ? labels.replay : labels.play);
        playBtn.setAttribute('aria-label', playing ? '||' : '>');
    }
    function tick() {
        clearTimeout(autoT);
        autoT = setTimeout(function () {
            if (!playing) { return; }
            if (idx >= list.length - 1) { playing = false; progress(); return; }
            show(idx + 1); tick();
        }, dur);
        progress();
    }
    function play() { playing = true; tick(); }
    function pause() { playing = false; clearTimeout(autoT); progress(); }

    function openPlayer(kind, from) {
        mode = kind === 'overview' ? 'overview' : 'page';
        list = cfg.steps.filter(function (s) { return kind === 'overview' ? s.overview : s.pages.indexOf(kind) !== -1; });
        if (!list.length) { return; }
        dur = cfg.dur[mode];
        q('[data-rg-title]').textContent = kind === 'overview' ? cfg.text.overview : cfg.text.guide.replace(':page', cfg.text.pages[kind] || '');
        barEl.innerHTML = '';
        list.forEach(function () { var i = document.createElement('i'); i.innerHTML = '<b></b>'; barEl.appendChild(i); });
        opener = from || document.activeElement;
        player.hidden = false; document.documentElement.classList.add('rg-lock');
        resize(); idx = 0; playing = true; show(0); tick();
        q('[data-rg-close]').focus();
    }
    function closePlayer() {
        playing = false; clearTimers(); clearTimeout(autoT);
        player.hidden = true; document.documentElement.classList.remove('rg-lock');
        if (opener && opener.focus) { try { opener.focus(); } catch (e) {} }
    }
    function markSeen() {
        if (!cfg.showWelcome) { return; } cfg.showWelcome = false;
        try { fetch(cfg.seenUrl, { method: 'POST', credentials: 'same-origin', headers: { 'X-CSRF-TOKEN': cfg.csrf, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' } }); } catch (e) {}
    }
    function closeWelcome() { if (welcome) { welcome.hidden = true; document.documentElement.classList.remove('rg-lock'); } markSeen(); }

    playBtn.addEventListener('click', function () { if (playing) { pause(); } else { if (idx >= list.length - 1) { show(0); } play(); } });
    q('[data-rg-prev]').addEventListener('click', function () { var was = playing; pause(); show(idx - 1); if (was) { play(); } });
    q('[data-rg-next]').addEventListener('click', function () { var was = playing; pause(); show(idx + 1); if (was) { play(); } });
    q('[data-rg-close]').addEventListener('click', closePlayer);
    player.addEventListener('click', function (e) { if (e.target === player) { closePlayer(); } });
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('[data-rg-open]');
        if (b) { e.preventDefault(); openPlayer(b.getAttribute('data-rg-open'), b); }
    });
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') { if (!player.hidden) { closePlayer(); } else if (welcome && !welcome.hidden) { closeWelcome(); } }
        if (e.key === 'Tab') {
            var box = !player.hidden ? player : (welcome && !welcome.hidden ? welcome : null); if (!box) { return; }
            var f = box.querySelectorAll('button:not([disabled])'); if (!f.length) { return; }
            var first = f[0], last = f[f.length - 1];
            if (e.shiftKey && document.activeElement === first) { e.preventDefault(); last.focus(); }
            else if (!e.shiftKey && document.activeElement === last) { e.preventDefault(); first.focus(); }
        }
    });
    window.addEventListener('resize', function () { if (!player.hidden) { resize(); } });

    if (welcome) {
        q('[data-rg-welcome-watch]', welcome).addEventListener('click', function () { closeWelcome(); openPlayer('overview', null); });
        q('[data-rg-welcome-skip]', welcome).addEventListener('click', closeWelcome);
        welcome.addEventListener('click', function (e) { if (e.target === welcome) { closeWelcome(); } });
        welcome.hidden = false; document.documentElement.classList.add('rg-lock');
        q('[data-rg-welcome-watch]', welcome).focus();
    }
})();
</script>
