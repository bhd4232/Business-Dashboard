{{--
    Order page on a phone (owner request 2026-11-04, design approved). Same order and same actions as the wide layout
    (OrderInfolist), drawn as cards with a bottom action bar. CSS in resources/css/filament/admin/theme.css (.zz-ov-*)
    shows this only below 768px and hides the page header and the infolist there.
--}}
@php
    use App\Filament\Resources\Orders\Schemas\OrderInfolist;
    use App\Models\CourierBooking;
    use App\Models\Customer;
    use App\Models\CustomerRiskProfile;
    use App\Models\Order;
    use App\Services\OrderActivityFeedService;
    use App\Services\ResellerOwnCourierService;
    use App\Support\MoneyFormatter;
    use App\Support\PhoneLinks;

    $livewire = $getLivewire();
    /** @var Order $order */
    $order = $livewire->getRecord();
    $order->loadMissing(['customer', 'reseller', 'items.product', 'items.productVariant', 'latestCourierBooking.provider', 'latestFraudCheck']);

    $money = fn ($amount): string => MoneyFormatter::screenCurrency($amount, 'BDT');
    $actions = $livewire->mobileActions();
    $customer = $order->customer;
    $customerUrl = OrderInfolist::customerUrl($order);
    $initials = $customer ? mb_strtoupper(mb_substr(trim($customer->name), 0, 1).mb_substr(trim((string) strrchr(trim($customer->name), ' ')), 1, 1)) : '?';
    $telUrl = PhoneLinks::telUrl($customer?->phone);
    $whatsappUrl = PhoneLinks::whatsappUrl($customer?->phone);
    $booking = $order->latestCourierBooking;
    $statusTone = match ($order->status) {
        Order::STATUS_CONFIRMED, Order::STATUS_COMPLETED => 'ok',
        Order::STATUS_PROCESSING => 'warn',
        Order::STATUS_CANCELLED, Order::STATUS_RETURNED => 'bad',
        default => 'warn',
    };
    $total = (float) $order->total_amount;
    $paid = (float) $order->paid_amount;
    $paidPercent = $total > 0 ? max(0, min(100, round($paid / $total * 100))) : 0;
    $own = (bool) $order->reseller_own_courier;
    $ownCourier = $own ? app(ResellerOwnCourierService::class) : null;
    $codMismatch = OrderInfolist::codMismatchMessage($order);
    $dock = array_filter([
        $actions['print'] ?? null,
        $actions['orderSummaryCard'] ?? null,
        $actions['edit'] ?? null,
    ]);
    $primary = $actions['changeWorkflowStatus'] ?? null;
    $previousUrl = $livewire->previousOrderUrl();
    $nextUrl = $livewire->nextOrderUrl();
    $items = $order->items;
    $weight = $items->sum(fn ($item): float => (int) $item->quantity * ($item->unitWeightKg() ?? 0.0));
    $profit = $order->profit();
    $risk = $order->latestFraudCheck;
    $feed = app(OrderActivityFeedService::class)->narrate($order);
@endphp

<div class="zz-ov" x-data="{ more: false }" x-on:keydown.escape.window="more = false">
    {{-- top bar --}}
    <div class="zz-ov-bar">
        <a href="{{ \App\Filament\Resources\Orders\OrderResource::getUrl('index') }}" class="zz-ov-ib" aria-label="{{ __('Back to orders') }}">
            <x-filament::icon icon="heroicon-o-chevron-left" class="zz-ov-i" />
        </a>
        <div class="zz-ov-title">
            <b>{{ $order->order_number }}</b>
            <span>{{ \App\Support\LocalTime::date($order->order_date) }}</span>
        </div>
        @if ($previousUrl)
            <a href="{{ $previousUrl }}" class="zz-ov-ib" aria-label="{{ __('Previous order') }}"><x-filament::icon icon="heroicon-o-arrow-up" class="zz-ov-i" /></a>
        @endif
        @if ($nextUrl)
            <a href="{{ $nextUrl }}" class="zz-ov-ib" aria-label="{{ __('Next order') }}"><x-filament::icon icon="heroicon-o-arrow-down" class="zz-ov-i" /></a>
        @endif
    </div>

    <div class="zz-ov-body">
        @include('filament.orders.warnings', ['box' => 'zz-ov-card zz-ov-alert', 'icon' => 'zz-ov-i'])

        @if ($codMismatch !== '')
            <div class="zz-ov-card zz-ov-alert">
                <x-filament::icon icon="heroicon-o-exclamation-triangle" class="zz-ov-i" />
                <p><strong>{{ __('The courier has the old amount') }}</strong><br>{{ $codMismatch }}</p>
            </div>
        @endif

        <div class="zz-ov-chips">
            <span class="zz-ov-chip zz-ov-chip-{{ $statusTone }}">{{ __(Order::STATUSES[$order->status] ?? str($order->status)->headline()) }}</span>
            <span class="zz-ov-chip">{{ __('Delivery') }}: {{ $order->deliveryStatusLabel() }}</span>
            @if (! $order->usesCourier())
                <span class="zz-ov-chip zz-ov-chip-pri">{{ $order->deliveryMethodLabel() }}</span>
            @endif
            <span class="zz-ov-chip zz-ov-chip-pri">{{ Customer::typeLabel($customer?->customer_type) ?? __('Regular') }}</span>
            @if (filled($order->sales_channel))
                <span class="zz-ov-chip">{{ Order::salesChannelLabel($order->sales_channel) }}</span>
            @endif
            <span class="zz-ov-chip">{{ __(Order::SOURCES[$order->source ?? Order::SOURCE_ADMIN] ?? str($order->source)->headline()) }}</span>
            @if ($order->reseller)
                <span class="zz-ov-chip zz-ov-chip-pri">{{ __('Reseller') }}: {{ $order->reseller->business_name ?: $order->reseller->name }}</span>
            @endif
        </div>

        {{-- customer --}}
        <div class="zz-ov-card">
            <div class="zz-ov-cust">
                <div class="zz-ov-av" aria-hidden="true">{{ $initials }}</div>
                <div class="zz-ov-cust-name">
                    @if ($customerUrl)
                        <a href="{{ $customerUrl }}">{{ $customer->name }}</a>
                    @else
                        <strong>{{ $customer?->name ?? '—' }}</strong>
                    @endif
                    <div>{{ $customer?->phone ?: '—' }}</div>
                </div>
                @if ($customerUrl)
                    <a href="{{ $customerUrl }}" class="zz-ov-ib" aria-label="{{ __('Open customer') }}"><x-filament::icon icon="heroicon-o-chevron-right" class="zz-ov-i" /></a>
                @endif
            </div>
            @if ($telUrl || $whatsappUrl)
                <div class="zz-ov-acts">
                    @if ($telUrl)
                        <a href="{{ $telUrl }}" class="zz-ov-btn"><x-filament::icon icon="heroicon-o-phone" class="zz-ov-i zz-ov-sm" />{{ __('Call') }}</a>
                    @endif
                    @if ($whatsappUrl)
                        <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="zz-ov-btn zz-ov-ok"><x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="zz-ov-i zz-ov-sm" />{{ __('WhatsApp') }}</a>
                    @endif
                </div>
            @endif
        </div>

        {{-- payment --}}
        <div class="zz-ov-card">
            <h3 class="zz-ov-h"><x-filament::icon icon="heroicon-o-banknotes" class="zz-ov-i zz-ov-sm" />{{ __('Payment') }}</h3>
            <div class="zz-ov-total"><small>{{ __('Grand total') }}</small><b>{{ $money($total) }}</b></div>
            <div class="zz-ov-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $paidPercent }}" aria-label="{{ __('Advance / paid amount') }}"><i style="width: {{ $paidPercent }}%"></i></div>
            <div class="zz-ov-two">
                <div class="zz-ov-paid"><small>{{ __('Advance / paid amount') }}</small><b>{{ $money($paid) }}</b></div>
                <div class="zz-ov-due"><small>{{ __('Due amount') }}</small><b>{{ $money($order->due_amount) }}</b></div>
            </div>
        </div>

        {{-- courier --}}
        @if ($own)
            <div class="zz-ov-card">
                <h3 class="zz-ov-h"><x-filament::icon icon="heroicon-o-truck" class="zz-ov-i zz-ov-sm" />{{ __('Reseller\'s own courier') }}</h3>
                <div class="zz-ov-kv">
                    <div><span>{{ __('Parcel ID') }}</span><b>{{ $order->reseller_parcel_id ?: '—' }}</b></div>
                    <div><span>{{ __('Courier name') }}</span><b>{{ $order->reseller_courier_name ?: '—' }}</b></div>
                    <div><span>{{ __('Advance payment') }}</span><b>{{ ResellerOwnCourierService::paymentStateLabels()[$ownCourier->paymentState($order)] ?? $ownCourier->paymentState($order) }}</b></div>
                    @if ($ownCourier->outstandingAmount($order) > 0)
                        <div><span>{{ __('Still to receive') }}</span><b>{{ $money($ownCourier->outstandingAmount($order)) }}</b></div>
                    @endif
                    @if ($ownCourier->earningsReturnedFrom($order) > 0)
                        <div><span>{{ __('Given back to the reseller\'s earnings') }}</span><b>{{ $money($ownCourier->earningsReturnedFrom($order)) }}</b></div>
                    @endif
                    @if ($ownCourier->creditedFrom($order) > 0)
                        <div><span>{{ __('Added to the reseller\'s deposit') }}</span><b>{{ $money($ownCourier->creditedFrom($order)) }}</b></div>
                    @endif
                    @if ($ownCourier->refundedTo($order) > 0)
                        <div><span>{{ __('Returned to the reseller\'s deposit') }}</span><b>{{ $money($ownCourier->refundedTo($order)) }}</b></div>
                    @endif
                    <div><span>{{ __('Packed') }}</span><b>{{ $order->reseller_parcel_packed_at?->localFormat('d M Y, h:i A') ?? __('Not yet') }}</b></div>
                </div>
                @if (($paymentLines = OrderInfolist::resellerPaymentLines($order)) !== [])
                    <ul class="zz-ov-feed">
                        @foreach ($paymentLines as $line)
                            <li>{{ $line }}</li>
                        @endforeach
                    </ul>
                @endif
            </div>
        @elseif (! $order->usesCourier())
            @include('filament.orders.delivery-card', ['p' => 'zz-ov'])
        @else
            <div class="zz-ov-card">
                <h3 class="zz-ov-h"><x-filament::icon icon="heroicon-o-truck" class="zz-ov-i zz-ov-sm" />{{ __('Courier') }}</h3>
                <div class="zz-ov-kv">
                    <div><span>{{ __('Courier Status') }}</span><b>{{ $booking ? __(CourierBooking::STATUSES[$booking->status] ?? $booking->status) : __('Not booked') }}</b></div>
                    @if ($booking)
                        <div><span>{{ __('Provider') }}</span><b>{{ $booking->provider?->name ?: '—' }}</b></div>
                        <div><span>{{ __('Tracking ID') }}</span><b>@if (filled($booking->tracking_id))@include('filament.orders.copy-value', ['text' => $booking->tracking_id, 'tip' => __('Click to copy')])@else—@endif</b></div>
                        @if (filled($booking->provider_reference))
                            <div><span>{{ __('Parcel ID') }}</span><b>@include('filament.orders.copy-value', ['text' => (string) $booking->provider_reference, 'tip' => __('Click to copy the parcel ID')])</b></div>
                        @endif
                        @php
                            $trackUrl = rescue(fn () => app(\App\Services\CourierManager::class)->adapter($booking->provider)->trackingUrl($booking), null, false);
                        @endphp
                        @if (filled($trackUrl))
                            <div><span>{{ __('Tracking link') }}</span><b>@include('filament.orders.copy-value', ['text' => $trackUrl, 'tip' => __('Copy tracking link'), 'icon' => 'link', 'label' => __('Copy tracking link')]) <a href="{{ $trackUrl }}" target="_blank" rel="noopener" class="zz-ol-linkopen">{{ __('Open action') }}</a></b></div>
                        @endif
                    @endif
                    <div><span>{{ __('COD') }}</span><b>{{ $money($booking?->cod_amount ?? $order->courierCodAmount()) }}</b></div>
                </div>
                @foreach (['bookCourier', 'bookSteadfast'] as $name)
                    @if (isset($actions[$name]))
                        <div class="zz-ov-acts zz-ov-one">
                            <button type="button" wire:click="mountAction('{{ $name }}')" class="zz-ov-btn zz-ov-pri"><x-filament::icon icon="heroicon-o-truck" class="zz-ov-i zz-ov-sm" />{{ $actions[$name]['label'] }}</button>
                        </div>
                    @endif
                @endforeach
            </div>
        @endif

        {{-- items --}}
        <div class="zz-ov-card">
            <h3 class="zz-ov-h"><x-filament::icon icon="heroicon-o-shopping-bag" class="zz-ov-i zz-ov-sm" />{{ __('Items') }} · {{ \App\Support\BanglaDigits::number($items->count()) }}</h3>
            @foreach ($items as $item)
                <div class="zz-ov-item">
                    @if ($imageUrl = $item->imageUrl())
                        <img src="{{ $imageUrl }}" alt="{{ $item->product?->name }}" class="zz-ov-thumb" loading="lazy">
                    @else
                        <span class="zz-ov-thumb zz-ov-thumb-none" aria-hidden="true"><x-filament::icon icon="heroicon-o-photo" class="zz-ov-i zz-ov-sm" /></span>
                    @endif
                    <b>{{ $item->product?->name ?? __('Item') }}@if ($item->is_upsell) <span class="zz-ov-chip zz-ov-chip-ok zz-ov-tiny">{{ __('Upsell') }}</span>@endif</b>
                    <span class="zz-ov-amt">{{ $money($item->subtotal) }}</span>
                    <span class="zz-ov-sub"><span class="zz-ov-qty">{{ $item->quantity }}</span> × @if ($order->showsResellerSaleRates()){{ __('Store rate (reseller\'s cost)') }} {{ ($costRate = $order->resellerCostRate($item)) !== null ? $money($costRate) : '—' }} · {{ __('Reseller\'s sale rate (customer pays)') }} {{ $money($order->lineUnitPrice($item)) }}@else{{ $money($item->unit_price) }}@endif @if (filled($item->variant_label)) · {{ $item->variant_label }}@endif @if ((int) $item->returned_quantity > 0) · {{ __('Returned') }} {{ $item->returned_quantity }}@endif</span>
                </div>
            @endforeach
        </div>

        {{-- totals --}}
        <div class="zz-ov-card">
            <h3 class="zz-ov-h">{{ __('Totals') }}</h3>
            <div class="zz-ov-kv">
                <div><span>{{ __('Subtotal') }}</span><b>{{ $money($order->subtotal) }}</b></div>
                <div><span>{{ __('Discount') }}</span><b>{{ $money($order->discount) }}</b></div>
                <div><span>{{ __('VAT') }}</span><b>{{ $money($order->vat) }}</b></div>
                @if ((float) $order->packaging_fee > 0)
                    <div><span>{{ __('Packaging charge') }}</span><b>{{ $money($order->packaging_fee) }}</b></div>
                @endif
                <div class="zz-ov-grand"><span>{{ __('Grand total') }}</span><b>{{ $money($total) }}</b></div>
            </div>
        </div>

        @if (($returnCharge = $ownCourier?->returnChargeOf($order) ?? app(ResellerOwnCourierService::class)->returnChargeOf($order)) > 0)
            <div class="zz-ov-card">
                <h3 class="zz-ov-h">{{ __('Return charge') }}</h3>
                <div class="zz-ov-kv"><div><span>{{ __('Taken from the reseller\'s deposit') }}</span><b>{{ $money($returnCharge) }}</b></div></div>
            </div>
        @endif

        @if (filled($order->note))
            <div class="zz-ov-card">
                <h3 class="zz-ov-h">{{ __('Note') }}</h3>
                <p class="zz-ov-note">{{ \App\Support\SystemText::forScreen($order->note) }}</p>
            </div>
        @endif

        {{-- folded blocks --}}
        <details class="zz-ov-card zz-ov-fold">
            <summary><span>{{ __('Weight, costs and profit') }}</span><x-filament::icon icon="heroicon-o-chevron-down" class="zz-ov-i zz-ov-sm" /></summary>
            <div class="zz-ov-kv">
                <div><span>{{ __('Total Weight') }}</span><b>{{ \App\Support\BanglaDigits::numberFormat($weight, 3) }} kg</b></div>
                <div><span>{{ __('Associated Costs') }}</span><b>{{ $money($order->totalCost()) }}</b></div>
                <div><span>{{ __('Profit') }}</span><b class="{{ $profit >= 0 ? 'zz-ov-good' : 'zz-ov-badtext' }}">{{ $money($profit) }}</b></div>
            </div>
        </details>

        <details class="zz-ov-card zz-ov-fold">
            <summary><span>{{ __('Customer risk score') }}</span><b>{{ $risk?->risk_score !== null ? $risk->risk_score.' · '.__(CustomerRiskProfile::LEVELS[$risk->risk_level ?? ''] ?? $risk->risk_level) : __('Not checked') }}</b></summary>
            <div class="zz-ov-kv">
                <div><span>{{ __('Checked At') }}</span><b>{{ $risk?->created_at?->localFormat('d M Y, h:i A') ?? __('Never') }}</b></div>
                <div><span>{{ __('Review Status') }}</span><b>{{ \App\Support\Lang::map(\App\Models\CustomerRiskReview::STATUSES)[$order->latestRiskReview?->status ?? ''] ?? __('Not required') }}</b></div>
                <div><span>{{ __('Approval Type') }}</span><b>{{ \App\Support\Lang::map(\App\Models\CustomerRiskReview::TYPES)[$order->latestRiskReview?->approval_type ?? ''] ?? __('Not required') }}</b></div>
                <div><span>{{ __('Review Note') }}</span><b>{{ filled($order->latestRiskReview?->review_note) ? $order->latestRiskReview->review_note : '—' }}</b></div>
            </div>
        </details>

        <details class="zz-ov-card zz-ov-fold">
            <summary><span>{{ __('Activity') }}</span><x-filament::icon icon="heroicon-o-chevron-down" class="zz-ov-i zz-ov-sm" /></summary>
            @if ($feed->isEmpty())
                <p class="zz-ov-note">{{ __('No activity recorded yet.') }}</p>
            @else
                @include('filament.orders.activity-timeline', ['feed' => $feed])
            @endif
        </details>
    </div>

    {{-- bottom action bar --}}
    <div class="zz-ov-dock">
        @foreach ($dock as $action)
            @if ($action['url'])
                <a href="{{ $action['url'] }}" @if ($action['newTab']) target="_blank" rel="noopener" @endif class="zz-ov-dk">
                    <x-filament::icon :icon="$action['icon'] ?? 'heroicon-o-ellipsis-horizontal'" class="zz-ov-i" />{{ $action['name'] === 'orderSummaryCard' ? __('Card') : $action['label'] }}
                </a>
            @else
                <button type="button" wire:click="mountAction('{{ $action['name'] }}')" class="zz-ov-dk">
                    <x-filament::icon :icon="$action['icon'] ?? 'heroicon-o-ellipsis-horizontal'" class="zz-ov-i" />{{ $action['name'] === 'orderSummaryCard' ? __('Card') : $action['label'] }}
                </button>
            @endif
        @endforeach
        @if ($primary)
            <button type="button" wire:click="mountAction('{{ $primary['name'] }}')" class="zz-ov-go">
                <x-filament::icon :icon="$primary['icon'] ?? 'heroicon-o-arrow-path-rounded-square'" class="zz-ov-i zz-ov-sm" />{{ $primary['label'] }}
            </button>
        @endif
        <button type="button" class="zz-ov-dk" x-on:click="more = true" aria-label="{{ __('More actions') }}">
            <x-filament::icon icon="heroicon-o-ellipsis-horizontal" class="zz-ov-i" />{{ __('Action') }}
        </button>
    </div>

    {{-- more sheet --}}
    <div class="zz-ov-sheet-wrap" x-show="more" x-cloak x-transition.opacity>
        <div class="zz-ov-scrim" x-on:click="more = false"></div>
        <div class="zz-ov-sheet" role="dialog" aria-modal="true" aria-label="{{ __('Order actions') }}">
            <div class="zz-ov-grab"></div>
            <h4>{{ __('Order actions') }}</h4>
            @foreach ($actions as $action)
                @php($tone = in_array($action['color'], ['success', 'danger', 'warning', 'primary'], true) ? $action['color'] : 'gray')
                @if ($action['url'])
                    <a href="{{ $action['url'] }}" @if ($action['newTab']) target="_blank" rel="noopener" @endif class="zz-ov-row zz-ov-tone-{{ $tone }}">
                        <span class="zz-ov-ic"><x-filament::icon :icon="$action['icon'] ?? 'heroicon-o-ellipsis-horizontal'" class="zz-ov-i zz-ov-sm" /></span>{{ $action['label'] }}
                    </a>
                @else
                    <button type="button" wire:click="mountAction('{{ $action['name'] }}')" x-on:click="more = false" class="zz-ov-row zz-ov-tone-{{ $tone }}">
                        <span class="zz-ov-ic"><x-filament::icon :icon="$action['icon'] ?? 'heroicon-o-ellipsis-horizontal'" class="zz-ov-i zz-ov-sm" /></span>{{ $action['label'] }}
                    </button>
                @endif
            @endforeach
        </div>
    </div>
</div>
