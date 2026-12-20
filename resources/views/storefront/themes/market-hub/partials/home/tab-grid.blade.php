{{--
    Market Hub home: "Suggested today" (DESIGN.md §3 item 12): a heading with "View all", large pill tabs with an icon
    (only with two or more tabs) and per tab a product grid of up to two rows (10 cards on desktop). Alpine switches
    the tabs; without JavaScript the first tab shows.
    Variables:
      $key          string, unique id part for this block.
      $title        string, the section title.
      $tabs         list of ['label' => string, 'products' => Collection, 'icon' => 'flame'|'bolt'|'star'|null,
                    'badges' => list]; tabs without products are skipped. A tab without an icon (the "% off" tabs)
                    shows its label only.
      $company      App\Models\Company.
      $previewSlug  ?string.
      $viewAllUrl   ?string, the "View all" link.
    Markers: [data-mh-tab-grid="{key}"], [data-mh-tab-grid-tab], [data-mh-tab-grid-panel].
--}}
@php
    $gridKey = \Illuminate\Support\Str::slug((string) ($key ?? 'tab-grid')) ?: 'tab-grid';
    $gridTabs = collect($tabs ?? [])
        ->map(fn ($tab): array => [
            'label' => (string) ($tab['label'] ?? ''),
            'products' => collect($tab['products'] ?? [])->take(10)->values(),
            'icon' => $tab['icon'] ?? null,
            'badges' => array_values((array) ($tab['badges'] ?? [])),
        ])
        ->filter(fn (array $tab): bool => $tab['products']->isNotEmpty())
        ->values();
    // Decorative icons for the pill tabs.
    $gridIcons = [
        'flame' => 'M15.362 5.214A8.252 8.252 0 0 1 12 21 8.25 8.25 0 0 1 6.038 7.047 8.287 8.287 0 0 0 9 9.601a8.983 8.983 0 0 1 3.361-6.867 8.21 8.21 0 0 0 3 2.48Z M12 18a3.75 3.75 0 0 0 .495-7.468 5.99 5.99 0 0 0-1.925 3.547 5.975 5.975 0 0 1-2.133-1.001A3.75 3.75 0 0 0 12 18Z',
        'bolt' => 'm3.75 13.5 10.5-11.25L12 10.5h8.25L9.75 21.75 12 13.5H3.75Z',
        'star' => 'M11.48 3.499a.562.562 0 0 1 1.04 0l2.125 5.111a.563.563 0 0 0 .475.345l5.518.442c.499.04.701.663.321.988l-4.204 3.602a.563.563 0 0 0-.182.557l1.285 5.385a.562.562 0 0 1-.84.61l-4.725-2.885a.562.562 0 0 0-.586 0L6.982 20.54a.562.562 0 0 1-.84-.61l1.285-5.386a.562.562 0 0 0-.182-.557l-4.204-3.602a.562.562 0 0 1 .321-.988l5.518-.442a.563.563 0 0 0 .475-.345L11.48 3.5Z',
        'tag' => 'M9.568 3H5.25A2.25 2.25 0 0 0 3 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 0 0 5.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 0 0 9.568 3Z M6 6h.008v.008H6V6Z',
    ];
@endphp

@if ($gridTabs->isNotEmpty())
    <section class="mh-section" aria-labelledby="mh-{{ $gridKey }}-title" data-mh-tab-grid="{{ $gridKey }}" x-data="{ active: 0 }">
        <div class="mh-container">
            @include('storefront.themes.market-hub.partials.section-heading', [
                'title' => $title,
                'url' => $viewAllUrl ?? null,
                'urlLabel' => null,
                'id' => 'mh-'.$gridKey.'-title',
                'tag' => 'h2',
                'aside' => null,
            ])

            @if ($gridTabs->count() > 1)
                <div class="mh-scroll-x -mx-[var(--mh-gutter)] mb-5 px-[var(--mh-gutter)] lg:mb-12">
                    <div class="flex gap-2.5 lg:gap-3" role="tablist" aria-label="{{ $title }}">
                        @foreach ($gridTabs as $gridIndex => $gridTab)
                            <button
                                type="button"
                                class="mh-chip mh-home-pill-tab"
                                role="tab"
                                id="mh-{{ $gridKey }}-tab-{{ $gridIndex }}"
                                aria-controls="mh-{{ $gridKey }}-panel-{{ $gridIndex }}"
                                aria-selected="{{ $gridIndex === 0 ? 'true' : 'false' }}"
                                :aria-selected="(active === {{ $gridIndex }}).toString()"
                                tabindex="{{ $gridIndex === 0 ? '0' : '-1' }}"
                                :tabindex="active === {{ $gridIndex }} ? 0 : -1"
                                @click="active = {{ $gridIndex }}"
                                @keydown.arrow-right.prevent="active = Math.min(active + 1, {{ $gridTabs->count() - 1 }}); $nextTick(() => $el.parentElement.children[active].focus())"
                                @keydown.arrow-left.prevent="active = Math.max(active - 1, 0); $nextTick(() => $el.parentElement.children[active].focus())"
                                data-mh-tab-grid-tab
                            >
                                @if ($gridTab['icon'] && isset($gridIcons[$gridTab['icon']]))
                                    <svg class="h-4 w-4 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="{{ $gridIcons[$gridTab['icon']] }}"/></svg>
                                @endif
                                {{ $gridTab['label'] }}
                            </button>
                        @endforeach
                    </div>
                </div>
            @endif

            @foreach ($gridTabs as $gridIndex => $gridTab)
                <div
                    id="mh-{{ $gridKey }}-panel-{{ $gridIndex }}"
                    @if ($gridTabs->count() > 1) role="tabpanel" aria-labelledby="mh-{{ $gridKey }}-tab-{{ $gridIndex }}" @endif
                    data-mh-tab-grid-panel="{{ $gridIndex }}"
                    @if ($gridIndex > 0) x-cloak hidden @endif
                    x-show="active === {{ $gridIndex }}"
                    :hidden="active !== {{ $gridIndex }}"
                >
                    <ul class="mh-grid">
                        @foreach ($gridTab['products'] as $gridProduct)
                            <li class="min-w-0">
                                @include('storefront.themes.market-hub.partials.product-card', [
                                    'product' => $gridProduct,
                                    'company' => $company,
                                    'previewSlug' => $previewSlug ?? null,
                                    'badges' => $gridTab['badges'],
                                    'featured' => false,
                                    'showCategory' => false,
                                    'imageLoading' => 'lazy',
                                ])
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endforeach
        </div>
    </section>
@endif
