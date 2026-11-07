{{--
    Support chat button + panel (19_SUPPORT_CHAT_PLAN.md). One script for the
    Blade storefront and the four dashboards. The surface is fixed by the URLs
    the server passes in; nothing the browser holds can change which surface
    or which account the chat belongs to. Text is always written with
    textContent, never as HTML.

    @param string $surface   website | reseller | investor | ims_office | trade
    @param array  $endpoints open (GET), send (POST), reset (POST)
    @param bool   $visitor   true on the website: a random browser token is sent in a header
    @param string $accent    button / header colour (any CSS colour)
    @param string $accentText text colour on the accent
--}}
@php
    // Only a plain colour / var() may reach the stylesheet below, which prints it unescaped.
    $safeColor = fn (?string $value, string $fallback): string => is_string($value) && preg_match('/^[#\w\s(),.%\-]{1,60}$/', $value) === 1 ? $value : $fallback;
    $accent = $safeColor($accent ?? null, 'var(--primary-600, #1d4ed8)');
    $accentText = $safeColor($accentText ?? null, '#ffffff');
    $strings = [
        'title' => __('Support'),
        'placeholder' => __('Type your question…'),
        'send' => __('Send'),
        'open' => __('Chat with support'),
        'close' => __('Close'),
        'reset' => __('New chat'),
        'call' => __('Call'),
        'whatsapp' => __('WhatsApp'),
        'error' => __('Could not send. Please try again.'),
        'busy' => __('You are sending messages too fast. Please wait a moment.'),
    ];
    $config = ['endpoints' => $endpoints, 'visitor' => (bool) $visitor, 'csrf' => csrf_token(), 'strings' => $strings];
@endphp
<div id="zzsc-root" class="zzsc" data-surface="{{ $surface }}" hidden>
    <button type="button" class="zzsc-fab" id="zzsc-fab" aria-label="{{ $strings['open'] }}" aria-expanded="false">
        <svg viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 8.6 8.6 0 0 1-3.7-.8L3 21l1.9-5.1A8.4 8.4 0 1 1 21 11.5Z"/></svg>
    </button>
    <section class="zzsc-panel" id="zzsc-panel" role="dialog" aria-label="{{ $strings['title'] }}" hidden>
        <header class="zzsc-head">
            <strong>{{ $strings['title'] }}</strong>
            <span class="zzsc-tools">
                <button type="button" id="zzsc-reset" title="{{ $strings['reset'] }}" aria-label="{{ $strings['reset'] }}">&#8635;</button>
                <button type="button" id="zzsc-close" title="{{ $strings['close'] }}" aria-label="{{ $strings['close'] }}">&times;</button>
            </span>
        </header>
        <div class="zzsc-list" id="zzsc-list" aria-live="polite"></div>
        <form class="zzsc-form" id="zzsc-form" autocomplete="off">
            <input type="text" id="zzsc-input" maxlength="1000" placeholder="{{ $strings['placeholder'] }}" aria-label="{{ $strings['placeholder'] }}">
            <button type="submit" id="zzsc-send">{{ $strings['send'] }}</button>
        </form>
    </section>
</div>
<style>
    .zzsc{--zzsc-accent:{!! $accent !!};--zzsc-on:{!! $accentText !!};--zzsc-bg:#fff;--zzsc-fg:#111827;--zzsc-muted:#f1f5f9;--zzsc-line:#e2e8f0;position:fixed;right:16px;bottom:16px;z-index:2147483000;font:14px/1.45 system-ui,-apple-system,"Segoe UI","Hind Siliguri",sans-serif;color:var(--zzsc-fg)}
    /* Dark follows the page's own dark switch (the storefront and Filament both put a "dark" class on <html>), not the device. */
    html.dark .zzsc,.dark .zzsc{--zzsc-bg:#1f2937;--zzsc-fg:#f3f4f6;--zzsc-muted:#374151;--zzsc-line:#4b5563}
    .zzsc[hidden],.zzsc [hidden]{display:none!important}
    .zzsc-fab{width:56px;height:56px;border-radius:50%;border:0;background:var(--zzsc-accent);color:var(--zzsc-on);box-shadow:0 6px 20px rgba(0,0,0,.25);cursor:pointer;display:flex;align-items:center;justify-content:center;margin-left:auto}
    .zzsc-panel{position:absolute;right:0;bottom:68px;width:min(360px,calc(100vw - 32px));height:min(520px,calc(100vh - 110px));background:var(--zzsc-bg);border:1px solid var(--zzsc-line);border-radius:14px;box-shadow:0 12px 40px rgba(0,0,0,.28);display:flex;flex-direction:column;overflow:hidden}
    .zzsc-head{display:flex;align-items:center;justify-content:space-between;padding:12px 14px;background:var(--zzsc-accent);color:var(--zzsc-on)}
    .zzsc-tools button{background:transparent;border:0;color:inherit;font-size:20px;line-height:1;cursor:pointer;padding:2px 6px}
    .zzsc-list{flex:1;overflow-y:auto;padding:12px;display:flex;flex-direction:column;gap:8px}
    .zzsc-msg{max-width:86%;padding:8px 11px;border-radius:12px;white-space:pre-wrap;word-wrap:break-word;overflow-wrap:anywhere}
    .zzsc-msg.bot{align-self:flex-start;background:var(--zzsc-muted)}
    .zzsc-msg.me{align-self:flex-end;background:var(--zzsc-accent);color:var(--zzsc-on)}
    .zzsc-actions{display:flex;gap:6px;margin-top:8px;flex-wrap:wrap}
    .zzsc-actions a{padding:5px 12px;border-radius:999px;background:var(--zzsc-accent);color:var(--zzsc-on);text-decoration:none;font-weight:600}
    .zzsc-form{display:flex;gap:6px;padding:10px;border-top:1px solid var(--zzsc-line)}
    .zzsc-form input{flex:1;min-width:0;padding:9px 10px;border:1px solid var(--zzsc-line);border-radius:8px;background:var(--zzsc-bg);color:var(--zzsc-fg);font:inherit}
    .zzsc-form button{padding:0 14px;border:0;border-radius:8px;background:var(--zzsc-accent);color:var(--zzsc-on);font:inherit;font-weight:600;cursor:pointer}
    .zzsc-form button[disabled]{opacity:.55;cursor:default}
    @media (max-width:480px){.zzsc{right:12px;bottom:12px}.zzsc-panel{position:fixed;inset:12px 12px 80px 12px;width:auto;height:auto}}
</style>
<script>
(function () {
    var cfg = @json($config);
    var root = document.getElementById('zzsc-root');
    if (!root) { return; }
    root.hidden = false;
    var fab = document.getElementById('zzsc-fab'), panel = document.getElementById('zzsc-panel'),
        list = document.getElementById('zzsc-list'), form = document.getElementById('zzsc-form'),
        input = document.getElementById('zzsc-input'), send = document.getElementById('zzsc-send');
    var loaded = false, seen = {};

    function visitorToken() {
        var key = 'zz_support_visitor', token = null;
        try { token = localStorage.getItem(key); } catch (e) {}
        if (!token || !/^[A-Za-z0-9_-]{16,80}$/.test(token)) {
            token = (window.crypto && crypto.randomUUID ? crypto.randomUUID() : String(Date.now()) + Math.random().toString(36).slice(2)).replace(/[^A-Za-z0-9_-]/g, '');
            while (token.length < 16) { token += Math.random().toString(36).slice(2); }
            token = token.slice(0, 64);
            try { localStorage.setItem(key, token); } catch (e) {}
        }
        return token;
    }

    function call(method, url, body) {
        var headers = { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-CSRF-TOKEN': cfg.csrf };
        if (cfg.visitor) { headers['X-Support-Visitor'] = visitorToken(); }
        if (body) { headers['Content-Type'] = 'application/json'; }
        return fetch(url, { method: method, headers: headers, credentials: 'same-origin', body: body ? JSON.stringify(body) : undefined })
            .then(function (response) {
                return response.json().catch(function () { return {}; }).then(function (json) {
                    if (!response.ok) { var error = new Error(json.message || cfg.strings.error); error.status = response.status; throw error; }
                    return json.data || {};
                });
            });
    }

    function add(message) {
        if (seen[message.id]) { return; }
        seen[message.id] = true;
        var bubble = document.createElement('div');
        bubble.className = 'zzsc-msg ' + (message.role === 'user' ? 'me' : 'bot');
        bubble.textContent = message.body;
        var contact = message.contact;
        if (contact && (contact.phone_url || contact.whatsapp_url)) {
            var actions = document.createElement('div');
            actions.className = 'zzsc-actions';
            [[contact.phone_url, cfg.strings.call], [contact.whatsapp_url, cfg.strings.whatsapp]].forEach(function (pair) {
                if (pair[0] && /^(tel:|https:\/\/wa\.me\/)/.test(pair[0])) {
                    var link = document.createElement('a');
                    link.href = pair[0]; link.target = '_blank'; link.rel = 'noopener'; link.textContent = pair[1];
                    actions.appendChild(link);
                }
            });
            bubble.appendChild(actions);
        }
        list.appendChild(bubble);
        list.scrollTop = list.scrollHeight;
    }

    function render(messages) { (messages || []).forEach(add); }

    function load() {
        call('GET', cfg.endpoints.open).then(function (data) { loaded = true; render(data.messages); }).catch(function (error) {
            if (error.status === 404) { root.hidden = true; }
        });
    }

    function toggle(open) {
        panel.hidden = !open;
        fab.setAttribute('aria-expanded', open ? 'true' : 'false');
        if (open) { if (!loaded) { load(); } setTimeout(function () { input.focus(); }, 50); }
    }

    fab.addEventListener('click', function () { toggle(panel.hidden); });
    document.getElementById('zzsc-close').addEventListener('click', function () { toggle(false); });
    document.getElementById('zzsc-reset').addEventListener('click', function () {
        call('POST', cfg.endpoints.reset, {}).then(function (data) { list.textContent = ''; seen = {}; render(data.messages); }).catch(function () {});
    });
    form.addEventListener('submit', function (event) {
        event.preventDefault();
        var text = input.value.trim();
        if (!text) { return; }
        input.value = ''; send.disabled = true;
        var wait = document.createElement('div');
        wait.className = 'zzsc-msg bot'; wait.textContent = '…'; list.appendChild(wait); list.scrollTop = list.scrollHeight;
        call('POST', cfg.endpoints.send, { text: text }).then(function (data) { wait.remove(); render(data.messages); })
            .catch(function (error) { wait.textContent = error.status === 429 ? cfg.strings.busy : cfg.strings.error; })
            .then(function () { send.disabled = false; input.focus(); });
    });
})();
</script>
