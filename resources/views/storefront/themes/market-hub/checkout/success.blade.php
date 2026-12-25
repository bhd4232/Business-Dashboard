@extends(\App\Support\StorefrontThemeRegistry::layoutView($setting->storefrontTheme()))

@include('storefront.checkout.partials.success-meta-events')

@section('content')
    @php
        $success = \App\Support\StorefrontOrderSuccessPage::make($order, $setting, $previewSlug ?? null);
        $advancePayment = $success->payment;
        $isManualPayment = $success->isManualPayment;
        $manualPaymentLabel = $success->manualPaymentLabel;
        $isFullyPaidOnline = $success->isFullyPaidOnline;
        $money = fn (float $amount) => \App\Support\MoneyFormatter::currency($amount);
        $customer = $order->customer;
        $areaLabel = $order->shipping_zone === 'inside' ? __('Inside Dhaka') : __('Outside Dhaka');
        $deliveryTime = $order->shipping_zone ? $setting->deliveryTimeFor($order->shipping_zone) : null;
        $paymentTitle = match (true) {
            $isManualPayment => __(':method payment', ['method' => $manualPaymentLabel]),
            $isFullyPaidOnline => __('Paid online in full'),
            $advancePayment?->purpose === \App\Models\StorefrontPayment::PURPOSE_NEW_CUSTOMER_DELIVERY => __('Delivery advance payment'),
            default => __('Pre-order advance payment'),
        };
        $paymentDone = $advancePayment?->status === \App\Models\StorefrontPayment::STATUS_COMPLETED;
        $homeUrl = \App\Support\StorefrontUrl::home($previewSlug ?? null);
        // The company's WhatsApp group is not offered inside a reseller's store (owner request 2026-12-10).
        $isResellerStore = (bool) request()->attributes->get('storefront_reseller');
    @endphp

    <div class="mh-container mh-co-page" data-mh-page="checkout-success">
        @include('storefront.themes.market-hub.partials.checkout.page-head', [
            'crumbs' => [['label' => __('Home'), 'url' => $homeUrl], ['label' => __('Order placed'), 'url' => null]],
            'title' => __('Order placed'),
            'lead' => null,
            'step' => 3,
        ])

        <section class="mh-co-success mt-6" aria-labelledby="mh-success-title" data-mh-success>
            <div class="mh-co-success-icon" aria-hidden="true">
                <svg class="h-9 w-9" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
            </div>
            <p class="mh-co-success-eyebrow">{{ __('Order submitted') }}</p>
            <h2 id="mh-success-title" class="mt-2 text-2xl font-bold tracking-tight md:text-3xl">{{ __('Thank you, :name.', ['name' => $order->deliveryName()]) }}</h2>
            <p class="mh-co-muted mx-auto mt-3 max-w-xl text-sm md:text-base">
                {{ __('Order :number has been received. Our team will review and confirm it shortly.', ['number' => $order->order_number]) }}
            </p>
            @include('storefront.partials.order-repeated', ['class' => 'mh-co-note is-warning mx-auto mt-4 max-w-xl text-sm'])
            <div class="mt-5 flex flex-wrap items-center justify-center gap-3">
                <span class="mh-co-order-no">{{ __('Order') }} <strong data-order-number>{{ $order->order_number }}</strong></span>
                <span class="mh-co-pill is-pending" data-order-status>{{ $success->statusLabel() }}</span>
            </div>
            <div class="mt-6 flex flex-wrap justify-center gap-3">
                <a class="mh-btn mh-btn-primary" href="{{ $success->trackUrl }}">{{ __('Track this order') }}</a>
                <a class="mh-btn mh-btn-outline" href="{{ $success->productsUrl }}">{{ __('Continue shopping') }}</a>
            </div>
        </section>

        <div class="mh-co-layout">
            <div class="mh-co-stack">
                <section class="mh-co-card" aria-labelledby="mh-success-order">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <h2 id="mh-success-order" class="mh-co-card-title">{{ __('Order details') }}</h2>
                        <span class="mh-co-muted text-sm">{{ trans_choice(':count item|:count items', (int) $order->items->sum('quantity'), ['count' => (int) $order->items->sum('quantity')]) }}</span>
                    </div>

                    <ul class="mh-co-lines is-full">
                        @foreach ($order->items as $item)
                            @php $itemImage = $item->product?->image ? \App\Support\CompanyMedia::publicUrl($item->product->image, $company) : null; @endphp
                            <li>
                                <span class="mh-co-thumb" aria-hidden="true">
                                    @if ($itemImage)
                                        <img src="{{ $itemImage }}" alt="" width="112" height="112" loading="lazy" decoding="async">
                                    @else
                                        <span>{{ mb_substr((string) $item->product?->name, 0, 1) }}</span>
                                    @endif
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block text-sm font-semibold">{{ $item->product?->name }}</span>
                                    @if ($item->variant_label)
                                        <span class="mh-co-muted block text-xs">{{ $item->variant_label }}</span>
                                    @endif
                                    <span class="mh-co-muted block text-xs">{{ $money((float) $item->unit_price) }} &times; {{ $item->quantity }}</span>
                                </span>
                                <span class="shrink-0 text-sm font-semibold">{{ $money((float) $item->subtotal) }}</span>
                            </li>
                        @endforeach
                    </ul>

                    <dl class="mh-co-rows">
                        <div><dt>{{ __('Subtotal') }}</dt><dd>{{ $money($success->subtotal) }}</dd></div>
                        @if ($success->discount > 0)
                            <div><dt>{{ __('Discount') }}</dt><dd class="!text-[var(--mh-sale)]">- {{ $money($success->discount) }}</dd></div>
                        @endif
                        @if ($success->vat > 0)
                            <div><dt>{{ $setting->vatLabel() }}</dt><dd>{{ $money($success->vat) }}</dd></div>
                        @endif
                        <div><dt>{{ __('Delivery charge') }}</dt><dd>{{ $money($success->shippingFee) }}</dd></div>
                        @if ($success->packagingFee > 0)
                            <div><dt>{{ __('Packaging fee') }}</dt><dd>{{ $money($success->packagingFee) }}</dd></div>
                        @endif
                        <div class="is-total"><dt>{{ __('Total') }}</dt><dd data-order-total>{{ $money($success->total) }}</dd></div>
                        @if ($success->paid > 0)
                            <div><dt>{{ __('Paid') }}</dt><dd>{{ $money($success->paid) }}</dd></div>
                        @endif
                        <div class="is-strong"><dt>{{ __('Amount due on delivery') }}</dt><dd data-order-due>{{ $money($success->due) }}</dd></div>
                    </dl>
                </section>

                @if ($advancePayment)
                    <div class="mh-co-note {{ $paymentDone ? 'is-success' : 'is-warning' }}" data-order-payment>
                        <div class="flex flex-wrap justify-between gap-2 font-semibold">
                            <span>{{ $paymentTitle }}</span>
                            <span>{{ $money((float) $advancePayment->amount) }} &middot; {{ __(\App\Models\StorefrontPayment::STATUSES[$advancePayment->status] ?? ucfirst($advancePayment->status)) }}</span>
                        </div>
                        @unless ($paymentDone)
                            <p class="mt-1 text-xs">{{ $isManualPayment ? __('We are verifying your payment and will contact you if needed.') : __('The payment status updates automatically after gateway verification.') }}</p>
                        @endunless
                    </div>
                @endif

                <div class="grid gap-4 md:grid-cols-2">
                    @unless ($isResellerStore)
                        <section class="mh-co-card" data-mh-whatsapp-group>
                            <h2 class="text-base font-semibold">{{ __('Get product and stock updates') }}</h2>
                            <p class="mh-co-muted mt-2 text-sm">{{ $setting->whatsappGroupMessage() }}</p>
                            <a class="mh-btn mt-4 bg-[var(--mh-success)] text-white hover:opacity-90" href="{{ $setting->whatsappGroupUrl() }}" target="_blank" rel="noopener">{{ __('Join WhatsApp group') }}</a>
                        </section>
                    @endunless
                    <section class="mh-co-card {{ $isResellerStore ? 'md:col-span-2' : '' }}">
                        <h2 class="text-base font-semibold">{{ __('Problem with this parcel?') }}</h2>
                        <p class="mh-co-muted mt-2 text-sm">{{ __('Report damaged products, wrong items, or a quantity mismatch using this order ID.') }}</p>
                        <a class="mh-btn mh-btn-outline mt-4" href="{{ $success->complaintUrl }}">{{ __('Submit a complaint') }}</a>
                    </section>
                </div>
            </div>

            <aside class="mh-co-summary" aria-labelledby="mh-success-delivery">
                <section class="mh-co-card">
                    <h2 id="mh-success-delivery" class="mh-co-card-title">{{ __('Customer & delivery') }}</h2>
                    <dl class="mh-co-dl">
                        <div><dt>{{ __('Name') }}</dt><dd>{{ $order->deliveryName() }}</dd></div>
                        <div><dt>{{ __('Phone') }}</dt><dd>{{ $customer?->phone }}</dd></div>
                        @if ($order->buyerEmail())
                            <div><dt>{{ __('Email') }}</dt><dd class="break-all">{{ $order->buyerEmail() }}</dd></div>
                        @endif
                        <div><dt>{{ __('Delivery area') }}</dt><dd>{{ $areaLabel }}</dd></div>
                        @if ($deliveryTime)
                            <div data-order-delivery-time><dt>{{ __('Delivery time') }}</dt><dd>{{ $deliveryTime }}</dd></div>
                        @endif
                        <div><dt>{{ __('Address') }}</dt><dd class="leading-5">{{ $order->deliveryAddress() }}</dd></div>
                    </dl>
                </section>
                @if ($success->showOrderHistoryLink)
                    <p class="mh-co-note text-sm">
                        {{ __('Want to see all your storefront orders? Visit') }}
                        <a class="mh-co-link" href="{{ $success->orderHistoryUrl }}">{{ __('order history') }}</a>.
                    </p>
                @endif
            </aside>
        </div>
    </div>
@endsection
