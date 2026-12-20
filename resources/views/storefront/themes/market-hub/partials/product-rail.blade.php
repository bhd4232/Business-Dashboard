{{--
    Market Hub tabbed product row (DESIGN.md §3 items 10, 12, 14): a heading with an optional "View all" link,
    chip tabs (only when there are two or more tabs), and per tab a sideways scroll-snap row of product cards with
    previous / next arrows. Alpine (resources/js/app.js) switches the tabs; without JavaScript the first tab shows
    and the row still scrolls by touch / trackpad.

    Variables:
      $tabs         list of tabs (required); each tab is an array:
                      'label'    string   chip text (admin data or a translated label)
                      'products' Collection of App\Models\Product (tabs without products are skipped)
                      'badges'   list<string>, optional: badge keys passed to every card of the tab ('new', 'best', 'top')
                      'url'      ?string, optional: the "View all" link while this tab is active
      $title        string (required): the section title.
      $key          string (required): a unique id for this rail on the page (letters, digits, dashes), used for ids.
      $company      App\Models\Company (required).
      $previewSlug  ?string, optional.
      $viewAllUrl   ?string, optional: the "View all" link when the active tab has no 'url' of its own.
      $panel        bool, optional: draw the section inside a soft rounded panel (.mh-panel).
    Pass every variable explicitly (null when unused): Blade's @include also sees the page's own variables.
    Markers: [data-mh-rail="{key}"], [data-mh-rail-tab], [data-mh-rail-panel], [data-mh-rail-track].
--}}
@php
    $railKey = \Illuminate\Support\Str::slug((string) ($key ?? 'rail')) ?: 'rail';
    $railTabs = collect($tabs ?? [])
        ->map(fn ($tab): array => [
            'label' => (string) ($tab['label'] ?? ''),
            'products' => collect($tab['products'] ?? [])->values(),
            'badges' => array_values((array) ($tab['badges'] ?? [])),
            'url' => $tab['url'] ?? null,
        ])
        ->filter(fn (array $tab): bool => $tab['products']->isNotEmpty())
        ->values();
    $railDefaultUrl = $viewAllUrl ?? null;
    $railUrls = $railTabs->map(fn (array $tab): ?string => $tab['url'] ?: $railDefaultUrl)->all();
@endphp

@if ($railTabs->isNotEmpty())
    <section
        class="mh-section"
        aria-labelledby="mh-rail-{{ $railKey }}-title"
        data-mh-rail="{{ $railKey }}"
        x-data="{
            active: 0,
            atStart: true,
            atEnd: false,
            pages: 1,
            page: 0,
            urls: @js($railUrls),
            track() {
                return this.$root.querySelector('[data-mh-rail-panel=&quot;' + this.active + '&quot;] [data-mh-rail-track]');
            },
            update() {
                const track = this.track();
                if (! track) { return; }
                this.atStart = track.scrollLeft <= 4;
                this.atEnd = track.scrollLeft + track.clientWidth >= track.scrollWidth - 4;
                this.pages = Math.max(1, Math.ceil((track.scrollWidth - 4) / track.clientWidth));
                this.page = this.atEnd ? this.pages - 1 : Math.round(track.scrollLeft / track.clientWidth);
            },
            goTo(index) {
                const track = this.track();
                if (! track) { return; }
                const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                track.scrollTo({ left: index * track.clientWidth, behavior: reduced ? 'auto' : 'smooth' });
            },
            go(direction) {
                const track = this.track();
                if (! track) { return; }
                const reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
                track.scrollBy({ left: direction * track.clientWidth, behavior: reduced ? 'auto' : 'smooth' });
            },
            select(index) {
                this.active = index;
                this.$nextTick(() => this.update());
            },
        }"
        x-init="$nextTick(() => update())"
        @resize.window.debounce.150ms="update()"
    >
        <div class="mh-container">
            <div class="{{ ($panel ?? false) ? 'mh-panel' : '' }}">
                @php
                    // Paging is the dots pill under the row (as in the design), not arrows in the heading.
                    $railArrows = '';
                    $railHasTabs = $railTabs->count() > 1;
                @endphp
                <div class="mb-5 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 lg:mb-6">
                    <h2 class="mh-section-title" id="mh-rail-{{ $railKey }}-title">{{ $title }}</h2>
                    <div class="flex items-center gap-4">
                        @if ($railUrls[0] ?? null)
                            <a class="mh-view-all" href="{{ $railUrls[0] }}" :href="urls[active]" x-show="urls[active]">
                                {{ __('View all') }}
                                <svg class="h-4 w-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
                            </a>
                        @endif
                        @unless ($railHasTabs)
                            {!! $railArrows !!}
                        @endunless
                    </div>
                </div>

                @if ($railHasTabs)
                    <div class="mb-5 flex items-center gap-3 lg:mb-8">
                        <div class="mh-scroll-x flex min-w-0 flex-1 gap-2.5" role="tablist" aria-label="{{ $title }}">
                            @foreach ($railTabs as $tabIndex => $railTab)
                                <button
                                    type="button"
                                    class="mh-chip"
                                    role="tab"
                                    id="mh-rail-{{ $railKey }}-tab-{{ $tabIndex }}"
                                    aria-controls="mh-rail-{{ $railKey }}-panel-{{ $tabIndex }}"
                                    aria-selected="{{ $tabIndex === 0 ? 'true' : 'false' }}"
                                    :aria-selected="(active === {{ $tabIndex }}).toString()"
                                    tabindex="{{ $tabIndex === 0 ? '0' : '-1' }}"
                                    :tabindex="active === {{ $tabIndex }} ? 0 : -1"
                                    @click="select({{ $tabIndex }})"
                                    @keydown.arrow-right.prevent="select(Math.min(active + 1, {{ $railTabs->count() - 1 }})); $nextTick(() => $el.parentElement.children[active].focus())"
                                    @keydown.arrow-left.prevent="select(Math.max(active - 1, 0)); $nextTick(() => $el.parentElement.children[active].focus())"
                                    data-mh-rail-tab
                                >{{ $railTab['label'] }}</button>
                            @endforeach
                        </div>
                        {!! $railArrows !!}
                    </div>
                @endif

                @foreach ($railTabs as $tabIndex => $railTab)
                    <div
                        id="mh-rail-{{ $railKey }}-panel-{{ $tabIndex }}"
                        @if ($railTabs->count() > 1) role="tabpanel" aria-labelledby="mh-rail-{{ $railKey }}-tab-{{ $tabIndex }}" @endif
                        data-mh-rail-panel="{{ $tabIndex }}"
                        @if ($tabIndex > 0) x-cloak @endif
                        x-show="active === {{ $tabIndex }}"
                        @if ($tabIndex > 0) hidden @endif
                        :hidden="active !== {{ $tabIndex }}"
                    >
                        <ul class="mh-rail mh-scroll-x pb-1" data-mh-rail-track @scroll.debounce.60ms="update()">
                            @foreach ($railTab['products'] as $railProduct)
                                <li>
                                    @include('storefront.themes.market-hub.partials.product-card', [
                                        'product' => $railProduct,
                                        'badges' => $railTab['badges'],
                                        'featured' => false,
                                        'showCategory' => false,
                                        'imageLoading' => 'lazy',
                                    ])
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endforeach
                <div class="mt-6 flex justify-center lg:mt-10" x-show="pages > 1" x-cloak data-mh-rail-pager><div class="mh-dots">
                    <button type="button" class="mh-dots-arrow" @click="go(-1)" :disabled="atStart" aria-label="{{ __('Previous products') }}"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg></button>
                    <template x-for="index in pages" :key="index">
                        <button type="button" class="mh-dot" :class="{ 'is-active': page === index - 1 }" @click="goTo(index - 1)" :aria-label="'{{ __('Page') }} ' + index" :aria-current="page === index - 1 ? 'true' : 'false'"></button>
                    </template>
                    <button type="button" class="mh-dots-arrow" @click="go(1)" :disabled="atEnd" aria-label="{{ __('Next products') }}"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg></button>
                </div></div>
            </div>
        </div>
    </section>
@endif
