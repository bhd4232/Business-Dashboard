@php
    use App\Filament\Reseller\Pages\Orders;
    use App\Models\Order;
    use App\Models\ResellerCommission;
    use App\Services\ResellerOwnCourierService;
    use App\Support\CompanyMedia;
    use App\Support\MoneyFormatter;

    $stage = $order->workflowStage();
    $stageColor = match ($stage) {
        Order::STAGE_DELIVERED, Order::STAGE_COMPLETED => 'success',
        Order::STAGE_SHIPPING, Order::STAGE_PROCESSING => 'warning',
        Order::STAGE_CANCELLED, Order::STAGE_RETURNED, Order::STAGE_REFUNDED => 'danger',
        default => 'gray',
    };
    $closed = in_array($stage, [Order::STAGE_CANCELLED, Order::STAGE_RETURNED, Order::STAGE_REFUNDED], true);
    $finished = $closed || in_array($stage, [Order::STAGE_DELIVERED, Order::STAGE_COMPLETED], true);
    $commission = $order->resellerCommission;
    // A reseller's staff handle the order but never see the money the reseller makes on it.
    $showMoney = ! (auth('customer')->user()?->isResellerStaff() ?? false);
    $courierInfo = Orders::courierFor($order);
    $customer = $order->customer;
    $own = (bool) $order->reseller_own_courier;
    $card = 'rounded-2xl bg-white ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10';
    $head = 'border-b border-gray-100 px-4 py-3 text-sm font-semibold dark:border-white/10';

    // The timeline: the order being placed, then every status change; an open order ends with the delivery still to come.
    $steps = collect([[
        'label' => __('Order placed'),
        'when' => $order->created_at,
        'note' => null,
    ]])->concat($order->statusTransitions->map(fn ($transition): array => [
        'label' => __(Order::STATUSES[$transition->to_status] ?? $transition->to_status)
            .($transition->to_delivery_status ? ' ('.__(Order::DELIVERY_STATUSES[$transition->to_delivery_status] ?? $transition->to_delivery_status).')' : ''),
        'when' => $transition->created_at,
        'note' => null,
    ]));
    $lastIndex = $steps->count() - 1;
@endphp

<div class="space-y-4" data-order-detail>
    <div class="flex flex-wrap items-center gap-2">
        <x-filament::badge :color="$stageColor">{{ __(Order::WORKFLOW_STAGES[$stage] ?? Order::STATUSES[$stage] ?? $stage) }}</x-filament::badge>
        <span class="text-sm text-gray-500 dark:text-gray-400">
            {{ ($order->order_date ? \App\Support\BanglaDigits::formatDate($order->order_date, 'j F, Y') : null) }} · {{ $own ? __('Own courier') : __('Store delivery (cash on delivery)') }}
        </span>
    </div>

    {{-- Timeline --}}
    <section class="{{ $card }}">
        <div class="{{ $head }}">{{ __('Timeline') }}</div>
        <ol class="px-4 py-4">
            @foreach ($steps as $index => $step)
                @php $isLast = $index === $lastIndex && ! $finished; @endphp
                <li class="flex gap-3">
                    <div class="flex flex-col items-center">
                        <span class="mt-1.5 h-3 w-3 rounded-full bg-success-500 ring-4 ring-success-100 dark:ring-success-500/20"></span>
                        @if ($index < $lastIndex || ! $finished)
                            <span class="my-1 w-0.5 flex-1 bg-gray-200 dark:bg-white/10"></span>
                        @endif
                    </div>
                    <div class="pb-3.5">
                        <div class="font-semibold">{{ $step['label'] }}</div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">
                            {{ $step['when']?->localFormat('j F, h:i A') }}@if ($isLast) · {{ __('Now here') }}@endif
                        </div>
                    </div>
                </li>
            @endforeach
            @unless ($finished)
                <li class="flex gap-3">
                    <div class="flex flex-col items-center"><span class="mt-1.5 h-3 w-3 rounded-full bg-gray-300 dark:bg-white/20"></span></div>
                    <div>
                        <div class="font-semibold text-gray-500 dark:text-gray-400">{{ __('Delivery') }}</div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Not yet') }}</div>
                    </div>
                </li>
            @endunless
        </ol>
    </section>

    {{-- Courier --}}
    @if ($courierInfo)
        <section class="{{ $card }} flex flex-col gap-3 p-4">
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-primary-500 text-sm font-bold text-white">{{ \Illuminate\Support\Str::of($courierInfo['name'] ?: '—')->substr(0, 2)->upper() }}</span>
                <div class="min-w-0">
                    <div class="font-semibold">{{ __('Courier') }}: {{ $courierInfo['name'] ?: '—' }}</div>
                    @if ($courierInfo['parcel'])
                        <div class="text-sm text-gray-500 dark:text-gray-400">{{ __('Parcel ID') }} <b class="text-gray-950 dark:text-white">{{ $courierInfo['parcel'] }}</b></div>
                    @endif
                </div>
            </div>
            @if ($courierInfo['url'])
                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ $courierInfo['url'] }}" target="_blank" rel="noopener" class="fi-btn fi-color-gray fi-size-md inline-flex flex-1 items-center justify-center rounded-lg px-3 py-2 text-sm font-semibold text-gray-950 ring-1 ring-gray-950/10 dark:text-white dark:ring-white/20">{{ __('Track parcel') }}</a>
                    @include('filament.reseller.partials.copy-tracking-link', ['url' => $courierInfo['url']])
                </div>
            @endif
        </section>
    @endif

    {{-- Extra shipments: what was sent to the customer afterwards, with proof --}}
    @if ($order->extraShipments->isNotEmpty())
        <section class="{{ $card }}">
            <div class="{{ $head }}">{{ __('Extra shipments') }}</div>
            <div class="divide-y divide-gray-100 dark:divide-white/10">
                @foreach ($order->extraShipments as $shipment)
                    <div class="space-y-2 p-4 text-sm">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="font-semibold">{{ __(\App\Support\Lang::map(\App\Models\OrderExtraShipment::REASONS)[$shipment->reason] ?? $shipment->reason) }}</span>
                            <span class="text-xs text-gray-500 dark:text-gray-400">{{ ($shipment->sent_on ? \App\Support\BanglaDigits::formatDate($shipment->sent_on, 'j F Y') : null) }}</span>
                        </div>
                        <div>{{ $shipment->itemsText() }}</div>
                        @if ($shipment->charge_paid_by !== 'none')
                            <div class="text-gray-600 dark:text-gray-300">{{ __(\App\Support\Lang::map(\App\Models\OrderExtraShipment::PAID_BY)[$shipment->charge_paid_by] ?? $shipment->charge_paid_by) }}: <b>{{ MoneyFormatter::screenCurrency((float) $shipment->delivery_charge, $currency) }}</b>@if ((float) $shipment->reseller_charged > 0) · {{ __('taken from your balance') }}@endif</div>
                        @endif
                        @if (filled($shipment->courier_name) || filled($shipment->tracking_id))
                            <div class="text-gray-600 dark:text-gray-300">{{ $shipment->courier_name }} {{ $shipment->tracking_id }}</div>
                        @endif
                        @if (filled($shipment->note))
                            <div class="text-gray-600 dark:text-gray-300">{{ $shipment->note }}</div>
                        @endif
                        @include('filament.orders.extra-shipment-proofs', ['shipment' => $shipment])
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    {{-- Customer --}}
    <section class="{{ $card }}">
        <div class="{{ $head }}">{{ __('Customer') }}</div>
        <div class="space-y-3 p-4 text-sm">
            <div class="flex items-center gap-3">
                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400">
                    <x-filament::icon icon="heroicon-o-user" class="h-5 w-5" />
                </span>
                <div class="min-w-0 flex-1">
                    <div class="font-semibold">{{ $order->deliveryName() }}</div>
                    <div class="text-gray-500 dark:text-gray-400">{{ $customer?->phone ?? '—' }}</div>
                </div>
                @if ($customer?->phone)
                    <a href="tel:{{ $customer->phone }}" class="flex h-11 w-11 items-center justify-center rounded-xl ring-1 ring-gray-950/10 dark:ring-white/20" aria-label="{{ __('Call') }}">
                        <x-filament::icon icon="heroicon-o-phone" class="h-5 w-5" />
                    </a>
                @endif
            </div>
            <hr class="border-gray-100 dark:border-white/10">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Address') }}</div>
                <div>{{ $order->deliveryAddress() ?? '—' }}</div>
            </div>
        </div>
    </section>

    {{-- Items --}}
    <section class="{{ $card }}">
        <div class="{{ $head }} flex items-center justify-between">
            <span>{{ __('Items') }}</span>
            <span class="text-xs font-normal text-gray-500 dark:text-gray-400">{{ trans_choice(':count item|:count items', $order->items->count(), ['count' => \App\Support\BanglaDigits::number($order->items->count())]) }}</span>
        </div>
        <div class="divide-y divide-gray-100 px-4 dark:divide-white/10">
            @foreach ($order->items as $item)
                @php $photo = $item->product ? CompanyMedia::filamentPublicUrl($item->product->image, $item->product) : null; @endphp
                <div class="flex items-center gap-3 py-3">
                    <span class="flex h-14 w-14 shrink-0 items-center justify-center overflow-hidden rounded-xl bg-gray-100 dark:bg-white/10">
                        @if ($photo)
                            <img src="{{ $photo }}" alt="" class="h-full w-full object-cover">
                        @else
                            <x-filament::icon icon="heroicon-o-photo" class="h-5 w-5 text-gray-400" />
                        @endif
                    </span>
                    <div class="min-w-0 flex-1">
                        <div class="truncate font-semibold">{{ $item->product?->name ?? '—' }}</div>
                        <div class="text-xs text-gray-500 dark:text-gray-400">
                            @if ($item->variant_label){{ $item->variant_label }} · @endif{{ \App\Support\BanglaDigits::number($item->quantity) }} × {{ MoneyFormatter::screenCurrency($item->buyerUnitPrice(), $currency) }}
                        </div>
                    </div>
                    <div class="font-semibold tabular-nums">{{ MoneyFormatter::screenCurrency($item->buyerSubtotal(), $currency) }}</div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- The money --}}
    <section class="{{ $card }}">
        <div class="{{ $head }}">{{ __('Accounts') }}</div>
        <div class="space-y-2.5 p-4 text-sm">
            @if ($own)
                @php
                    $courier = app(ResellerOwnCourierService::class);
                    $outstanding = $courier->outstandingAmount($order);
                @endphp
                <div class="flex justify-between gap-3"><span class="text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</span><span class="tabular-nums">{{ MoneyFormatter::screenCurrency($order->buyerTotal(), $currency) }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-gray-500 dark:text-gray-400">{{ __('You pay the store') }}</span><span class="tabular-nums">{{ MoneyFormatter::screenCurrency($order->total_amount, $currency) }}</span></div>
                @if ((float) $order->packaging_fee > 0)
                    <div class="flex justify-between gap-3"><span class="text-gray-500 dark:text-gray-400">{{ __('Packaging charge') }}</span><span class="tabular-nums">{{ MoneyFormatter::screenCurrency($order->packaging_fee, $currency) }}</span></div>
                @endif
                @if ($outstanding > 0 && $order->status !== Order::STATUS_CANCELLED)
                    <div class="flex justify-between gap-3"><span class="text-gray-500 dark:text-gray-400">{{ __('Still to send') }}</span><span class="tabular-nums">{{ MoneyFormatter::screenCurrency($outstanding, $currency) }}</span></div>
                @endif
                <div class="flex justify-between gap-3"><span class="text-gray-500 dark:text-gray-400">{{ __('Advance payment') }}</span><span>{{ \App\Services\ResellerOwnCourierService::paymentStateLabels()[$courier->paymentState($order)] }}</span></div>
                <div class="flex justify-between gap-3"><span class="text-gray-500 dark:text-gray-400">{{ __('Packed') }}</span><span>{{ ($order->reseller_parcel_packed_at ? \App\Support\BanglaDigits::formatDate($order->reseller_parcel_packed_at, 'j F, h:i A') : null) ?? __('Not yet') }}</span></div>
            @else
                <div class="flex justify-between gap-3"><span class="text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</span><span class="tabular-nums">{{ MoneyFormatter::screenCurrency($order->buyerTotal(), $currency) }}</span></div>
                @if ($showMoney && $commission)
                    {{-- The sale amount already holds the delivery charge, so the cost is the products plus the delivery: sale - cost = profit. --}}
                    @php $delivery = round((float) $order->shipping_fee + (float) $order->packaging_fee, 2); @endphp
                    <div class="flex justify-between gap-3"><span class="text-gray-500 dark:text-gray-400">{{ __('Cost of the products') }}</span><span class="tabular-nums">{{ MoneyFormatter::screenCurrency($commission->base_amount, $currency) }}</span></div>
                    @if ($delivery > 0)
                        <div class="flex justify-between gap-3"><span class="text-gray-500 dark:text-gray-400">{{ __('Delivery charge') }}</span><span class="tabular-nums" data-order-delivery>{{ MoneyFormatter::screenCurrency($delivery, $currency) }}</span></div>
                    @endif
                    <div class="flex justify-between gap-3 font-semibold"><span>{{ __('Your cost') }}</span><span class="tabular-nums" data-order-cost>{{ MoneyFormatter::screenCurrency((float) $commission->base_amount + $delivery, $currency) }}</span></div>
                    @if ($order->items->contains(fn ($item): bool => $item->reseller_base_price === null))
                        {{-- info-tip:keep (state of this order: some lines have no recorded cost) --}}
                        <p class="text-xs text-warning-700 dark:text-warning-400" data-missing-cost>{{ __('The cost of some products on this order is not recorded, so they are not in your profit. Contact the store.') }}</p>
                    @endif
                @endif
            @endif

            @if ($showMoney && $order->isResellerPrepaid())
                @php
                    $balances = app(ResellerOwnCourierService::class);
                @endphp
                @if (($toEarnings = $balances->earningsReturnedFrom($order)) > 0)
                    <div class="flex justify-between gap-3"><span class="text-gray-500 dark:text-gray-400">{{ __('Back to your earnings') }}</span><span class="tabular-nums" data-order-to-earnings>{{ MoneyFormatter::screenCurrency($toEarnings, $currency) }}</span></div>
                @endif
                @if (($credited = $balances->creditedFrom($order)) > 0)
                    <div class="flex justify-between gap-3"><span class="text-gray-500 dark:text-gray-400">{{ __('Added to your deposit') }}</span><span class="tabular-nums">{{ MoneyFormatter::screenCurrency($credited, $currency) }}</span></div>
                @endif
            @endif

            @if ($showMoney)
                <hr class="border-gray-100 dark:border-white/10">
                <div class="flex items-center justify-between gap-3">
                    <span class="font-semibold">{{ __('My profit') }}</span>
                    @if ($own && ! $commission)
                        <span class="text-gray-500 dark:text-gray-400">{{ __('None (own courier)') }}</span>
                    @elseif ($commission)
                        <span class="flex items-center gap-1.5 font-semibold tabular-nums text-success-700 dark:text-success-400">
                            {{ MoneyFormatter::screenCurrency($commission->amount, $currency) }}
                            <x-filament::badge :color="$commission->status === ResellerCommission::STATUS_PAYABLE ? 'success' : ($commission->status === ResellerCommission::STATUS_CANCELLED ? 'danger' : 'warning')" size="sm">
                                {{ ResellerCommission::portalLabel($commission->status) }}
                            </x-filament::badge>
                        </span>
                    @else
                        <span class="text-gray-500 dark:text-gray-400">{{ __('No wholesale rate') }}</span>
                    @endif
                </div>
                @if ($commission && $commission->status === ResellerCommission::STATUS_PENDING)
                    {{-- info-tip:keep (status of the commission) --}}
                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Your profit becomes payable once the order is delivered.') }}</p>
                @endif
            @endif
        </div>
    </section>

    @if ($own && $order->resellerAdvancePayments->isNotEmpty())
        @php
            $paymentStatuses = [
                \App\Models\StorefrontPayment::STATUS_PENDING => __('Waiting for verification'),
                \App\Models\StorefrontPayment::STATUS_COMPLETED => __('Verified'),
                \App\Models\StorefrontPayment::STATUS_FAILED => __('Rejected'),
            ];
        @endphp
        <section class="{{ $card }}">
            <div class="{{ $head }}">{{ __('Advance payment') }}</div>
            <div class="divide-y divide-gray-100 px-4 text-sm dark:divide-white/10">
                @foreach ($order->resellerAdvancePayments as $payment)
                    <div class="flex items-center justify-between gap-3 py-3">
                        <div class="min-w-0">
                            <div class="truncate font-medium">{{ $payment->gateway === \App\Services\ResellerOwnCourierService::GATEWAY_DEPOSIT ? __('From your deposit') : ($payment->gateway === ResellerOwnCourierService::GATEWAY_EARNINGS ? __('From your earnings') : (isset(\App\Support\Lang::map(\App\Services\ResellerOwnCourierService::ONLINE_GATEWAYS)[$payment->gateway]) ? __('Online (:gateway)', ['gateway' => \App\Support\Lang::map(\App\Services\ResellerOwnCourierService::ONLINE_GATEWAYS)[$payment->gateway]]) : $payment->transaction_id)) }}</div>
                            <div class="text-xs text-gray-500 dark:text-gray-400">{{ $paymentStatuses[$payment->status] ?? $payment->status }}</div>
                        </div>
                        <div class="font-semibold tabular-nums">{{ MoneyFormatter::screenCurrency($payment->amount, $currency) }}</div>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if ($showMoney && ($returnCharge = app(ResellerOwnCourierService::class)->returnChargeOf($order)) > 0)
        <section class="{{ $card }} p-4">
            <div class="mb-1 text-sm font-semibold">{{ __('Return charge') }}</div>
            <p class="text-sm">{{ __(':amount was taken from your deposit because this order was returned.', ['amount' => MoneyFormatter::screenCurrency($returnCharge, $currency)]) }}</p>
        </section>
    @endif
</div>
