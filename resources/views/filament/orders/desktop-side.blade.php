{{-- Order page on a wide screen, right column (stays in view while scrolling): customer, the money, the courier, folded risk and cost figures (owner request 2026-11-04). --}}
@php
    use App\Filament\Resources\Orders\Schemas\OrderInfolist;
    use App\Models\CourierBooking;
    use App\Models\CustomerRiskProfile;
    use App\Models\CustomerRiskReview;
    use App\Models\Order;
    use App\Services\ResellerOwnCourierService;
    use App\Support\MoneyFormatter;
    use App\Support\PhoneLinks;

    $livewire = $getLivewire();
    /** @var Order $order */
    $order = $livewire->getRecord();
    $order->loadMissing(['customer', 'items.product', 'latestCourierBooking.provider', 'latestFraudCheck', 'latestRiskReview']);

    $money = fn ($amount): string => MoneyFormatter::screenCurrency($amount, 'BDT');
    $actions = $livewire->mobileActions();
    $customer = $order->customer;
    $customerUrl = OrderInfolist::customerUrl($order);
    $initials = $customer ? mb_strtoupper(mb_substr(trim($customer->name), 0, 1).mb_substr(trim((string) strrchr(trim($customer->name), ' ')), 1, 1)) : '?';
    $telUrl = PhoneLinks::telUrl($customer?->phone);
    $whatsappUrl = PhoneLinks::whatsappUrl($customer?->phone);
    $booking = $order->latestCourierBooking;
    $total = (float) $order->total_amount;
    $paid = (float) $order->paid_amount;
    $paidPercent = $total > 0 ? max(0, min(100, round($paid / $total * 100))) : 0;
    $own = (bool) $order->reseller_own_courier;
    $ownCourier = app(ResellerOwnCourierService::class);
    $returnCharge = $ownCourier->returnChargeOf($order);
    $weight = $order->items->sum(fn ($item): float => (int) $item->quantity * ($item->unitWeightKg() ?? 0.0));
    $profit = $order->profit();
    $risk = $order->latestFraudCheck;
    $review = $order->latestRiskReview;
@endphp

<div class="zz-od-sidein">
    {{-- customer --}}
    <div class="zz-od-card">
        <h3 class="zz-od-h">{{ __('Customer') }}</h3>
        <div class="zz-od-cust">
            <div class="zz-od-av" aria-hidden="true">{{ $initials }}</div>
            <div class="zz-od-cust-name">
                @if ($customerUrl)
                    <a href="{{ $customerUrl }}">{{ $customer->name }}</a>
                @else
                    <strong>{{ $customer?->name ?? '—' }}</strong>
                @endif
                <div>{{ $customer?->phone ?: '—' }}</div>
            </div>
        </div>
        @if ($telUrl || $whatsappUrl)
            <div class="zz-od-acts">
                @if ($telUrl)
                    <a href="{{ $telUrl }}" class="zz-od-btn"><x-filament::icon icon="heroicon-o-phone" class="zz-od-i zz-od-sm" />{{ __('Call') }}</a>
                @endif
                @if ($whatsappUrl)
                    <a href="{{ $whatsappUrl }}" target="_blank" rel="noopener" class="zz-od-btn zz-od-ok"><x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="zz-od-i zz-od-sm" />{{ __('WhatsApp') }}</a>
                @endif
            </div>
        @endif
    </div>

    {{-- payment --}}
    <div class="zz-od-card">
        <h3 class="zz-od-h"><x-filament::icon icon="heroicon-o-banknotes" class="zz-od-i zz-od-sm" />{{ __('Payment') }}</h3>
        <div class="zz-od-total"><small>{{ __('Grand total') }}</small><b>{{ $money($total) }}</b></div>
        <div class="zz-od-meter" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $paidPercent }}" aria-label="{{ __('Advance / paid amount') }}"><i style="width: {{ $paidPercent }}%"></i></div>
        <div class="zz-od-two">
            <div class="zz-od-paid"><small>{{ __('Advance / paid amount') }}</small><b>{{ $money($paid) }}</b></div>
            <div class="zz-od-due"><small>{{ __('Due amount') }}</small><b>{{ $money($order->due_amount) }}</b></div>
        </div>
    </div>

    {{-- courier --}}
    @if ($own)
        <div class="zz-od-card">
            <h3 class="zz-od-h"><x-filament::icon icon="heroicon-o-truck" class="zz-od-i zz-od-sm" />{{ __('Reseller\'s own courier') }}</h3>
            <div class="zz-od-kv">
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
            @if (($lines = OrderInfolist::resellerPaymentLines($order)) !== [])
                <ul class="zz-od-lines">
                    @foreach ($lines as $line)
                        <li>{{ $line }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    @elseif (! $order->usesCourier())
        @include('filament.orders.delivery-card', ['p' => 'zz-od'])
    @else
        <div class="zz-od-card">
            <h3 class="zz-od-h"><x-filament::icon icon="heroicon-o-truck" class="zz-od-i zz-od-sm" />{{ __('Courier') }}</h3>
            <div class="zz-od-kv">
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
                    <button type="button" wire:click="mountAction('{{ $name }}')" class="zz-od-btn zz-od-pri zz-od-full"><x-filament::icon icon="heroicon-o-truck" class="zz-od-i zz-od-sm" />{{ $actions[$name]['label'] }}</button>
                @endif
            @endforeach
        </div>
    @endif

    @if ($returnCharge > 0)
        <div class="zz-od-card">
            <h3 class="zz-od-h">{{ __('Return charge') }}</h3>
            <div class="zz-od-kv"><div><span>{{ __('Taken from the reseller\'s deposit') }}</span><b>{{ $money($returnCharge) }}</b></div></div>
        </div>
    @endif

    {{-- folded figures --}}
    <details class="zz-od-card zz-od-fold">
        <summary><span>{{ __('Customer risk score') }}</span><b>{{ $risk?->risk_score !== null ? $risk->risk_score.' · '.__(CustomerRiskProfile::LEVELS[$risk->risk_level ?? ''] ?? $risk->risk_level) : __('Not checked') }}</b></summary>
        <div class="zz-od-kv">
            <div><span>{{ __('Checked At') }}</span><b>{{ $risk?->created_at?->localFormat('d M Y, h:i A') ?? __('Never') }}</b></div>
            <div><span>{{ __('Review Status') }}</span><b>{{ CustomerRiskReview::STATUSES[$review?->status ?? ''] ?? __('Not required') }}</b></div>
            <div><span>{{ __('Approval Type') }}</span><b>{{ CustomerRiskReview::TYPES[$review?->approval_type ?? ''] ?? __('Not required') }}</b></div>
            <div><span>{{ __('Review Note') }}</span><b>{{ filled($review?->review_note) ? $review->review_note : '—' }}</b></div>
        </div>
    </details>

    <details class="zz-od-card zz-od-fold">
        <summary><span>{{ __('Weight, costs and profit') }}</span><b>{{ \App\Support\BanglaDigits::numberFormat($weight, 3) }} kg · {{ $money($profit) }}</b></summary>
        <div class="zz-od-kv">
            <div><span>{{ __('Total Weight') }}</span><b>{{ \App\Support\BanglaDigits::numberFormat($weight, 3) }} kg</b></div>
            <div><span>{{ __('Associated Costs') }}</span><b>{{ $money($order->totalCost()) }}</b></div>
            <div><span>{{ __('Profit') }}</span><b class="{{ $profit >= 0 ? 'zz-od-good' : 'zz-od-badtext' }}">{{ $money($profit) }}</b></div>
        </div>
    </details>
</div>
