<x-filament-panels::page>
    <div class="grid items-start gap-4 md:grid-cols-2 xl:grid-cols-3">
        @foreach ($cards as $card)
            <x-filament::section :icon="$card['icon']" :heading="$card['label']" data-zz-settings-card>
                <ul class="grid gap-y-3">
                    @foreach ($card['items'] as $item)
                        <li>
                            <x-filament::link
                                :href="$item->getUrl()"
                                :icon="$item->getIcon()"
                                :badge="$item->getBadge()"
                                color="gray"
                                weight="medium"
                            >
                                {{ __($item->getLabel()) }}
                            </x-filament::link>
                        </li>
                    @endforeach
                </ul>
            </x-filament::section>
        @endforeach
    </div>
</x-filament-panels::page>
