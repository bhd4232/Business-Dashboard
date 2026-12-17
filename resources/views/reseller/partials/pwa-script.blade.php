{{--
    The browser side of the installable portal (owner request 2026-12-17): registers the service worker, keeps the
    browser's "install" offer until the reseller presses Install, and shows or hides the pieces that talk about it:
      [data-pwa-install]  the Install button: only where the browser can install the app now (Chrome on Android / computer)
      [data-pwa-tip=...]  the ⓘ with the steps for this phone: "prompt" (Install button above), "ios" (Safari), "other"
      [data-pwa-card]     the card on the dashboard, until it is hidden once (kept in this browser only)
      [data-pwa-dismiss]  the button that hides that card
      [data-pwa-group]    a place that is only shown while the app is not installed yet
    An installed app (opened from the home screen) shows none of it.
--}}
<script>
    (function () {
        if (window.__resellerPwa) { return; }
        window.__resellerPwa = true;

        var deferred = null;
        var KEY = 'reseller-pwa-card-hidden';
        var standalone = function () {
            return (window.matchMedia && window.matchMedia('(display-mode: standalone)').matches) || window.navigator.standalone === true;
        };
        var ios = function () {
            var ua = window.navigator.userAgent || '';
            return /iphone|ipad|ipod/i.test(ua) || (window.navigator.platform === 'MacIntel' && window.navigator.maxTouchPoints > 1);
        };
        var cardHidden = function () {
            try { return window.localStorage.getItem(KEY) === '1'; } catch (e) { return false; }
        };
        var each = function (selector, fn) { Array.prototype.forEach.call(document.querySelectorAll(selector), fn); };

        var refresh = function () {
            var installed = standalone();
            var tip = deferred ? 'prompt' : (ios() ? 'ios' : 'other');

            each('[data-pwa-install]', function (el) { el.hidden = installed || ! deferred; });
            each('[data-pwa-tip]', function (el) { el.hidden = el.getAttribute('data-pwa-tip') !== tip; });
            each('[data-pwa-card]', function (el) { el.hidden = installed || cardHidden(); });
            each('[data-pwa-group]', function (el) { el.hidden = installed; });
        };

        window.addEventListener('beforeinstallprompt', function (event) {
            // Kept for the Install button; Chrome's own mini bar would only show once and then be gone.
            event.preventDefault();
            deferred = event;
            refresh();
        });

        window.addEventListener('appinstalled', function () {
            deferred = null;
            refresh();
        });

        document.addEventListener('click', function (event) {
            var install = event.target.closest ? event.target.closest('[data-pwa-install]') : null;

            if (install && deferred) {
                event.preventDefault();
                var offer = deferred;
                deferred = null;
                offer.prompt();
                offer.userChoice.then(refresh, refresh);

                return;
            }

            var dismiss = event.target.closest ? event.target.closest('[data-pwa-dismiss]') : null;

            if (dismiss) {
                try { window.localStorage.setItem(KEY, '1'); } catch (e) {}
                refresh();
            }
        });

        document.addEventListener('DOMContentLoaded', refresh);
        document.addEventListener('livewire:navigated', refresh);
        refresh();

        if ('serviceWorker' in navigator) {
            window.addEventListener('load', function () {
                navigator.serviceWorker.register(@js(route('filament.reseller.pwa.service-worker', [], false)), { scope: '/' }).catch(function () {});
            });
        }
    })();
</script>
