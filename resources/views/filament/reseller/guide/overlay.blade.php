{{--
    The portal's video guide (ResellerPanelProvider::guideOverlay(), App\Support\ResellerPortalGuide, owner request 2026-11-09):
    a player that plays the guide steps on drawn copies of the portal's screens, and -- once, for a new reseller -- a
    welcome pop-up that offers the one-minute overview. The Guide buttons in the page headers ask this player for
    one page's steps. $steps = every step (translated), $showWelcome, $name, $seenUrl, $scenesUrl. The screens it plays on are
    copies of the real portal pages (GuideScenes endpoint), shown in a phone-width frame with the portal's own stylesheets.
--}}
@php
    $config = [
        'steps' => $steps,
        'showWelcome' => $showWelcome,
        'seenUrl' => $seenUrl,
        'scenesUrl' => $scenesUrl,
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
                    <div class="rg-phone"><div class="rg-screen" data-rg-screen><iframe class="rg-frame" data-rg-frame title="" tabindex="-1" aria-hidden="true"></iframe></div></div>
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
    // (no literal closing head / body tags inside this script: Livewire injects its styles before the first one it finds)
    var frame = q('[data-rg-frame]'), scenes = null, scenesP = null, frameP = null, shown = 0;
    var spot = document.createElement('div'); spot.className = 'rg-spot';
    var tap = document.createElement('div'); tap.className = 'rg-tap';
    var note = document.createElement('div'); note.className = 'rg-note';

    function later(fn, ms) { timers.push(setTimeout(fn, ms)); }
    function clearTimers() { timers.forEach(clearTimeout); timers = []; }

    /* The screens: the portal's real markup, fetched once, shown in a phone-width frame that loads the portal's own stylesheets. */
    function loadScenes() {
        if (!scenesP) {
            scenesP = fetch(cfg.scenesUrl, { credentials: 'same-origin', headers: { 'Accept': 'text/html', 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { if (!r.ok) { throw new Error('scenes'); } return r.text(); })
                .then(function (html) {
                    var box = document.createElement('div'); box.innerHTML = html; scenes = {};
                    box.querySelectorAll('template[data-rg-scene]').forEach(function (t) { scenes[t.getAttribute('data-rg-scene')] = t.innerHTML; });
                }).catch(function (e) { scenesP = null; throw e; });
        }
        return scenesP;
    }
    function loadFrame() {
        if (!frameP) {
            frameP = new Promise(function (resolve) {
                var head = '<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><base href="' + document.baseURI + '">';
                document.head.querySelectorAll('link[rel="stylesheet"], style').forEach(function (n) { head += n.outerHTML; });
                var de = document.documentElement, body = document.body;
                frame.addEventListener('load', function onLoad() { frame.removeEventListener('load', onLoad); resolve(); });
                frame.srcdoc = '<!doctype html><html class="' + de.className.replace(/rg-lock/g, '') + '" lang="' + (de.lang || 'en') + '" dir="' + (de.dir || 'ltr') + '"><head>' + head + '<' + '/head><body class="' + body.className + '"><div id="rg-root"></div><' + '/body></html>';
            });
        }
        return frameP;
    }
    function fdoc() { return frame.contentDocument; }
    function froot() { return fdoc() && fdoc().getElementById('rg-root'); }

    /* what happens on a screen when its step plays: act strings like "fill", "show:a", "swap:1", joined with "+" */
    function typeInto(el, text, delay) {
        later(function () {
            el.value = ''; var k = 0, gap = Math.max(18, Math.min(60, 420 / Math.max(1, text.length)));
            (function t() { k++; el.value = text.slice(0, k); if (k < text.length) { later(t, gap); } })();
        }, delay);
    }
    function fillIn(scopes) {
        // typed into the lit-up element's fields; for a button that opens a sheet (or nothing inside), into every example field on the screen
        var list2 = [], k;
        (scopes && scopes.length ? scopes : []).forEach(function (sc) {
            if (sc.matches && sc.matches('[data-rg-fill]')) { list2.push(sc); }
            sc.querySelectorAll('[data-rg-fill]').forEach(function (e) { list2.push(e); });
        });
        if (!list2.length) { list2 = [].slice.call(froot().querySelectorAll('[data-rg-fill]')); }
        for (k = 0; k < list2.length; k++) {
            if (reduce) { list2[k].value = list2[k].getAttribute('data-rg-fill'); } else { typeInto(list2[k], list2[k].getAttribute('data-rg-fill'), k * 450); }
        }
    }
    function showGroup(g) {
        var root = froot(), a = root.querySelectorAll('[data-rg-show~="' + g + '"]'), b = root.querySelectorAll('[data-rg-hide~="' + g + '"]'), k;
        for (k = 0; k < a.length; k++) { a[k].style.display = ''; }
        for (k = 0; k < b.length; k++) { b[k].style.display = 'none'; }
    }
    function swap(n) {
        var list2 = froot().querySelectorAll('[data-rg-v' + n + ']');
        for (var k = 0; k < list2.length; k++) {
            var v = list2[k].getAttribute('data-rg-v' + n);
            if (list2[k].tagName === 'INPUT') { list2[k].value = v; list2[k].setAttribute('value', v); } else { list2[k].textContent = v; }
        }
    }
    function run(spec, scope) {
        if (!spec) { return; }
        spec.split('+').forEach(function (one) {
            var part = one.split(':'), name = part[0], arg = part[1];
            if (name === 'fill') { fillIn(scope); } else if (name === 'value') { var all = froot().querySelectorAll('[data-rg-fill]'); for (var j = 0; j < all.length; j++) { all[j].value = all[j].getAttribute('data-rg-fill'); } } else if (name === 'show') { showGroup(arg); } else if (name === 'swap') { swap(arg); }
        });
    }

    function resize() {
        var phoneW = 380, phoneH = 700;
        var s = Math.min(1, (window.innerHeight - 230) / phoneH, (Math.min(window.innerWidth, 440) - 40) / phoneW);
        s = Math.max(0.5, s);
        fit.style.transform = 'scale(' + s + ')';
        stage.style.height = Math.round(phoneH * s) + 'px';
    }

    function focusStep(step, token) {
        if (token !== shown) { return; }
        var root = froot(), els = root ? root.querySelectorAll(step.target) : [], el = els[0]; if (!el) { return; }
        var win = frame.contentWindow;
        // A target may list several elements ("#a,#b"): the lit-up box covers them all.
        var union = function () {
            var l = 1e9, t = 1e9, r = -1e9, bt = -1e9;
            for (var k = 0; k < els.length; k++) { var rc = els[k].getBoundingClientRect(); if (!rc.width && !rc.height) { continue; } l = Math.min(l, rc.left); t = Math.min(t, rc.top); r = Math.max(r, rc.right); bt = Math.max(bt, rc.bottom); }
            return { left: l, top: t, width: r - l, height: bt - t, bottom: bt };
        };
        var acted = false, r0 = union(), vh = win.innerHeight;
        // A target that only appears once the step's act has run (e.g. a card that shows up): run it first, then measure.
        if (!r0.width && !reduce) { run(step.act, [].slice.call(els)); acted = true; r0 = union(); }
        // Bring the lit-up part into view: the real pages are longer than the phone.
        if (r0.top < 64 || r0.bottom > vh - 70) { win.scrollTo(0, Math.max(0, win.pageYOffset + r0.top - Math.min(150, Math.max(64, (vh - r0.height) / 3)))); }
        var b = union();
        var x = b.left, y = b.top, w = b.width, h = b.height, pad = 4;
        spot.style.left = (x - pad) + 'px'; spot.style.top = (y - pad) + 'px';
        spot.style.width = (w + pad * 2) + 'px'; spot.style.height = (h + pad * 2) + 'px'; spot.style.opacity = 1;
        // The subtitle goes where there is more room, never over a tall target's top.
        var roomTop = y - 56, roomBottom = vh - 66 - (y + h);
        note.classList.toggle('top', roomTop > roomBottom && roomTop > 100);
        if (reduce) { tap.style.opacity = 0; run(step.act, [].slice.call(els)); return; }
        tap.style.opacity = 1; tap.style.left = (screenEl.offsetWidth - 40) + 'px'; tap.style.top = (vh - 130) + 'px';
        later(function () { tap.style.left = (x + w * 0.72) + 'px'; tap.style.top = (y + Math.min(h * 0.5, 60)) + 'px'; }, 30);
        later(function () { tap.classList.add('pulse'); if (!acted) { run(step.act, [].slice.call(els)); } }, 550);
    }

    function show(n) {
        clearTimers();
        idx = Math.max(0, Math.min(list.length - 1, n));
        var step = list[idx], token = ++shown;
        spot.style.opacity = 0; tap.style.opacity = 0; tap.classList.remove('pulse');
        note.innerHTML = '<b></b><span></span>'; note.firstChild.textContent = step.title; note.lastChild.textContent = step.text;
        progress();
        Promise.all([loadScenes(), loadFrame()]).then(function () {
            if (token !== shown) { return; }
            var root = froot(); root.innerHTML = scenes[step.scene] || '';
            frame.contentWindow.scrollTo(0, 0);
            root.classList.remove('rg-fade'); void root.offsetWidth; root.classList.add('rg-fade');
            if (!screenEl.contains(spot)) { screenEl.appendChild(spot); screenEl.appendChild(tap); screenEl.appendChild(note); }
            run(step.pre);
            later(function () { focusStep(step, token); }, 200);
        }).catch(function () { note.firstChild.textContent = step.title; });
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
