{{-- The tabs of a menu section (App\Support\Menu\AdminMenu::tabsFor()): Filament's own tabs, "More" for the rest. --}}
{{-- The open tab is scrolled into view; again once the fonts are in, which make the Bangla names wider. --}}
<div class="zz-section-tabs" data-zz-section-tabs x-data x-init="const show = () => $el.querySelectorAll('.fi-tabs').forEach((row) => { const open = row.querySelector('.fi-active'); if (! open) return; const past = open.getBoundingClientRect().right - row.getBoundingClientRect().right; if (past > 0) row.scrollLeft += past + 24 }); show(); document.fonts.ready.then(show); setTimeout(show, 400)">
    @foreach ([['items' => $tabs, 'overflow' => $more, 'level' => 'section'], ['items' => $pages, 'overflow' => $morePages, 'level' => 'page']] as $row)
        @if ($row['items'] !== [] || $row['overflow'] !== [])
            <x-filament::tabs :contained="false" data-zz-tab-level="{{ $row['level'] }}">
                @foreach ($row['items'] as $tab)
                    <x-filament::tabs.item
                        tag="a"
                        :href="$tab['url']"
                        :active="$tab['active']"
                        :badge="$tab['badge'] === null ? null : \App\Support\BanglaDigits::localize($tab['badge'])"
                        :badge-color="$tab['badgeColor'] ?? null"
                    >
                        {{ $tab['label'] }}
                    </x-filament::tabs.item>
                @endforeach

                @if ($row['overflow'] !== [])
                    @php $current = collect($row['overflow'])->firstWhere('active', true); @endphp

                    <x-filament::dropdown placement="bottom-start" teleport>
                        <x-slot name="trigger">
                            <x-filament::tabs.item :active="$current !== null" icon="heroicon-o-chevron-down" icon-position="after">
                                {{ $current['label'] ?? __('More') }}
                            </x-filament::tabs.item>
                        </x-slot>

                        <x-filament::dropdown.list>
                            @foreach ($row['overflow'] as $link)
                                <x-filament::dropdown.list.item
                                    tag="a"
                                    :href="$link['url']"
                                    :badge="$link['badge'] === null ? null : \App\Support\BanglaDigits::localize($link['badge'])"
                                    :badge-color="$link['badgeColor'] ?? null"
                                    :color="$link['active'] ? 'primary' : 'gray'"
                                >
                                    {{ $link['label'] }}
                                </x-filament::dropdown.list.item>
                            @endforeach
                        </x-filament::dropdown.list>
                    </x-filament::dropdown>
                @endif
            </x-filament::tabs>
        @endif
    @endforeach
</div>
