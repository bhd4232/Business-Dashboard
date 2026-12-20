{{--
    Market Hub wishlist and "Recently viewed" (owner decisions 2026-12-20, items 1 and 5). Both lists live in this
    browser's localStorage, one list per store (body[data-mh-store-key]: the company site and every reseller store are
    separate), so no account is needed and nothing is sent to the server except the product ids whose cards are drawn
    (GET body[data-mh-cards-url]?ids=…, WishlistController::cards()).
      [data-mh-wish="{id}"]        a heart: toggles the product in the wishlist
      [data-mh-wish-count]         the number of saved products (hidden at 0)
      [data-mh-viewed="{id}"]      on a product page: puts the product first in "Recently viewed"
      [data-mh-recent]             the nav dropdown; [data-mh-recent-list] is filled when it opens
      [data-mh-wishlist-page]      the wishlist page; [data-mh-wishlist-grid] is filled, [data-mh-wishlist-empty] shown
                                   when the list is empty
--}}
<script>
    (function () {
        var body = document.body;
        var store = body.getAttribute('data-mh-store-key') || 'store';
        var cardsUrl = body.getAttribute('data-mh-cards-url');
        var keys = { wish: 'mh:wish:' + store, seen: 'mh:seen:' + store };
        var limits = { wish: 40, seen: 12 };

        var read = function (list) {
            try {
                var ids = JSON.parse(localStorage.getItem(keys[list]) || '[]');
                return Array.isArray(ids) ? ids.map(Number).filter(function (id) { return id > 0; }) : [];
            } catch (e) {
                return [];
            }
        };
        var write = function (list, ids) {
            try { localStorage.setItem(keys[list], JSON.stringify(ids.slice(0, limits[list]))); } catch (e) {}
        };

        var syncHearts = function (root) {
            var saved = read('wish');
            (root || document).querySelectorAll('[data-mh-wish]').forEach(function (button) {
                var on = saved.indexOf(Number(button.getAttribute('data-mh-wish'))) !== -1;
                button.classList.toggle('is-active', on);
                button.setAttribute('aria-pressed', on ? 'true' : 'false');
            });
            document.querySelectorAll('[data-mh-wish-count]').forEach(function (badge) {
                badge.textContent = saved.length;
                badge.hidden = saved.length === 0;
            });
        };

        var loadCards = function (ids, compact, target, done) {
            if (! cardsUrl || ! target) { return; }
            if (ids.length === 0) { target.innerHTML = ''; if (done) { done(0); } return; }
            fetch(cardsUrl + '?ids=' + ids.join(',') + (compact ? '&view=compact' : ''), {
                headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'text/html' },
                credentials: 'same-origin',
            })
                .then(function (response) { return response.ok ? response.text() : ''; })
                .then(function (html) {
                    target.innerHTML = html;
                    syncHearts(target);
                    if (done) { done(target.querySelectorAll('[data-product-id]').length); }
                })
                .catch(function () { if (done) { done(0); } });
        };

        document.addEventListener('click', function (event) {
            var button = event.target.closest('[data-mh-wish]');
            if (! button) { return; }
            event.preventDefault();
            var id = Number(button.getAttribute('data-mh-wish'));
            var saved = read('wish');
            var at = saved.indexOf(id);
            if (at === -1) { saved.unshift(id); } else { saved.splice(at, 1); }
            write('wish', saved);
            syncHearts();
            var page = document.querySelector('[data-mh-wishlist-page]');
            if (page && at !== -1) {
                var card = button.closest('li');
                if (card && page.contains(card)) { card.remove(); }
                var empty = page.querySelector('[data-mh-wishlist-empty]');
                if (empty) { empty.hidden = read('wish').length > 0; }
            }
        });

        document.querySelectorAll('[data-mh-viewed]').forEach(function (element) {
            var id = Number(element.getAttribute('data-mh-viewed'));
            if (! id) { return; }
            var seen = read('seen').filter(function (other) { return other !== id; });
            seen.unshift(id);
            write('seen', seen);
        });

        document.querySelectorAll('[data-mh-recent]').forEach(function (menu) {
            var loaded = false;
            menu.addEventListener('mh-recent-open', function () {
                if (loaded) { return; }
                loaded = true;
                var list = menu.querySelector('[data-mh-recent-list]');
                var empty = menu.querySelector('[data-mh-recent-empty]');
                var current = Number((document.querySelector('[data-mh-viewed]') || { getAttribute: function () { return 0; } }).getAttribute('data-mh-viewed'));
                var ids = read('seen').filter(function (id) { return id !== current; }).slice(0, 8);
                loadCards(ids, true, list, function (count) { if (empty) { empty.hidden = count > 0; } });
            });
        });

        var page = document.querySelector('[data-mh-wishlist-page]');
        if (page) {
            var grid = page.querySelector('[data-mh-wishlist-grid]');
            var empty = page.querySelector('[data-mh-wishlist-empty]');
            var loading = page.querySelector('[data-mh-wishlist-loading]');
            loadCards(read('wish'), false, grid, function (count) {
                if (loading) { loading.hidden = true; }
                if (empty) { empty.hidden = count > 0; }
            });
        }

        syncHearts();
    })();
</script>
