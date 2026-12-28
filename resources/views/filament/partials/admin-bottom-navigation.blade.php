{{--
    Phone-width bottom navigation (L+).
    Four fixed destinations + More, the current company's favicon, and quick
    create. The page's own action dock is not this bar and stays untouched.

    The root <div> must be the first thing drawn, with the condition inside it:
    Livewire takes the first element of the component's output as its root.
--}}
<div
    class="zz-bottom-nav-root"
    data-admin-bottom-nav-root
    x-data="{
        moreOpen: false,
        moreGroup: null,
        moreGroupLabel: '',
        moreItem: null,
        moreItemLabel: '',
        moreQuery: '',
        companyOpen: false,
        companyQuery: '',
        quickOpen: false,
        openMoreGroup(key, label) {
            this.moreGroup = key;
            this.moreGroupLabel = label;
            this.moreItem = null;
            this.moreQuery = '';
        },
        openMoreItem(key, label) {
            this.moreItem = key;
            this.moreItemLabel = label;
            this.moreQuery = '';
        },
        backMore() {
            if (this.moreItem) {
                this.moreItem = null;
                return;
            }
            this.moreGroup = null;
            this.moreGroupLabel = '';
        },
        closeAll() {
            this.moreOpen = false;
            this.companyOpen = false;
            this.quickOpen = false;
            this.moreGroup = null;
            this.moreItem = null;
            this.moreQuery = '';
            this.companyQuery = '';
        },
        matches(text) {
            return this.moreQuery === '' || String(text ?? '').toLowerCase().includes(this.moreQuery.toLowerCase());
        },
        matchesCompany(text) {
            return this.companyQuery === '' || String(text ?? '').toLowerCase().includes(this.companyQuery.toLowerCase());
        },
        openMore() {
            this.closeAll();
            this.moreOpen = true;
        },
        openQuick() {
            this.closeAll();
            this.quickOpen = true;
        },
        openCompany() {
            this.closeAll();
            this.companyOpen = true;
        },
    }"
    x-on:keydown.escape.window="closeAll()"
>
    @unless ($hidden)
        <div
            class="zz-bottom-scrim"
            x-cloak
            x-show="moreOpen || companyOpen || quickOpen"
            x-transition.opacity.duration.150ms
            x-on:click="closeAll()"
            aria-hidden="true"
        ></div>

        @if ($mailMode ?? false)
            {{-- ZamZam Mail (staff email app): four plain tabs and, for staff of more than one company, a Company button that opens the company sheet (the top bar's dropdown is hidden on a phone). --}}
            <nav
                wire:ignore
                class="zz-bottom-nav fixed inset-x-0 bottom-0 z-20 border-t border-gray-200 bg-white/95 backdrop-blur dark:border-white/10 dark:bg-gray-900/95 lg:hidden"
                aria-label="{{ __('Quick navigation') }}"
                data-admin-bottom-nav
                data-mail-bottom-nav
            >
                <ul class="mx-auto flex max-w-lg items-start justify-around px-1 pt-1">
                    @foreach ($tabs as $key => $tab)
                        <li class="flex flex-1 justify-center">
                            @include('filament.partials.admin-bottom-navigation-tab', ['key' => $key, 'tab' => $tab, 'active' => $activeTab === $key])
                        </li>
                    @endforeach

                    @if ($company)
                        <li class="flex flex-1 justify-center">
                            <button
                                type="button"
                                class="zz-bottom-tab"
                                aria-label="{{ __('Switch company') }}: {{ $selectedName }}"
                                title="{{ $selectedName }}"
                                aria-haspopup="dialog"
                                x-bind:aria-expanded="companyOpen"
                                x-on:click="openCompany()"
                                data-bottom-nav="company"
                            >
                                <span class="zz-bottom-tab-icon">
                                    @include('filament.partials.company-avatar', [
                                        'favicon' => $selectedFavicon,
                                        'initial' => $companyInitial,
                                        'all' => $selectedIsAll,
                                    ])
                                </span>
                                <span class="zz-bottom-tab-label">{{ __('Company') }}</span>
                            </button>
                        </li>
                    @endif
                </ul>
            </nav>

            @include('filament.partials.admin-bottom-company-sheet')
        @else
            {{-- wire:ignore: nothing in the bar changes on a Livewire update (the active tab is fixed per page, the popups are drawn below), and morphing it while a popup saves and the page navigates made Alpine lose the "+" menu's state. The wire:click on the menu still works. --}}
        <nav
            wire:ignore
            class="zz-bottom-nav lg:hidden"
            aria-label="{{ __('Quick navigation') }}"
            data-admin-bottom-nav
        >
            <div class="zz-bottom-dock">
                <div class="zz-bottom-company-slot">
                    @if ($company)
                        <button
                            type="button"
                            class="zz-bottom-company"
                            aria-label="{{ __('Switch company') }}: {{ $selectedName }}"
                            title="{{ $selectedName }}"
                            aria-haspopup="dialog"
                            x-bind:aria-expanded="companyOpen"
                            x-on:click="openCompany()"
                            data-bottom-nav="company"
                        >
                            @include('filament.partials.company-avatar', [
                                'favicon' => $selectedFavicon,
                                'initial' => $companyInitial,
                                'all' => $selectedIsAll,
                            ])
                            <span class="zz-bottom-company-dot" aria-hidden="true"></span>
                        </button>
                    @else
                        <span class="zz-bottom-company is-static" title="{{ $selectedName }}">
                            @include('filament.partials.company-avatar', [
                                'favicon' => $selectedFavicon,
                                'initial' => $companyInitial,
                                'all' => $selectedIsAll,
                            ])
                        </span>
                    @endif
                </div>

                <div class="zz-bottom-rail" role="list">
                    @foreach (['dashboard', 'inbox', 'orders'] as $key)
                        @if ($tabs[$key]['visible'])
                            <div role="listitem">
                                @include('filament.partials.admin-bottom-navigation-tab', ['key' => $key, 'tab' => $tabs[$key], 'active' => $activeTab === $key])
                            </div>
                        @endif
                    @endforeach

                    <button
                        type="button"
                        @class(['zz-bottom-tab', 'is-active' => $activeTab === 'more'])
                        aria-label="{{ __('Menu') }}"
                        aria-haspopup="dialog"
                        x-bind:aria-expanded="moreOpen"
                        x-on:click="openMore()"
                        data-bottom-nav="more"
                    >
                        <span class="zz-bottom-tab-icon">
                            <x-filament::icon icon="heroicon-o-squares-2x2" class="h-6 w-6" />
                        </span>
                        <span class="zz-bottom-tab-label">{{ __('Menu') }}</span>
                    </button>
                </div>

                @if ($quickActions !== [])
                    <button
                        type="button"
                        class="zz-bottom-fab"
                        aria-label="{{ __('Quick create') }}"
                        aria-haspopup="dialog"
                        x-bind:aria-expanded="quickOpen"
                        x-on:click="openQuick()"
                        data-bottom-nav="quick-create"
                    >
                        <x-filament::icon icon="heroicon-o-plus" class="h-6 w-6" />
                    </button>
                @endif
            </div>
        </nav>

        @include('filament.partials.admin-bottom-company-sheet')

        {{-- Quick-create sheet: the real Filament create actions, opened in place. --}}
        @if ($quickActions !== [])
            <div
                class="zz-bottom-sheet zz-quick-sheet"
                x-cloak
                x-show="quickOpen"
                x-transition:enter="zz-sheet-enter"
                x-transition:enter-start="zz-sheet-enter-start"
                x-transition:leave="zz-sheet-leave"
                x-transition:leave-end="zz-sheet-leave-end"
                role="dialog"
                aria-modal="true"
                aria-labelledby="zz-quick-sheet-title"
            >
                <div class="zz-sheet-grab" aria-hidden="true"></div>

                <div class="zz-sheet-head">
                    <h2 id="zz-quick-sheet-title">{{ __('Quick create') }}</h2>
                    <button type="button" class="zz-sheet-close" x-on:click="closeAll()" aria-label="{{ __('Close') }}">
                        <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
                    </button>
                </div>

                <div class="zz-quick-list">
                    @foreach ($quickActions as $quickAction)
                        <button
                            type="button"
                            class="zz-quick-row"
                            wire:click="mountAction('{{ $quickAction['name'] }}')"
                            x-on:click="quickOpen = false"
                            data-quick-create="{{ $quickAction['name'] }}"
                        >
                            <span class="zz-quick-icon">
                                <x-filament::icon :icon="$quickAction['icon']" class="h-5 w-5" />
                            </span>
                            <span>{{ $quickAction['label'] }}</span>
                        </button>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- More sheet: groups -> pages -> child items, never a generic dropdown. --}}
        <div
            class="zz-bottom-sheet zz-more-sheet"
            x-cloak
            x-show="moreOpen"
            x-transition:enter="zz-sheet-enter"
            x-transition:enter-start="zz-sheet-enter-start"
            x-transition:leave="zz-sheet-leave"
            x-transition:leave-end="zz-sheet-leave-end"
            role="dialog"
            aria-modal="true"
            aria-labelledby="zz-more-sheet-title"
        >
            <div class="zz-sheet-grab" aria-hidden="true"></div>

            <div class="zz-sheet-head">
                <button
                    type="button"
                    class="zz-sheet-back"
                    x-cloak
                    x-show="moreGroup"
                    x-on:click="backMore()"
                    aria-label="{{ __('Back') }}"
                >
                    <x-filament::icon icon="heroicon-o-chevron-left" class="h-5 w-5" />
                </button>
                <h2 id="zz-more-sheet-title" x-text="moreItemLabel || moreGroupLabel || @js(__('All sections'))">{{ __('All sections') }}</h2>
                <button type="button" class="zz-sheet-close" x-on:click="closeAll()" aria-label="{{ __('Close') }}">
                    <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
                </button>
            </div>

            <label class="zz-sheet-search">
                <x-filament::icon icon="heroicon-o-magnifying-glass" class="h-4 w-4" />
                <input type="search" x-model="moreQuery" placeholder="{{ __('Search pages, reports, settings') }}" autocomplete="off">
            </label>

            {{-- The sections, as on the computer's sidebar. Typing shows the matching pages themselves instead. --}}
            <div class="zz-more-grid" x-show="moreGroup === null && moreItem === null && moreQuery === ''">
                @foreach ($moreGroups as $group)
                    <button
                        type="button"
                        @class(['zz-more-tile', 'is-active' => $activeSection === $group['key']])
                        data-more-group="{{ $group['key'] }}"
                        data-more-label="{{ $group['label'] }}"
                        x-on:click="openMoreGroup($el.dataset.moreGroup, $el.dataset.moreLabel)"
                    >
                        <span class="zz-more-icon"><x-filament::icon :icon="$group['icon']" class="h-5 w-5" /></span>
                        <b>{{ $group['label'] }}</b>
                        @if ($group['badge'])<span class="zz-more-badge">{{ \App\Support\BanglaDigits::localize((string) $group['badge']) }}</span>@endif
                    </button>
                @endforeach
            </div>

            <div class="zz-more-list" x-cloak x-show="moreGroup === null && moreItem === null && moreQuery !== ''">
                @foreach ($morePages as $page)
                    <a
                        href="{{ $page['url'] }}"
                        wire:navigate
                        x-on:click="closeAll()"
                        @class(['zz-more-row', 'is-active' => $page['active']])
                        data-search="{{ $page['search'] }}"
                        x-show="matches($el.dataset.search)"
                        @if ($page['newTab']) target="_blank" rel="noopener" @endif
                    >
                        <span class="zz-more-icon"><x-filament::icon :icon="$page['icon']" class="h-5 w-5" /></span>
                        <span class="zz-more-copy"><b>{{ $page['label'] }}</b><small>{{ $page['details'] }}</small></span>
                        @if ($page['badge'])<span class="zz-more-badge">{{ \App\Support\BanglaDigits::localize((string) $page['badge']) }}</span>@endif
                    </a>
                @endforeach
            </div>

            @foreach ($moreGroups as $group)
                <div class="zz-more-list" x-show="moreGroup === '{{ $group['key'] }}' && moreItem === null">
                    @foreach ($group['items'] as $item)
                        @php $itemKey = $group['key'].'-item-'.$loop->index; @endphp

                        @if ($item['children'] !== [])
                            <button
                                type="button"
                                class="zz-more-row"
                                data-more-item="{{ $itemKey }}"
                                data-more-label="{{ $item['label'] }}"
                                data-search="{{ $item['search'] }}"
                                x-show="matches($el.dataset.search)"
                                x-on:click="openMoreItem($el.dataset.moreItem, $el.dataset.moreLabel)"
                            >
                                <span class="zz-more-icon"><x-filament::icon :icon="$item['icon']" class="h-5 w-5" /></span>
                                <span class="zz-more-copy"><b>{{ $item['label'] }}</b></span>
                                @if ($item['badge'])<span class="zz-more-badge">{{ \App\Support\BanglaDigits::localize((string) $item['badge']) }}</span>@endif
                                <x-filament::icon icon="heroicon-o-chevron-right" class="h-4 w-4" />
                            </button>
                        @else
                            <a
                                href="{{ $item['url'] }}"
                                wire:navigate
                                x-on:click="closeAll()"
                                @class(['zz-more-row', 'is-active' => $item['active']])
                                data-search="{{ $item['search'] }}"
                                x-show="matches($el.dataset.search)"
                                @if ($item['newTab']) target="_blank" rel="noopener" @endif
                            >
                                <span class="zz-more-icon"><x-filament::icon :icon="$item['icon']" class="h-5 w-5" /></span>
                                <span class="zz-more-copy"><b>{{ $item['label'] }}</b></span>
                                @if ($item['badge'])<span class="zz-more-badge">{{ \App\Support\BanglaDigits::localize((string) $item['badge']) }}</span>@endif
                            </a>
                        @endif
                    @endforeach
                </div>

                @foreach ($group['items'] as $item)
                    @if ($item['children'] !== [])
                        @php $itemKey = $group['key'].'-item-'.$loop->index; @endphp
                        <div class="zz-more-list" x-show="moreGroup === '{{ $group['key'] }}' && moreItem === '{{ $itemKey }}'">
                            @foreach ($item['children'] as $child)
                                <a
                                    href="{{ $child['url'] }}"
                                    wire:navigate
                                    x-on:click="closeAll()"
                                    @class(['zz-more-row', 'is-active' => $child['active']])
                                    data-search="{{ $child['search'] }}"
                                    x-show="matches($el.dataset.search)"
                                    @if ($child['newTab']) target="_blank" rel="noopener" @endif
                                >
                                    <span class="zz-more-icon"><x-filament::icon :icon="$child['icon']" class="h-5 w-5" /></span>
                                    <span class="zz-more-copy"><b>{{ $child['label'] }}</b></span>
                                    @if ($child['badge'])<span class="zz-more-badge">{{ \App\Support\BanglaDigits::localize((string) $child['badge']) }}</span>@endif
                                </a>
                            @endforeach
                        </div>
                    @endif
                @endforeach
            @endforeach
        </div>

        {{-- Create popups stay outside the <nav>: its backdrop blur would pin fixed modals to the bar. --}}
        <x-filament-actions::modals />
        @endif
    @endif
</div>
