{{--
    Reseller portal Products: the phone-first "quick edit list" (owner pick, design C, 2026-11-05).
    A summary strip (title, search, the three counts), one compact row per product, and the tapped
    row open in place with the price stepper, +% chips, the live profit and the share actions.
    Every number comes from Products::rowFor() (this reseller's own picks only).
--}}
@php
    use App\Support\ClipboardCopy;
    use Illuminate\Support\Js;

    $counts = $this->counts;
    $products = $this->products->take($this->limit);
    $selectedIds = array_map('intval', $this->selected);
    $step = \App\Filament\Reseller\Pages\Products::PRICE_STEP;
    $iconBtn = 'flex h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-white/40 text-white transition hover:bg-white/10';
    $outlineBtn = 'flex h-14 flex-col items-center justify-center gap-1 rounded-xl border border-gray-300 bg-white px-1 text-[11px] font-medium text-gray-800 transition hover:bg-gray-50 dark:border-white/15 dark:bg-white/5 dark:text-gray-100 dark:hover:bg-white/10';
    $chipBtn = 'flex h-9 flex-1 items-center justify-center whitespace-nowrap rounded-full border border-gray-300 px-2 text-[13px] font-medium text-gray-800 transition hover:bg-gray-50 dark:border-white/15 dark:text-gray-100 dark:hover:bg-white/10';
@endphp

<x-filament-panels::page>
    <div class="mx-auto w-full max-w-4xl space-y-3 pb-24 lg:pb-0" data-reseller-products>
        {{-- Summary strip --}}
        <div class="rounded-2xl bg-primary-600 p-4 text-white shadow-sm" x-data="{ filters: @js($this->categoryId !== null || $this->sort !== 'name') }">
            <div class="flex items-center justify-between gap-2">
                <h1 class="text-[22px] font-bold leading-tight">{{ __('Products') }}</h1>
                <div class="flex items-center gap-2">
                    {{-- The page has no Filament header, so its Guide button (video guide) sits in the strip. --}}
                    <button type="button" class="inline-flex h-11 items-center gap-1.5 rounded-xl border border-white/40 px-3 text-sm font-semibold text-white transition hover:bg-white/10" data-rg-open="products" title="{{ __('Watch a short video guide for this page') }}">
                        <svg viewBox="0 0 20 20" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M6.3 3.8a1 1 0 0 1 1.5-.86l8 5.2a1 1 0 0 1 0 1.72l-8 5.2A1 1 0 0 1 6.3 14.2V3.8Z"/></svg>
                        <span>{{ __('Guide') }}</span>
                    </button>
                    <button type="button" wire:click="toggleSelecting" class="h-11 rounded-xl border border-white/40 px-3 text-sm font-semibold text-white transition hover:bg-white/10" data-products-select>
                        {{ $this->selecting ? __('Done') : __('Select') }}
                    </button>
                    <button type="button" x-on:click="filters = ! filters" class="{{ $iconBtn }}" aria-label="{{ __('Filters') }}" x-bind:aria-expanded="filters">
                        <x-filament::icon icon="heroicon-o-adjustments-horizontal" class="h-5 w-5" />
                    </button>
                </div>
            </div>

            <label class="mt-3 flex h-11 items-center gap-2 rounded-xl bg-white px-3 text-gray-600">
                <x-filament::icon icon="heroicon-o-magnifying-glass" class="h-[18px] w-[18px] shrink-0" />
                <input
                    type="search"
                    wire:model.live.debounce.400ms="search"
                    placeholder="{{ __('Search name or SKU...') }}"
                    class="w-full border-0 bg-transparent p-0 text-base text-gray-900 placeholder:text-gray-500 focus:outline-none focus:ring-0"
                    data-products-search
                />
            </label>

            <div x-show="filters" x-cloak class="mt-3 grid gap-2 sm:grid-cols-2">
                <select wire:model.live="categoryId" class="h-11 w-full rounded-xl border-0 bg-white px-3 text-base text-gray-900 focus:ring-0" aria-label="{{ __('Category') }}">
                    <option value="">{{ __('All categories') }}</option>
                    @foreach ($this->categories as $categoryId => $categoryName)
                        <option value="{{ $categoryId }}">{{ $categoryName }}</option>
                    @endforeach
                </select>
                <select wire:model.live="sort" class="h-11 w-full rounded-xl border-0 bg-white px-3 text-base text-gray-900 focus:ring-0" aria-label="{{ __('Sort by') }}" data-products-sort>
                    <option value="name">{{ __('Sort: Name') }}</option>
                    <option value="profit">{{ __('Sort: Most profit') }}</option>
                    <option value="newest">{{ __('Sort: Newest') }}</option>
                </select>
            </div>

            <div class="mt-3 flex flex-wrap gap-x-4 gap-y-1 text-[13px]">
                @foreach ([['in_store', __('In my store')], ['not_added', __('Not in my store')], ['no_rate', __('No wholesale rate')], ['low_stock', __('Low stock')]] as [$key, $label])
                    <button
                        type="button"
                        wire:click="setFilter('{{ $key }}')"
                        @class([
                            'flex min-h-[32px] items-baseline gap-1 border-b-2 py-1 transition',
                            'border-white font-semibold' => $this->filter === $key,
                            'border-transparent opacity-90 hover:opacity-100' => $this->filter !== $key,
                        ])
                        data-products-filter="{{ $key }}"
                    >
                        <b class="text-base">{{ \App\Support\BanglaDigits::number($counts[$key]) }}</b> {{ $label }}
                    </button>
                @endforeach
            </div>
        </div>

        {{-- Rows --}}
        <div class="space-y-2" data-products-list>
            @forelse ($products as $product)
                @php
                    $row = $this->rowFor($product);
                    $open = $this->expanded === $row['id'];
                    $ticked = in_array($row['id'], $selectedIds, true);
                @endphp

                <div
                    wire:key="product-{{ $row['id'] }}"
                    @class([
                        'overflow-hidden rounded-2xl bg-white shadow-sm dark:bg-gray-900',
                        'border-2 border-primary-600' => $open,
                        'border border-gray-200 dark:border-white/10' => ! $open,
                    ])
                    data-product-row="{{ $row['id'] }}"
                >
                    <div class="flex min-h-[68px] items-center gap-3 px-3 py-2">
                        @if ($this->selecting)
                            <input
                                type="checkbox"
                                wire:click="toggleSelected({{ $row['id'] }})"
                                @checked($ticked)
                                class="h-5 w-5 shrink-0 rounded border-gray-300 text-primary-600 focus:ring-primary-500"
                                aria-label="{{ $row['name'] }}"
                            />
                        @endif

                        <button type="button" wire:click="toggleExpand({{ $row['id'] }})" class="flex min-w-0 flex-1 items-center gap-3 text-left" aria-expanded="{{ $open ? 'true' : 'false' }}">
                            <span @class(['flex shrink-0 items-center justify-center overflow-hidden rounded-[10px] bg-gray-100 text-gray-400 dark:bg-white/10', 'h-14 w-14' => $open, 'h-12 w-12' => ! $open])>
                                @if ($row['image'])
                                    <img src="{{ $row['image'] }}" alt="" loading="lazy" class="h-full w-full object-cover">
                                @else
                                    <x-filament::icon icon="heroicon-o-photo" class="h-6 w-6" />
                                @endif
                            </span>

                            <span class="min-w-0 flex-1">
                                <span @class(['block font-semibold text-gray-950 dark:text-white', 'text-base' => $open, 'truncate text-[15px]' => ! $open])>{{ $row['name'] }}</span>
                                <span class="mt-0.5 block truncate text-xs text-gray-600 dark:text-gray-400">{{ $row['subtitle'] }}</span>
                                @if ($row['lowStock'])
                                    <span class="mt-1 inline-block rounded-full bg-warning-100 px-2 py-0.5 text-[11px] font-semibold text-warning-800 dark:bg-warning-500/20 dark:text-warning-300" data-low-stock="{{ $row['id'] }}">{{ __('Low stock') }}</span>
                                @endif
                            </span>

                            @unless ($open)
                                <span class="hidden shrink-0 gap-6 text-right text-sm lg:flex">
                                    <span>
                                        <span class="block text-[11px] text-gray-500 dark:text-gray-400">{{ __('Suggested price') }}</span>
                                        <span class="font-medium">{{ $row['suggested'] }}</span>
                                    </span>
                                    <span>
                                        <span class="block text-[11px] text-gray-500 dark:text-gray-400">{{ __('Your cost') }}</span>
                                        <span class="font-medium">{{ $row['cost'] }}</span>
                                    </span>
                                </span>

                                <span class="shrink-0 text-right">
                                    <span class="block text-[15px] font-bold text-gray-950 dark:text-white">{{ $row['priceLabel'] }}</span>
                                    <span @class(['block text-xs font-semibold', 'text-success-700 dark:text-success-400' => $row['hasProfit'], 'text-gray-500 dark:text-gray-400' => ! $row['hasProfit']])>
                                        {{ $row['hasProfit'] ? '+' : '' }}{{ $row['profitLabel'] }}
                                    </span>
                                </span>
                            @endunless
                        </button>

                        @if ($open)
                            <button type="button" wire:click="toggleExpand({{ $row['id'] }})" class="flex h-11 w-9 shrink-0 items-center justify-center text-gray-500" aria-label="{{ __('Close') }}">
                                <x-filament::icon icon="heroicon-o-chevron-up" class="h-5 w-5" />
                            </button>
                        @else
                            <button
                                type="button"
                                role="switch"
                                aria-checked="{{ $row['inStore'] ? 'true' : 'false' }}"
                                aria-label="{{ $row['inStore'] ? __('Remove from my store') : __('Add to my store') }}"
                                wire:click="toggleStore({{ $row['id'] }})"
                                class="flex h-11 w-11 shrink-0 items-center justify-end"
                                data-store-switch="{{ $row['id'] }}"
                            >
                                <span @class(['flex h-[26px] w-11 items-center rounded-full p-[3px] transition', 'justify-end bg-primary-600' => $row['inStore'], 'justify-start bg-gray-300 dark:bg-gray-600' => ! $row['inStore']])>
                                    <span class="block h-5 w-5 rounded-full bg-white shadow"></span>
                                </span>
                            </button>
                        @endif
                    </div>

                    @if ($open)
                        <div class="grid gap-3 px-3 pb-3 lg:grid-cols-2 lg:gap-6" data-product-panel="{{ $row['id'] }}">
                            <div class="min-w-0 space-y-3">
                                <div class="flex justify-between gap-2 text-[13px] text-gray-600 dark:text-gray-400">
                                    <span>{{ __('Suggested :amount', ['amount' => $row['suggested']]) }}</span>
                                    <span class="text-right">{{ __('You pay the store :amount', ['amount' => $row['cost']]) }}</span>
                                </div>

                                @if ($row['hasVariants'])
                                    @if ($row['inStore'])
                                        <button
                                            type="button"
                                            wire:click="mountAction('variationPrices', { product: {{ $row['id'] }} })"
                                            class="flex h-12 w-full items-center justify-center gap-2 rounded-xl bg-primary-600 px-4 text-[15px] font-semibold text-white transition hover:bg-primary-500"
                                        >
                                            <x-filament::icon icon="heroicon-o-adjustments-horizontal" class="h-5 w-5" />
                                            {{ __('Variation prices') }}
                                        </button>
                                    @endif
                                @elseif ($row['canPrice'])
                                    <div>
                                        <div class="mb-1.5 text-xs font-semibold text-gray-600 dark:text-gray-400">{{ __('Your price') }}</div>
                                        <div class="flex items-center gap-2">
                                            <button type="button" wire:click="stepPrice({{ $row['id'] }}, -1)" class="h-[52px] w-[52px] shrink-0 rounded-[14px] border border-gray-300 bg-white text-2xl text-gray-900 transition hover:bg-gray-50 dark:border-white/15 dark:bg-white/5 dark:text-white" aria-label="{{ __('Lower price') }}" data-price-down>−</button>
                                            <input
                                                type="number"
                                                inputmode="decimal"
                                                step="any"
                                                min="0"
                                                value="{{ $row['price'] }}"
                                                wire:key="price-{{ $row['id'] }}-{{ $row['price'] }}"
                                                wire:change="savePrice({{ $row['id'] }}, $event.target.value)"
                                                class="h-[52px] w-0 min-w-0 flex-1 rounded-[14px] border-2 border-primary-600 bg-white text-center text-2xl font-bold text-gray-950 focus:outline-none focus:ring-0 dark:bg-gray-900 dark:text-white"
                                                aria-label="{{ __('Your price') }}"
                                                data-price-input
                                            />
                                            <button type="button" wire:click="stepPrice({{ $row['id'] }}, 1)" class="h-[52px] w-[52px] shrink-0 rounded-[14px] border border-gray-300 bg-white text-2xl text-gray-900 transition hover:bg-gray-50 dark:border-white/15 dark:bg-white/5 dark:text-white" aria-label="{{ __('Raise price') }}" data-price-up>+</button>
                                        </div>
                                    </div>
                                @elseif (! $row['hasRate'])
                                    <p class="rounded-xl bg-gray-100 px-3 py-2 text-sm text-gray-700 dark:bg-white/5 dark:text-gray-300">{{ __('No wholesale rate') }}</p>
                                @endif

                                @if ($row['inStore'] && $row['hasRate'])
                                    <div class="flex gap-2">
                                        @foreach ([10, 20, 30] as $percent)
                                            <button type="button" wire:click="applyPercent({{ $row['id'] }}, {{ $percent }})" class="{{ $chipBtn }}" data-percent="{{ $percent }}">+{{ \App\Support\BanglaDigits::number($percent) }}%</button>
                                        @endforeach
                                        <button type="button" wire:click="applyPercent({{ $row['id'] }}, 0)" class="{{ $chipBtn }} !flex-[1.6] !border-transparent bg-gray-100 dark:!bg-white/10" data-percent="0">{{ __('= Suggested') }}</button>
                                    </div>

                                    <div class="flex items-baseline justify-between rounded-xl bg-success-50 px-3 py-2.5 dark:bg-success-500/10">
                                        <span class="text-[13px] text-success-800 dark:text-success-300">{{ __('Your profit per unit') }}</span>
                                        <span class="text-[22px] font-bold text-success-700 dark:text-success-400" data-profit>{{ $row['profitLabel'] }}</span>
                                    </div>
                                @endif
                            </div>

                            <div class="min-w-0 space-y-3">
                                <div class="grid grid-cols-4 gap-2">
                                    {{-- Before the minimum store setup is done the share buttons only warn (owner request 2026-12-10). --}}
                                    @if ($this->storeIsSetUp())
                                        <a href="{{ $row['whatsappUrl'] }}" target="_blank" rel="noopener" class="{{ $outlineBtn }}">
                                            <x-filament::icon icon="heroicon-o-share" class="h-5 w-5" />
                                            {{ __('WhatsApp') }}
                                        </a>
                                        <button type="button" x-on:click="{{ ClipboardCopy::alpineHandler($row['storeUrl'], __('Copied to clipboard')) }}" class="{{ $outlineBtn }}">
                                            <x-filament::icon icon="heroicon-o-link" class="h-5 w-5" />
                                            {{ __('Copy link') }}
                                        </button>
                                    @else
                                        <button type="button" wire:click="warnStoreNotSetUp" data-store-not-set-up class="{{ $outlineBtn }}">
                                            <x-filament::icon icon="heroicon-o-share" class="h-5 w-5" />
                                            {{ __('WhatsApp') }}
                                        </button>
                                        <button type="button" wire:click="warnStoreNotSetUp" data-store-not-set-up class="{{ $outlineBtn }}">
                                            <x-filament::icon icon="heroicon-o-link" class="h-5 w-5" />
                                            {{ __('Copy link') }}
                                        </button>
                                    @endif
                                    @if ($row['hasPhotos'])
                                        <a href="{{ $row['photosUrl'] }}" target="_blank" rel="noopener" class="{{ $outlineBtn }}">
                                            <x-filament::icon icon="heroicon-o-arrow-down-tray" class="h-5 w-5" />
                                            {{ __('Photos') }}
                                        </a>
                                    @else
                                        <span class="{{ $outlineBtn }} cursor-not-allowed opacity-40" aria-disabled="true">
                                            <x-filament::icon icon="heroicon-o-arrow-down-tray" class="h-5 w-5" />
                                            {{ __('Photos') }}
                                        </span>
                                    @endif
                                    <button type="button" wire:click="mountAction('viewDetails', { product: {{ $row['id'] }} })" class="{{ $outlineBtn }}" data-product-details>
                                        <x-filament::icon icon="heroicon-o-eye" class="h-5 w-5" />
                                        {{ __('Details') }}
                                    </button>
                                </div>

                                @if ($row['caption'] !== null)
                                    <button
                                        type="button"
                                        @if ($this->storeIsSetUp())
                                            x-on:click="{{ ClipboardCopy::alpineHandler($row['caption'], __('Copied to clipboard')) }}"
                                        @else
                                            wire:click="warnStoreNotSetUp"
                                        @endif
                                        class="flex h-12 w-full items-center justify-center gap-2 rounded-xl border border-gray-300 bg-white text-sm font-semibold text-gray-800 transition hover:bg-gray-50 dark:border-white/15 dark:bg-white/5 dark:text-gray-100 dark:hover:bg-white/10"
                                        data-copy-caption
                                    >
                                        <x-filament::icon icon="heroicon-o-clipboard-document" class="h-5 w-5" />
                                        {{ __('Copy caption') }}
                                    </button>
                                @endif

                                @if ($row['inStore'])
                                    <button type="button" wire:click="toggleStore({{ $row['id'] }})" class="h-12 w-full rounded-xl border border-gray-300 bg-white text-sm font-semibold text-danger-600 transition hover:bg-danger-50 dark:border-white/15 dark:bg-white/5 dark:text-danger-400" data-remove-from-store>
                                        {{ __('Remove from my store') }}
                                    </button>
                                @else
                                    <button type="button" wire:click="toggleStore({{ $row['id'] }})" class="h-12 w-full rounded-xl bg-primary-600 text-sm font-semibold text-white transition hover:bg-primary-500" data-add-to-store>
                                        {{ __('Add to my store') }}
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endif
                </div>
            @empty
                <div class="rounded-2xl border border-dashed border-gray-300 px-4 py-10 text-center text-sm text-gray-600 dark:border-white/15 dark:text-gray-400" data-products-empty>
                    {{ __('No products found.') }}
                </div>
            @endforelse
        </div>

        @if ($this->hasMore)
            <button type="button" wire:click="showMore" class="h-12 w-full rounded-xl border border-gray-300 bg-white text-sm font-semibold text-gray-800 transition hover:bg-gray-50 dark:border-white/15 dark:bg-white/5 dark:text-gray-100" data-products-more>
                {{ __('Show more') }}
            </button>
        @endif

        {{-- Select mode: the bulk bar (above the phone tab bar) --}}
        @if ($this->selecting)
            <div class="fixed inset-x-3 bottom-20 z-30 mx-auto flex max-w-3xl flex-wrap items-center gap-2 rounded-2xl bg-gray-900 p-2 pl-4 text-white shadow-xl lg:bottom-4" data-products-bulk-bar>
                <span class="flex-1 text-sm font-semibold">{{ __(':count selected', ['count' => \App\Support\BanglaDigits::number(count($selectedIds))]) }}</span>
                <button type="button" wire:click="mountAction('bulkSetPrice')" @disabled($selectedIds === []) class="h-11 rounded-xl border border-white/35 px-3 text-sm font-semibold disabled:opacity-40">{{ __('Set price = suggested + %') }}</button>
                <button type="button" wire:click="mountAction('bulkRemoveFromStore')" @disabled($selectedIds === []) class="h-11 rounded-xl border border-white/35 px-3 text-sm font-semibold disabled:opacity-40">{{ __('Remove from store') }}</button>
                <button type="button" wire:click="mountAction('bulkAddToStore')" @disabled($selectedIds === []) class="h-11 rounded-xl bg-primary-600 px-3 text-sm font-semibold text-white disabled:opacity-40">{{ __('Add to store') }}</button>
            </div>
        @endif
    </div>
</x-filament-panels::page>
