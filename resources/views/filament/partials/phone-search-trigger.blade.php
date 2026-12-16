{{-- Phone header: one search icon; opens the lightweight universal search sheet. --}}
<button
    type="button"
    class="zz-phone-search-trigger"
    data-zz-phone-search-trigger
    aria-label="{{ __('Search') }}"
    aria-haspopup="dialog"
>
    <x-filament::icon icon="heroicon-o-magnifying-glass" class="h-5 w-5" />
</button>


<div class="zz-desktop-language-switch" x-data="{ pending: null }" role="group" aria-label="{{ __('Language') }}">
    <a
        href="{{ route('filament.admin.language', ['locale' => 'en']) }}"
        @class(['zz-desktop-language-option', 'is-active' => app()->getLocale() === 'en'])
        x-on:click="pending = 'en'"
    >
        {{ __('English') }}
        <span class="zz-language-pending" x-show="pending === 'en'" aria-hidden="true"></span>
    </a>
    <a
        href="{{ route('filament.admin.language', ['locale' => 'bn']) }}"
        @class(['zz-desktop-language-option', 'is-active' => app()->getLocale() === 'bn'])
        x-on:click="pending = 'bn'"
    >
        {{ __('Bangla') }}
        <span class="zz-language-pending" x-show="pending === 'bn'" aria-hidden="true"></span>
    </a>
</div>

<div class="zz-phone-search-overlay" data-zz-phone-search-overlay hidden>
    <div class="zz-phone-search-bar" role="dialog" aria-modal="true" aria-label="{{ __('Search') }}">
        <div class="zz-phone-search-field">
            <x-filament::icon icon="heroicon-o-magnifying-glass" class="h-5 w-5" />
            <input
                type="search"
                autocomplete="off"
                placeholder="{{ __('Search pages, orders, customers, products') }}"
                data-zz-phone-search-input
                aria-label="{{ __('Search pages, orders, customers, products') }}"
            >
            <button type="button" class="zz-phone-search-cancel" data-zz-phone-search-cancel>
                {{ __('Cancel') }}
            </button>
        </div>

        <div class="zz-phone-search-results" data-zz-phone-search-results></div>
    </div>
</div>

@once
    <script>
        (() => {
            if (window.__zzPhoneSearch) {
                return;
            }

            window.__zzPhoneSearch = true;

            const endpoint = @js(route('filament.admin.quick-search'));
            const overlay = () => document.querySelector('[data-zz-phone-search-overlay]');
            const input = () => document.querySelector('[data-zz-phone-search-input]');
            const results = () => document.querySelector('[data-zz-phone-search-results]');
            let timer = null;
            let requestId = 0;
            let opener = null;

            const escape = (value) => String(value ?? '').replace(/[&<>"']/g, (character) => ({
                '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#039;',
            }[character]));

            const labels = {
                noResults: @js(__('No results')),
                searching: @js(__('Searching…')),
                unavailable: @js(__('Search is unavailable right now.')),
                recent: @js(__('Recent searches')),
                clear: @js(__('Clear')),
            };
            const recentKey = 'zz-phone-search-recent';

            const recentQueries = () => {
                try {
                    const stored = JSON.parse(window.localStorage.getItem(recentKey) || '[]');
                    return Array.isArray(stored)
                        ? stored.filter((item) => typeof item === 'string' && item.trim().length >= 2).slice(0, 5)
                        : [];
                } catch {
                    return [];
                }
            };

            const rememberQuery = (query) => {
                const clean = String(query || '').trim();
                if (clean.length < 2) return;
                const list = [clean, ...recentQueries().filter((item) => item.toLowerCase() !== clean.toLowerCase())].slice(0, 5);
                try {
                    window.localStorage.setItem(recentKey, JSON.stringify(list));
                } catch {}
            };

            const recentMarkup = () => {
                const list = recentQueries();
                if (! list.length) return '';
                return `
                    <section class="zz-phone-search-recent" data-zz-phone-search-recent>
                        <div class="zz-phone-search-recent-head">
                            <h3>${escape(labels.recent)}</h3>
                            <button type="button" class="zz-phone-search-recent-clear" data-zz-phone-search-recent-clear>${escape(labels.clear)}</button>
                        </div>
                        ${list.map((query) => `
                            <button type="button" class="zz-phone-search-result zz-phone-search-recent-item" data-zz-phone-search-recent-query="${escape(query)}">
                                <span class="zz-phone-search-result-copy">
                                    <b>${escape(query)}</b>
                                </span>
                                <span class="zz-phone-search-result-arrow" aria-hidden="true">&rsaquo;</span>
                            </button>
                        `).join('')}
                    </section>
                `;
            };

            const showRecent = () => {
                const target = results();
                if (target) target.innerHTML = recentMarkup();
            };

            const close = () => {
                const panel = overlay();
                if (! panel) return;
                panel.hidden = true;
                document.body.classList.remove('zz-phone-search-active');
                if (input()) input().blur();
                if (results()) results().innerHTML = '';
                if (timer) window.clearTimeout(timer);
                if (opener && document.contains(opener)) {
                    opener.focus({preventScroll: true});
                }
                opener = null;
            };

            const open = () => {
                const panel = overlay();
                if (! panel) return;
                opener = document.activeElement instanceof HTMLElement ? document.activeElement : null;
                panel.hidden = false;
                document.body.classList.add('zz-phone-search-active');
                const field = input();
                if (field) {
                    field.value = '';
                    window.setTimeout(() => field.focus(), 50);
                }
                showRecent();
            };

            const render = (groups) => {
                const target = results();
                if (! target) return;

                if (! groups.length) {
                    target.innerHTML = `<p class="zz-phone-search-empty">${escape(labels.noResults)}</p>`;
                    return;
                }

                target.innerHTML = groups.map((group) => `
                    <section class="zz-phone-search-group">
                        <h3>${escape(group.label)}</h3>
                        ${group.items.map((item) => `
                            <a class="zz-phone-search-result" href="${escape(item.url)}" data-zz-phone-search-result>
                                <span class="zz-phone-search-result-copy">
                                    <b>${escape(item.title)}</b>
                                    ${item.details ? `<span title="${escape(item.details)}">${escape(item.details)}</span>` : ''}
                                </span>
                                <span class="zz-phone-search-result-arrow" aria-hidden="true">&rsaquo;</span>
                            </a>
                        `).join('')}
                    </section>
                `).join('');
            };

            const search = async () => {
                const query = input()?.value.trim() ?? '';
                const target = results();
                if (! target) return;

                if (query.length < 2) {
                    showRecent();
                    return;
                }

                const current = ++requestId;
                target.innerHTML = `<p class="zz-phone-search-loading">${escape(labels.searching)}</p>`;

                try {
                    const response = await fetch(`${endpoint}?q=${encodeURIComponent(query)}`, {
                        credentials: 'same-origin',
                        headers: {Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest'},
                    });

                    if (! response.ok) throw new Error('Search failed');

                    const data = await response.json();
                    if (current !== requestId) return;
                    render(data.groups ?? []);
                } catch {
                    if (current === requestId && target) {
                        target.innerHTML = `<p class="zz-phone-search-empty">${escape(labels.unavailable)}</p>`;
                    }
                }
            };

            window.zzOpenPhoneSearch = open;
            window.zzClosePhoneSearch = close;

            document.addEventListener('input', (event) => {
                if (! event.target.matches('[data-zz-phone-search-input]')) return;
                if (timer) window.clearTimeout(timer);
                timer = window.setTimeout(search, 220);
            });

            document.addEventListener('click', (event) => {
                if (event.target.closest('[data-zz-phone-search-trigger]')) {
                    open();
                    return;
                }

                const panel = overlay();
                if (! panel || panel.hidden) return;
                if (event.target.closest('[data-zz-phone-search-cancel]')) {
                    close();
                    return;
                }
                if (event.target.closest('[data-zz-phone-search-recent-clear]')) {
                    try { window.localStorage.removeItem(recentKey); } catch {}
                    showRecent();
                    input()?.focus();
                    return;
                }
                const recentItem = event.target.closest('[data-zz-phone-search-recent-query]');
                if (recentItem) {
                    if (input()) input().value = recentItem.dataset.zzPhoneSearchRecentQuery || '';
                    search();
                    return;
                }
                const resultLink = event.target.closest('[data-zz-phone-search-result]');
                if (resultLink) {
                    rememberQuery(input()?.value);
                    event.preventDefault();
                    const href = resultLink.href;
                    if (event.metaKey || event.ctrlKey || event.shiftKey || event.altKey || event.button !== 0) {
                        window.open(href, '_blank', 'noopener');
                    }
                    close();
                    window.location.href = href;
                    return;
                }
                if (! event.target.closest('.zz-phone-search-bar')) close();
            });

            document.addEventListener('keydown', (event) => {
                const panel = overlay();
                if (! panel || panel.hidden) return;

                if (event.key === 'Escape') {
                    event.preventDefault();
                    close();
                    return;
                }

                if ((event.key === 'ArrowDown' || event.key === 'ArrowUp') && panel.contains(document.activeElement)) {
                    const items = [...panel.querySelectorAll('[data-zz-phone-search-result], [data-zz-phone-search-recent-query], [data-zz-phone-search-recent-clear]')];
                    if (items.length) {
                        event.preventDefault();
                        const index = items.indexOf(document.activeElement);
                        const step = event.key === 'ArrowDown' ? 1 : -1;
                        const next = index === -1 ? (step > 0 ? 0 : items.length - 1) : (index + step + items.length) % items.length;
                        items[next].focus();
                    }
                    return;
                }

                if (event.key === 'Enter' && event.target.matches('[data-zz-phone-search-input]')) {
                    const first = panel.querySelector('[data-zz-phone-search-result]');
                    if (first) {
                        event.preventDefault();
                        rememberQuery(event.target.value);
                        window.location.href = first.href;
                    }
                    return;
                }

                if (event.key === 'Tab') {
                    const bar = panel.querySelector('.zz-phone-search-bar');
                    if (! bar) return;
                    const items = [...bar.querySelectorAll('a[href], button:not([disabled]), input:not([disabled]), select, textarea, [tabindex]:not([tabindex="-1"])')]
                        .filter((el) => {
                            const r = el.getBoundingClientRect();
                            return r.width > 0 && r.height > 0;
                        });
                    if (items.length === 0) return;
                    const first = items[0];
                    const last = items[items.length - 1];
                    const inside = bar.contains(document.activeElement);
                    if (event.shiftKey && (! inside || document.activeElement === first)) {
                        event.preventDefault();
                        last.focus();
                    } else if (! event.shiftKey && (! inside || document.activeElement === last)) {
                        event.preventDefault();
                        first.focus();
                    }
                }
            });

            window.addEventListener('popstate', close);
        })();
    </script>
@endonce
