<x-filament-panels::page>
    @php
        $report = $this->report();
        $summary = $report['summary'] ?? null;
        $products = $report['product_pages'] ?? [];
        $activeProduct = collect($products)->firstWhere('product_id', $this->selectedProductId)
            ?? ($products[0] ?? null);
        $activeProductId = $activeProduct['product_id'] ?? null;
        $activePurchase = $this->selectedPurchaseId !== null && $report
            ? collect($report['purchases'])->firstWhere('purchase_id', $this->selectedPurchaseId)
            : null;
        $showPurchase = $activePurchase !== null;
        $batchesByPurchase = $report ? collect($report['batches'])->groupBy('purchase_id') : collect();
        $productPurchases = $activeProduct
            ? collect($activeProduct['batches'])->pluck('purchase_id')->unique()->count()
            : 0;
        $unitSegments = $activeProduct ? [
            'sold' => [__('Sold'), $activeProduct['units']['sold']],
            'in_stock' => [__('In stock'), $activeProduct['units']['in_stock']],
            'short' => [__('Short'), $activeProduct['units']['short']],
            'damaged' => [__('Damaged'), $activeProduct['units']['damaged']],
            'damaged_after' => [__('Damaged after'), $activeProduct['units']['damaged_after']],
            'adjusted_out' => [__('Adjusted out'), $activeProduct['units']['adjusted_out']],
        ] : [];
        $supplierOptions = $this->supplierOptions();
        $productOptions = $this->productOptions();
        $filterSupplierName = $supplierOptions[$this->supplierId] ?? null;
        $filterProductName = $productOptions[$this->productId] ?? null;
        $filterSummary = implode(' · ', $filterSupplierName
            ? array_filter([$filterSupplierName, $filterProductName, $this->periodLabel()], fn ($part) => filled($part))
            : [__('Select a supplier')]);
        $railLimit = 4;
    @endphp

    <div class="zz-srd-page">
        <section
            class="zz-sr-filter"
            x-data="{ open: {{ $report === null ? 'true' : 'false' }} }"
            x-bind:class="{ 'is-open': open }"
            aria-labelledby="zz-sr-filter-title"
        >
            <div class="zz-sr-filter-head">
                <div class="zz-sr-filter-intro">
                    <h2 class="zz-sr-eyebrow" id="zz-sr-filter-title">{{ __('Report Filters') }}</h2>
                    <p class="zz-sr-sub">{{ __('Pick a supplier and a date range. The report updates as you choose.') }}</p>
                </div>
                <button
                    type="button"
                    class="zz-sr-filter-toggle"
                    x-on:click="open = ! open"
                    x-bind:aria-expanded="open ? 'true' : 'false'"
                    aria-expanded="false"
                    aria-controls="zz-sr-filter-grid"
                >
                    <span class="zz-sr-filter-toggle-copy">
                        <span class="zz-sr-eyebrow">{{ __('Report Filters') }}</span>
                        <span class="zz-sr-filter-summary" title="{{ $filterSummary }}">{{ $filterSummary }}</span>
                    </span>
                    <span class="zz-sr-filter-toggle-side">
                        <span x-text="open ? @js(__('Hide')) : @js(__('Show'))">{{ __('Show') }}</span>
                        <span class="zz-sr-filter-chev" aria-hidden="true">⌄</span>
                    </span>
                </button>
            </div>

            <div class="zz-sr-filter-grid" id="zz-sr-filter-grid">
                <label class="zz-sr-field">
                    <span>{{ __('Supplier') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="supplierId">
                            <option value="">{{ __('Select a supplier') }}</option>
                            @foreach ($supplierOptions as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>

                <label class="zz-sr-field">
                    <span>{{ __('Product') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input.select wire:model.live="productId">
                            <option value="">{{ __('All products') }}</option>
                            @foreach ($productOptions as $id => $name)
                                <option value="{{ $id }}">{{ $name }}</option>
                            @endforeach
                        </x-filament::input.select>
                    </x-filament::input.wrapper>
                </label>

                <label class="zz-sr-field">
                    <span>{{ __('Purchased from') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="date" wire:model.live="dateFrom" />
                    </x-filament::input.wrapper>
                </label>

                <label class="zz-sr-field">
                    <span>{{ __('Purchased to') }}</span>
                    <x-filament::input.wrapper>
                        <x-filament::input type="date" wire:model.live="dateTo" />
                    </x-filament::input.wrapper>
                </label>
            </div>
        </section>

        @if (! $report)
            {{-- info-tip:keep (prompt: nothing to show yet) --}}
            <div class="zz-sr-empty">
                <span class="zz-sr-empty-icon" aria-hidden="true">
                    <x-filament::icon icon="heroicon-o-chart-bar" />
                </span>
                <p>{{ __('Select a supplier to see the report.') }}</p>
            </div>
        @else
            @php
                $bandPeriod = $this->periodLabel();
                $bandContact = collect([
                    $report['supplier']['company_name'] ?: null,
                    $report['supplier']['phone'] ?: null,
                ])->filter()->implode(' · ');
            @endphp

            <section class="zz-rband" aria-labelledby="zz-rband-title">
                <div>
                    <span class="zz-rband-eyebrow">
                        {{ __('Supplier report') }}@if ($bandPeriod) · {{ $bandPeriod }}@endif
                    </span>
                    <div class="zz-srd-band-name">
                        <h2 id="zz-rband-title">{{ $report['supplier']['name'] }}</h2>
                        <span class="zz-srd-band-tag">
                            {{ $this->purchaseCount((int) $summary['purchase_count']) }}
                        </span>
                    </div>
                    <p>{{ $bandContact !== '' ? $bandContact : '—' }}</p>
                </div>
                <div class="zz-rband-side">
                    <div class="zz-rband-fig">
                        <span>{{ __('Net profit') }}</span>
                        <b>{{ $this->money($summary['net_profit']) }}</b>
                    </div>
                    @if ($this->pdfUrl())
                        <x-filament::button
                            tag="a"
                            :href="$this->pdfUrl()"
                            icon="heroicon-o-document-arrow-down"
                            color="primary"
                            size="sm"
                        >
                            {{ __('Download PDF') }}
                        </x-filament::button>
                    @endif
                </div>
            </section>

            <div class="zz-srd-facts">
                <div>
                    <span>{{ __('Sales') }}</span>
                    <b>{{ $this->money($summary['revenue']) }}</b>
                    <small>{{ __(':sold units sold', ['sold' => $this->number($summary['sold'])]) }}</small>
                </div>
                <div>
                    <span>{{ __('Total landed cost') }}</span>
                    <b>{{ $this->money($summary['landed_cost']) }}</b>
                    <small>{{ __('Purchase :purchase + import :import', ['purchase' => $this->money($summary['purchase_value']), 'import' => $this->money($summary['import_cost'])]) }}</small>
                </div>
                <div>
                    <span>{{ __('Average sale price') }}</span>
                    <b>{{ $summary['avg_price'] === null ? '—' : $this->money($summary['avg_price']) }}</b>
                    <small>{{ __('per unit') }}</small>
                </div>
                <div>
                    <span>{{ __('Short received') }}</span>
                    <b class="zz-srd-warn">{{ $this->number($summary['short']) }}</b>
                    <small>{{ __('billed, never delivered') }}</small>
                </div>
                <div>
                    <span>{{ __('Damaged') }}</span>
                    <b class="zz-srd-warn">{{ $this->number($summary['damaged']) }}</b>
                    <small>{{ __('delivered, not sellable') }}</small>
                </div>
                <div>
                    <span>{{ __('Payable to supplier') }}</span>
                    <b>{{ $this->money($report['supplier']['payable']) }}</b>
                </div>
            </div>

            <details class="zz-srd-disclosure zz-srd-supplier">
                <summary>
                    <span class="zz-srd-disclosure-id">
                        <span class="zz-srd-tile">{{ $this->initials($report['supplier']['name']) }}</span>
                        <span>
                            <b>{{ $report['supplier']['name'] }}</b>
                            <small>{{ $report['supplier']['company_name'] ?: __('Supplier') }} · {{ $report['supplier']['phone'] ?: '—' }}</small>
                        </span>
                    </span>
                    <span class="zz-srd-disclosure-toggle">
                        {{ __('Supplier details') }}
                        <span class="zz-srd-chev" aria-hidden="true">⌄</span>
                    </span>
                </summary>
                <dl class="zz-srd-sup-grid">
                    <div><dt>{{ __('Company') }}</dt><dd>{{ $report['supplier']['company_name'] ?: '—' }}</dd></div>
                    <div><dt>{{ __('Phone') }}</dt><dd>{{ $report['supplier']['phone'] ?: '—' }}</dd></div>
                    <div><dt>{{ __('Email') }}</dt><dd>{{ $report['supplier']['email'] ?: '—' }}</dd></div>
                    <div><dt>{{ __('Address') }}</dt><dd>{{ $report['supplier']['address'] ?: '—' }}</dd></div>
                </dl>
            </details>

            @if ($summary['purchase_count'] > 0)
                <details class="zz-srd-disclosure zz-srd-working">
                    <summary>
                        <span>
                            <b class="zz-srd-working-title">{{ __('How the profit is worked out') }}</b>
                        </span>
                        <span class="zz-srd-disclosure-toggle">
                            <span>{{ $this->money($summary['net_profit']) }}</span>
                            <span class="zz-srd-chev" aria-hidden="true">⌄</span>
                        </span>
                    </summary>
                    <div class="zz-srd-working-grid">
                        <div class="zz-srd-row"><span>{{ __('Sales') }}</span><b>{{ $this->money($summary['revenue']) }}</b></div>
                        <div class="zz-srd-row is-neg"><span>− {{ __('Landed cost of units sold') }}</span><b>{{ $this->money($summary['cogs']) }}</b></div>
                        <div class="zz-srd-row is-neg"><span>− {{ __('Loss on short and damaged units') }}</span><b>{{ $this->money($summary['loss']) }}</b></div>
                        <div class="zz-srd-row"><span>− {{ __('Loss on units damaged after arrival') }}</span><b>{{ $this->money($summary['loss_after']) }}</b></div>
                        <div class="zz-srd-row is-total"><span>{{ __('Gross profit') }}</span><b>{{ $this->money($summary['gross_profit']) }}</b></div>
                        @foreach ($summary['cost_lines'] as $label => $amount)
                            <div class="zz-srd-row is-neg"><span>− {{ $label }}</span><b>{{ $this->money($amount) }}</b></div>
                        @endforeach
                        <div class="zz-srd-row"><span>− {{ __('Ad cost (Meta ad spend)') }}</span><b>{{ $this->money($summary['ad_cost']) }}</b></div>
                        <div class="zz-srd-row is-total is-final"><span>{{ __('Net profit') }}</span><b>{{ $this->money($summary['net_profit']) }}</b></div>
                        <p class="zz-srd-working-note">{{ __('Sales are matched to purchases oldest first. Costs after arrival are counted in proportion to the units sold. Purchase discount and VAT are not part of the landed cost.') }}</p>
                    </div>
                </details>
            @endif

            @if ($summary['purchase_count'] === 0)
                {{-- info-tip:keep (empty state) --}}
                <div class="zz-sr-empty">
                    <span class="zz-sr-empty-icon" aria-hidden="true">
                        <x-filament::icon icon="heroicon-o-inbox" />
                    </span>
                    <p>{{ __('No received purchases from this supplier match these filters.') }}</p>
                </div>
            @else
                <div class="zz-srd-shell">
                    <aside
                        class="zz-srd-rail"
                        x-data="{ productsOpen: false, purchasesOpen: false }"
                        x-bind:class="{ 'is-products-open': productsOpen, 'is-purchases-open': purchasesOpen }"
                    >
                        <div class="zz-srd-rail-group zz-srd-rail-products">
                            <div class="zz-srd-rail-head">
                                <span>{{ __('Products') }}</span>
                                <span>{{ $this->number(count($report['products'])) }}</span>
                            </div>
                            @foreach ($report['products'] as $row)
                                <button
                                    type="button"
                                    class="zz-srd-pick {{ ! $showPurchase && $activeProductId === $row['product_id'] ? 'is-on' : '' }} {{ $loop->index >= $railLimit ? 'is-extra' : '' }}"
                                    wire:key="srd-product-{{ $row['product_id'] }}"
                                    wire:click="selectProduct({{ $row['product_id'] }})"
                                    aria-pressed="{{ ! $showPurchase && $activeProductId === $row['product_id'] ? 'true' : 'false' }}"
                                >
                                    <span class="zz-srd-tile">{{ $this->initials($row['product']) }}</span>
                                    <span class="zz-srd-pick-body">
                                        <b>{{ $row['product'] }}</b>
                                        <small>{{ $this->number($row['sold']) }} {{ mb_strtolower(__('Sold')) }} · {{ $this->number($row['in_stock']) }} {{ mb_strtolower(__('In stock')) }}</small>
                                        <span class="zz-srd-pick-fig">
                                            <small>{{ __('Net') }}</small>
                                            <b>{{ $this->money($row['net_profit']) }}</b>
                                        </span>
                                    </span>
                                    <span class="zz-srd-chev" aria-hidden="true">›</span>
                                </button>
                            @endforeach
                            @if (count($report['products']) > $railLimit)
                                <button
                                    type="button"
                                    class="zz-srd-more"
                                    x-on:click="productsOpen = ! productsOpen"
                                    x-bind:class="{ 'is-open': productsOpen }"
                                    aria-expanded="false"
                                    x-bind:aria-expanded="productsOpen ? 'true' : 'false'"
                                >
                                    <span x-text="productsOpen ? @js(__('Show fewer')) : @js(__('Show all :count products', ['count' => $this->number(count($report['products']))]))">{{ __('Show all :count products', ['count' => $this->number(count($report['products']))]) }}</span>
                                    <span class="zz-srd-chev" aria-hidden="true">⌄</span>
                                </button>
                            @endif
                        </div>

                        <div class="zz-srd-rail-sep"></div>

                        <div class="zz-srd-rail-group zz-srd-rail-purchases">
                            <div class="zz-srd-rail-head">
                                <span>{{ __('Purchases') }}</span>
                                <span>{{ $this->number(count($report['purchases'])) }}</span>
                            </div>
                            <p class="zz-srd-rail-range">
                                {{ $summary['first_date']?->localFormat('d M') ?? '—' }}
                                –
                                {{ $summary['last_date']?->localFormat('d M Y') ?? '—' }}
                            </p>
                            @foreach ($report['purchases'] as $row)
                                <button
                                    type="button"
                                    class="zz-srd-purch {{ $showPurchase && $activePurchase['purchase_id'] === $row['purchase_id'] ? 'is-on' : '' }} {{ $loop->index >= $railLimit ? 'is-extra' : '' }}"
                                    wire:key="srd-purchase-{{ $row['purchase_id'] }}"
                                    wire:click="selectPurchase({{ $row['purchase_id'] }})"
                                    aria-pressed="{{ $showPurchase && $activePurchase['purchase_id'] === $row['purchase_id'] ? 'true' : 'false' }}"
                                >
                                    <span class="zz-srd-purch-top">
                                        <b>{{ $row['purchase_date']?->localFormat('d M Y') }}</b>
                                        <span class="zz-srd-purch-side">
                                            {{ $this->money($row['net_profit']) }}
                                            <span class="zz-srd-chev" aria-hidden="true">›</span>
                                        </span>
                                    </span>
                                    <span class="zz-srd-purch-no">{{ $row['purchase_number'] }}</span>
                                    <small>{{ __('Billed') }} {{ $this->number($row['ordered']) }} · {{ __('Landed') }} {{ $this->money($row['landed_cost']) }}</small>
                                </button>
                            @endforeach
                            @if (count($report['purchases']) > $railLimit)
                                <button
                                    type="button"
                                    class="zz-srd-more"
                                    x-on:click="purchasesOpen = ! purchasesOpen"
                                    x-bind:class="{ 'is-open': purchasesOpen }"
                                    aria-expanded="false"
                                    x-bind:aria-expanded="purchasesOpen ? 'true' : 'false'"
                                >
                                    <span x-text="purchasesOpen ? @js(__('Show fewer')) : @js(__('Show all :count purchases', ['count' => $this->number(count($report['purchases']))]))">{{ __('Show all :count purchases', ['count' => $this->number(count($report['purchases']))]) }}</span>
                                    <span class="zz-srd-chev" aria-hidden="true">⌄</span>
                                </button>
                            @endif
                        </div>
                    </aside>

                    <div class="zz-srd-main">
                        @if ($showPurchase)
                            @php $purchaseLines = $batchesByPurchase[$activePurchase['purchase_id']] ?? collect(); @endphp
                            <section class="zz-srd-receipt" aria-labelledby="zz-srd-receipt-title">
                                <div class="zz-srd-workspace-head">
                                    <div class="zz-srd-workspace-id">
                                        <button
                                            type="button"
                                            class="zz-srd-back"
                                            wire:click="showProduct"
                                            aria-label="{{ __('Back to product account') }}"
                                            title="{{ __('Back to product account') }}"
                                        >‹</button>
                                        <div>
                                            <span class="zz-srd-eyebrow">{{ __('Purchase record') }}</span>
                                            <h2 id="zz-srd-receipt-title">{{ $activePurchase['purchase_number'] }}</h2>
                                            <p>
                                                {{ $activePurchase['purchase_date']?->localFormat('d M Y') }}
                                                · {{ $activePurchase['warehouse'] ?: '—' }}
                                                · {{ __('Billed') }} {{ $this->number($activePurchase['ordered']) }}
                                            </p>
                                        </div>
                                    </div>
                                    <div class="zz-srd-receipt-side">
                                        <div class="zz-srd-receipt-net">
                                            <span>{{ __('Net profit') }}</span>
                                            <b>{{ $this->money($activePurchase['net_profit']) }}</b>
                                        </div>
                                        @if ($this->canOpenPurchase())
                                            <a
                                                class="zz-srd-open"
                                                href="{{ \App\Filament\Resources\Purchases\PurchaseResource::getUrl('view', ['record' => $activePurchase['purchase_id']]) }}"
                                            >
                                                {{ __('Open purchase') }}
                                                <span aria-hidden="true">›</span>
                                            </a>
                                        @endif
                                    </div>
                                </div>

                                <div class="zz-srd-receipt-figs">
                                    @foreach ([
                                        [__('Billed'), $this->number($activePurchase['ordered'])],
                                        [__('Short'), $this->number($activePurchase['short'])],
                                        [__('Damaged'), $this->number($activePurchase['damaged'])],
                                        [__('Sold'), $this->number($activePurchase['sold'])],
                                        [__('Landed'), $this->money($activePurchase['landed_cost'])],
                                        [__('Sales'), $this->money($activePurchase['revenue'])],
                                        [__('Gross profit'), $this->money($activePurchase['gross_profit'])],
                                        [__('Net profit'), $this->money($activePurchase['net_profit'])],
                                    ] as [$label, $value])
                                        <div><span>{{ $label }}</span><b>{{ $value }}</b></div>
                                    @endforeach
                                </div>

                                <section class="zz-srd-card">
                                    <h3>{{ __('Products') }}</h3>
                                    <div class="zz-srd-lines">
                                        @foreach ($purchaseLines as $line)
                                            <button
                                                type="button"
                                                class="zz-srd-line"
                                                wire:key="srd-line-{{ $line['item_id'] }}"
                                                wire:click="selectProduct({{ $line['product_id'] }})"
                                            >
                                                <span class="zz-srd-tile">{{ $this->initials($line['product']) }}</span>
                                                <span class="zz-srd-line-id">
                                                    <b>{{ $line['product'] }}</b>
                                                    <small>@if ($line['sku']){{ __('SKU') }}: {{ $line['sku'] }} · @endif{{ $this->number($line['sold']) }} {{ mb_strtolower(__('Sold')) }}</small>
                                                </span>
                                                <span class="zz-srd-line-figs">
                                                    <span><small>{{ __('Billed') }}</small><b>{{ $this->number($line['ordered']) }}</b></span>
                                                    <span><small>{{ __('Sold') }}</small><b>{{ $this->number($line['sold']) }}</b></span>
                                                    <span><small>{{ __('Landed') }}</small><b>{{ $this->money($line['landed_cost']) }}</b></span>
                                                    <span><small>{{ __('Net') }}</small><b>{{ $this->money($line['net_profit']) }}</b></span>
                                                </span>
                                                <span class="zz-srd-chev" aria-hidden="true">›</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </section>
                            </section>
                        @elseif ($activeProduct)
                            @php
                                $units = $activeProduct['units'];
                                $totals = $activeProduct['totals'];
                                $split = $activeProduct['sales_split'];
                                $check = $activeProduct['stock_check'];
                                $billed = max((int) $units['billed'], 1);
                            @endphp

                            <section class="zz-srd-dossier" id="product-{{ $activeProduct['product_id'] }}" aria-labelledby="zz-srd-product-title">
                                <div class="zz-srd-workspace-head">
                                    <div class="zz-srd-workspace-id">
                                        <span class="zz-srd-tile is-lg">{{ $this->initials($activeProduct['product']) }}</span>
                                        <div>
                                            <span class="zz-srd-eyebrow">{{ __('Product account') }}</span>
                                            <h2 id="zz-srd-product-title">{{ $activeProduct['product'] }}</h2>
                                            <p>
                                                @if ($activeProduct['sku']){{ __('SKU') }}: {{ $activeProduct['sku'] }} · @endif
                                                {{ $this->purchaseCount((int) $productPurchases) }}
                                            </p>
                                        </div>
                                    </div>
                                    <span class="zz-srd-chip">{{ __('In stock') }} {{ $this->number($units['in_stock']) }}</span>
                                </div>

                                <div class="zz-srd-flow">
                                    <div class="zz-srd-flow-head">
                                        <span>{{ __('Billed by the supplier') }} <b>{{ $this->number($units['billed']) }}</b></span>
                                        <span>{{ __('Received in good condition') }} <b>{{ $this->number($units['received']) }}</b></span>
                                    </div>
                                    <div class="zz-srd-bar" aria-hidden="true">
                                        @foreach ($unitSegments as $key => [$label, $value])
                                            @if ($value > 0)
                                                <i class="{{ $key }}" style="width: {{ round(($value / $billed) * 100, 2) }}%"></i>
                                            @endif
                                        @endforeach
                                    </div>
                                    <div class="zz-srd-legend">
                                        @foreach ($unitSegments as $key => [$label, $value])
                                            <span><i class="{{ $key }}" aria-hidden="true"></i>{{ $label }} <b>{{ $this->number($value) }}</b></span>
                                        @endforeach
                                    </div>
                                    <p class="zz-srd-check {{ $units['difference'] === 0 ? 'is-ok' : 'is-bad' }}">
                                        {{ __('Check') }}: {{ $this->number($units['billed']) }} = {{ $this->number($units['short']) }} + {{ $this->number($units['damaged']) }} + {{ $this->number($units['sold']) }} + {{ $this->number($units['damaged_after']) }} + {{ $this->number($units['adjusted_out']) }} + {{ $this->number($units['in_stock']) }}
                                        <b>{{ $units['difference'] === 0 ? '✓' : '✗ ('.$this->number($units['difference']).')' }}</b>
                                    </p>
                                    @if ($units['damage_sources'] !== [])
                                        <p class="zz-srd-sources">
                                            {{ __('Damaged after arrival') }}:
                                            @foreach ($units['damage_sources'] as $source => $pieces)
                                                {{ $report['damage_labels'][$source] ?? $source }} {{ $this->number($pieces) }}@if (! $loop->last), @endif
                                            @endforeach
                                        </p>
                                    @endif
                                </div>

                                <div class="zz-srd-grid2">
                                    <section class="zz-srd-card">
                                        <h3>{{ __('Sold at these prices') }}</h3>
                                        @if ($activeProduct['prices'] === [])
                                            <p class="zz-srd-muted">{{ __('Nothing sold yet.') }}</p>
                                        @else
                                            @foreach ($activeProduct['prices'] as $price)
                                                <div class="zz-srd-row">
                                                    <span>{{ $this->money($price['price']) }} <small>× {{ $this->number($price['pieces']) }} pcs</small></span>
                                                    <b>{{ $this->money($price['amount']) }}</b>
                                                </div>
                                            @endforeach
                                            <div class="zz-srd-row is-total">
                                                <span>{{ __('Total') }} ({{ __('average') }} {{ $this->money($totals['avg_price']) }})</span>
                                                <b>{{ $this->money($totals['revenue']) }}</b>
                                            </div>
                                        @endif

                                        <h3 class="is-spaced">{{ __('Where the sales of this product came from') }}</h3>
                                        <div class="zz-srd-row">
                                            <span>{{ __('All sales of this product') }}</span>
                                            <b>{{ $this->number($split['all']) }}</b>
                                        </div>
                                        <div class="zz-srd-row">
                                            <span>− {{ __('From this supplier') }}</span>
                                            <b>{{ $this->number($split['this_supplier']) }}</b>
                                        </div>
                                        <div class="zz-srd-row">
                                            <span>− {{ __('From opening stock, other suppliers or other purchase dates') }}</span>
                                            <b>{{ $this->number($split['other_lots']) }}</b>
                                        </div>
                                        <div class="zz-srd-row is-muted">
                                            <span>− {{ __('Not matched to any recorded stock') }}</span>
                                            <b>{{ $this->number($split['unmatched']) }}</b>
                                        </div>
                                    </section>

                                    <section class="zz-srd-card">
                                        <h3>{{ __('Profit on this product') }}</h3>
                                        <div class="zz-srd-row"><span>{{ __('Sales') }}</span><b>{{ $this->money($totals['revenue']) }}</b></div>
                                        <div class="zz-srd-row is-neg"><span>− {{ __('Landed cost of units sold') }}</span><b>{{ $this->money($totals['cogs']) }}</b></div>
                                        <div class="zz-srd-row is-neg"><span>− {{ __('Loss on short and damaged units') }}</span><b>{{ $this->money($totals['loss']) }}</b></div>
                                        <div class="zz-srd-row"><span>− {{ __('Loss on units damaged after arrival') }}</span><b>{{ $this->money($totals['loss_after']) }}</b></div>
                                        <div class="zz-srd-row is-total"><span>{{ __('Gross profit') }}</span><b>{{ $this->money($totals['gross_profit']) }}</b></div>
                                        @foreach ($totals['cost_lines'] as $label => $amount)
                                            <div class="zz-srd-row is-neg"><span>− {{ $label }}</span><b>{{ $this->money($amount) }}</b></div>
                                        @endforeach
                                        <div class="zz-srd-row"><span>− {{ __('Ad cost (Meta ad spend)') }}</span><b>{{ $this->money($totals['ad_cost']) }}</b></div>
                                        <div class="zz-srd-row is-total is-final"><span>{{ __('Net profit') }}</span><b>{{ $this->money($totals['net_profit']) }}</b></div>
                                    </section>
                                </div>

                                <section class="zz-srd-card">
                                    <h3>{{ __('Purchases of this product') }}</h3>
                                    <div class="zz-srd-batches">
                                        @foreach ($activeProduct['batches'] as $batch)
                                            <details class="zz-srd-batch" wire:key="srd-batch-{{ $batch['item_id'] }}">
                                                <summary>
                                                    <span class="zz-srd-batch-id">
                                                        <b>{{ $batch['purchase_date']?->localFormat('d M Y') }}</b>
                                                        <span class="mono">{{ $batch['purchase_number'] }}</span>
                                                    </span>
                                                    <span class="zz-srd-batch-figs">
                                                        <span><small>{{ __('Billed') }}</small><b>{{ $this->number($batch['ordered']) }}</b></span>
                                                        <span><small>{{ __('Unit cost') }}</small><b>{{ $this->money($batch['unit_cost']) }}</b></span>
                                                        <span><small>{{ __('Sold') }}</small><b>{{ $this->number($batch['sold']) }}</b></span>
                                                        <span><small>{{ __('In stock') }}</small><b>{{ $this->number($batch['in_stock']) }}</b></span>
                                                        <span><small>{{ __('Landed') }}</small><b>{{ $this->money($batch['landed_cost']) }}</b></span>
                                                    </span>
                                                    <span class="zz-srd-chev" aria-hidden="true">⌄</span>
                                                </summary>
                                                <div class="zz-srd-batch-more">
                                                    <div><small>{{ __('Short') }}</small><b>{{ $this->number($batch['short']) }}</b></div>
                                                    <div><small>{{ __('Damaged') }}</small><b>{{ $this->number($batch['damaged']) }}</b></div>
                                                    <div><small>{{ __('Received good') }}</small><b>{{ $this->number($batch['sellable']) }}</b></div>
                                                    <div><small>{{ __('Damaged after') }}</small><b>{{ $this->number($batch['damaged_after']) }}</b></div>
                                                    <div><small>{{ __('Adjusted out') }}</small><b>{{ $this->number($batch['adjusted_out']) }}</b></div>
                                                </div>
                                            </details>
                                        @endforeach
                                    </div>

                                    <div class="zz-srd-batch-total">
                                        <div><span>{{ __('Total') }}</span></div>
                                        <div><small>{{ __('Billed') }}</small><b>{{ $this->number($totals['ordered']) }}</b></div>
                                        <div><small>{{ __('Short') }}</small><b>{{ $this->number($totals['short']) }}</b></div>
                                        <div><small>{{ __('Damaged') }}</small><b>{{ $this->number($totals['damaged']) }}</b></div>
                                        <div><small>{{ __('Received good') }}</small><b>{{ $this->number($totals['sellable']) }}</b></div>
                                        <div><small>{{ __('Sold') }}</small><b>{{ $this->number($totals['sold']) }}</b></div>
                                        <div><small>{{ __('Damaged after') }}</small><b>{{ $this->number($totals['damaged_after']) }}</b></div>
                                        <div><small>{{ __('Adjusted out') }}</small><b>{{ $this->number($totals['adjusted_out']) }}</b></div>
                                        <div><small>{{ __('In stock') }}</small><b>{{ $this->number($totals['in_stock']) }}</b></div>
                                        <div><small>{{ __('Landed') }}</small><b>{{ $this->money($totals['landed_cost']) }}</b></div>
                                    </div>
                                </section>

                                <section class="zz-srd-card">
                                    <h3>{{ __('Stock today') }}</h3>
                                    <div class="zz-srd-stock-grid">
                                        <div class="zz-srd-row"><span>{{ __('In stock from this supplier') }}</span><b>{{ $this->number($check['this_supplier']) }}</b></div>
                                        <div class="zz-srd-row"><span>+ {{ __('In stock from opening stock, other suppliers or other purchase dates') }}</span><b>{{ $this->number($check['other_lots']) }}</b></div>
                                        <div class="zz-srd-row is-total"><span>{{ __('Stock this report accounts for') }}</span><b>{{ $this->number($check['reported']) }}</b></div>
                                        <div class="zz-srd-row"><span>{{ __('Stock in the system now') }}</span><b>{{ $this->number($check['system']) }}</b></div>
                                        <div class="zz-srd-row is-total {{ $check['difference'] === 0 ? 'is-good' : 'is-bad' }}">
                                            <span>{{ __('Difference') }}</span>
                                            <b>{{ $this->number($check['difference']) }} {{ $check['difference'] === 0 ? '✓' : '' }}</b>
                                        </div>
                                    </div>
                                    @if ($check['difference'] !== 0)
                                        <p class="zz-srd-note">
                                            <x-info-tip :text="__('A difference is stock the report cannot place on a supplier, for example returned orders not checked yet, imported order history or pooled stock.')" />
                                        </p>
                                    @endif
                                </section>
                            </section>
                        @endif
                    </div>
                </div>
            @endif
        @endif
    </div>
</x-filament-panels::page>
