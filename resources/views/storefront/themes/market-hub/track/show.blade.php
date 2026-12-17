@extends(\App\Support\StorefrontThemeRegistry::layoutView($setting->storefrontTheme()))

@section('content')
    @php
        $page = \App\Support\StorefrontTrackPage::make($company, $setting, $order, $previewSlug ?? null);
        $money = fn (float $amount) => \App\Support\MoneyFormatter::currency($amount, $page->currency);
        $homeUrl = \App\Support\StorefrontUrl::home($previewSlug ?? null);
        // Inside a reseller's store StorefrontThemeRegistry::page() already swapped these for the reseller's own phone.
        $helpline = filled($setting->marketplace_helpline) ? trim((string) $setting->marketplace_helpline) : (filled($setting->phone_number) ? trim((string) $setting->phone_number) : null);
        $helplineHref = $helpline ? 'tel:'.preg_replace('/[^\d+]/', '', $helpline) : null;
        $storeReseller = request()->attributes->get('storefront_reseller');
        $storeName = $storeReseller ? $storeReseller->resellerStoreName() : $company->name;
        $stateText = [
            \App\Support\StorefrontTrackPage::STATE_DONE => __('Completed'),
            \App\Support\StorefrontTrackPage::STATE_CURRENT => __('Current step'),
            \App\Support\StorefrontTrackPage::STATE_TODO => __('Not reached yet'),
        ];
        $statusTone = $page->exceptionMessage ? 'is-danger' : ($page->isDelivered ? 'is-success' : 'is-pending');
    @endphp

    <div class="mh-container mh-co-page" data-mh-page="track">
        @include('storefront.themes.market-hub.partials.checkout.page-head', [
            'crumbs' => [['label' => __('Home'), 'url' => $homeUrl], ['label' => __('Order tracking'), 'url' => null]],
            'title' => __('Track your order'),
            'lead' => __('Enter your order number to see the latest order, delivery, and courier information from :store.', ['store' => $storeName]),
            'step' => null,
        ])

        <form class="mh-panel mt-6" method="GET" action="{{ $page->lookupUrl }}" aria-labelledby="mh-track-lookup" data-track-form>
            <h2 id="mh-track-lookup" class="sr-only">{{ __('Find your order') }}</h2>
            <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] md:items-end">
                <label class="mh-co-field">
                    <span class="mh-co-label">{{ __('Order number') }}</span>
                    <input id="order_number" class="mh-co-input" name="order_number" type="text" autocomplete="off" spellcheck="false" value="{{ $orderNumber }}" placeholder="{{ __('Example: :number', ['number' => $company->invoice_prefix.'-'.now()->format('Ymd').'-001']) }}" @if (! empty($notFound)) aria-invalid="true" aria-describedby="track-not-found" @endif>
                </label>
                <label class="mh-co-field">
                    <span class="mh-co-label">{{ __('Phone number used on the order') }}</span>
                    <input id="phone" class="mh-co-input" name="phone" type="tel" inputmode="tel" autocomplete="tel" value="{{ $phone }}" placeholder="01XXXXXXXXX" @if (! empty($notFound)) aria-invalid="true" aria-describedby="track-not-found" @endif>
                </label>
                <button class="mh-btn mh-btn-primary min-h-12" type="submit">
                    <svg class="h-4 w-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m21 21-5.197-5.197m0 0A7.5 7.5 0 1 0 5.196 5.196a7.5 7.5 0 0 0 10.607 10.607Z"/></svg>
                    {{ __('Track order') }}
                </button>
            </div>
            <p class="mh-co-hint">
                <svg class="mt-0.5 h-4 w-4 shrink-0 text-[var(--storefront-brand)]" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 11.25h10.5a2.25 2.25 0 0 0 2.25-2.25v-6.75a2.25 2.25 0 0 0-2.25-2.25H6.75a2.25 2.25 0 0 0-2.25 2.25v6.75a2.25 2.25 0 0 0 2.25 2.25Z"/></svg>
                {{ __('For your privacy, enter the phone number used when placing the order to view its details.') }}
            </p>

            @if (! empty($notFound))
                <div id="track-not-found" class="mh-co-note is-warning mt-4" role="alert" data-track-not-found>
                    {{ __("We couldn't find an order matching that order number and phone number. Please check both and try again.") }}
                </div>
            @endif
        </form>

        @if (! $order)
            @if (empty($notFound))
                <div class="mh-co-empty mt-6 !bg-transparent">
                    <span class="mh-co-empty-icon !bg-[var(--mh-soft)]" aria-hidden="true">
                        <svg class="h-8 w-8" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12"/></svg>
                    </span>
                    <h2 class="mt-2 text-lg font-semibold">{{ __('Enter an order number') }}</h2>
                    <p class="mh-co-muted mx-auto max-w-md text-sm">{{ __('After checkout, use the order number from the success page or invoice to track status here.') }}</p>
                </div>
            @endif
        @else
            <section class="mh-co-card mt-6" aria-labelledby="mh-track-order" data-track-result>
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <p class="mh-co-muted text-xs">{{ __('Order number') }}</p>
                        <h2 id="mh-track-order" class="mt-0.5 text-xl font-bold md:text-2xl" data-track-order-number>{{ $order->order_number }}</h2>
                        @if ($page->orderDate)
                            <p class="mh-co-muted mt-0.5 text-sm">{{ __('Placed on :date', ['date' => $page->orderDate]) }}</p>
                        @endif
                    </div>
                    <div class="flex flex-wrap items-center gap-x-5 gap-y-2 sm:text-end">
                        <span class="mh-co-pill {{ $statusTone }}" data-track-status>{{ $page->statusLabel }}</span>
                        <div>
                            <p class="mh-co-muted text-xs">{{ __('Order total') }}</p>
                            <p class="text-xl font-bold md:text-2xl" data-track-total>{{ $money($page->total) }}</p>
                        </div>
                    </div>
                </div>

                @if ($page->exceptionMessage)
                    <div class="mh-co-note is-danger mt-5" role="status" data-track-exception>{{ $page->exceptionMessage }}</div>
                @elseif ($page->isDelivered)
                    <div class="mh-co-note is-success mt-5" role="status" data-track-delivered>{{ __('Your order has been delivered.') }}</div>
                @endif

                <h3 class="sr-only">{{ __('Order progress') }}</h3>
                <ol class="mh-co-track-steps" aria-label="{{ __('Order progress') }}">
                    @foreach ($page->steps as $step)
                        <li class="mh-co-track-step is-{{ $step['state'] }}" data-track-step="{{ $step['key'] }}" data-state="{{ $step['state'] }}" @if ($step['state'] === \App\Support\StorefrontTrackPage::STATE_CURRENT) aria-current="step" @endif>
                            <span class="mh-co-track-dot" aria-hidden="true">
                                @if ($step['state'] === \App\Support\StorefrontTrackPage::STATE_DONE)
                                    <svg class="h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3"><path stroke-linecap="round" stroke-linejoin="round" d="m4.5 12.75 6 6 9-13.5"/></svg>
                                @else
                                    {{ $loop->iteration }}
                                @endif
                            </span>
                            <span class="mh-co-track-label">
                                {{ $step['label'] }}
                                <span class="sr-only">({{ $stateText[$step['state']] }})</span>
                            </span>
                        </li>
                    @endforeach
                </ol>
            </section>

            <div class="mh-co-layout">
                <div class="mh-co-stack">
                    @if ($page->hasDeliveryUpdate || $page->courier)
                        <section class="mh-co-card" aria-labelledby="mh-track-delivery">
                            <h2 id="mh-track-delivery" class="mh-co-card-title">{{ __('Delivery update') }}</h2>
                            <dl class="mh-co-dl sm:grid-cols-2">
                                <div>
                                    <dt>{{ __('Delivery') }}</dt>
                                    <dd data-track-delivery-status>{{ $page->deliveryStatusLabel }}</dd>
                                </div>
                                @if ($page->courier)
                                    @if ($page->courier['provider'])
                                        <div>
                                            <dt>{{ __('Courier') }}</dt>
                                            <dd>{{ $page->courier['provider'] }}</dd>
                                        </div>
                                    @endif
                                    <div>
                                        <dt>{{ __('Tracking ID') }}</dt>
                                        <dd class="break-all" data-track-courier-id>{{ $page->courier['trackingId'] ?: __('Pending') }}</dd>
                                    </div>
                                    <div>
                                        <dt>{{ __('Booking status') }}</dt>
                                        <dd>{{ $page->courier['statusLabel'] }}</dd>
                                    </div>
                                @endif
                            </dl>
                        </section>
                    @endif

                    @if ($trackingUpdates->isNotEmpty())
                        <section class="mh-co-card" aria-labelledby="mh-track-updates" data-track-updates>
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <h2 id="mh-track-updates" class="mh-co-card-title">{{ __('Tracking Updates') }}</h2>
                                <span class="mh-chip mh-chip-soft !min-h-8 text-xs">{{ trans_choice(':count update|:count updates', $trackingUpdates->count(), ['count' => $trackingUpdates->count()]) }}</span>
                            </div>
                            <ol class="mh-co-timeline">
                                @foreach ($trackingUpdates as $update)
                                    <li class="{{ $loop->first ? 'is-latest' : '' }}">
                                        <div class="flex flex-wrap items-start justify-between gap-x-4 gap-y-1">
                                            <div class="min-w-0">
                                                <p class="text-sm font-semibold">
                                                    {{ $update['title'] }}
                                                    @if ($loop->first)
                                                        <span class="mh-badge mh-badge-best ms-1">{{ __('Latest') }}</span>
                                                    @endif
                                                </p>
                                                <p class="mh-co-muted mt-0.5 text-sm">{{ $update['message'] }}</p>
                                            </div>
                                            @if ($update['time'])
                                                <time class="mh-co-muted shrink-0 text-xs" datetime="{{ $update['time']->toIso8601String() }}">{{ $update['time']->translatedFormat('d M Y, h:i A') }}</time>
                                            @endif
                                        </div>
                                    </li>
                                @endforeach
                            </ol>
                        </section>
                    @endif

                    <section class="mh-co-card" aria-labelledby="mh-track-items">
                        <h2 id="mh-track-items" class="mh-co-card-title">{{ __('Order items') }}</h2>
                        <ul class="mh-co-lines is-full">
                            @foreach ($page->items as $item)
                                <li data-track-item>
                                    <span class="mh-co-thumb" aria-hidden="true">
                                        @if ($item['imageUrl'])
                                            <img src="{{ $item['imageUrl'] }}" alt="" width="112" height="112" loading="lazy" decoding="async">
                                        @else
                                            <span>{{ mb_substr($item['name'], 0, 1) }}</span>
                                        @endif
                                    </span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block text-sm font-semibold">{{ $item['name'] }}</span>
                                        @if ($item['variant'])
                                            <span class="mh-co-muted block text-xs">{{ $item['variant'] }}</span>
                                        @endif
                                        <span class="mh-co-muted block text-xs">{{ $money($item['unitPrice']) }} &times; {{ $item['quantity'] }}</span>
                                    </span>
                                    <span class="shrink-0 text-sm font-semibold">{{ $money($item['lineTotal']) }}</span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                </div>

                <aside class="mh-co-summary" aria-label="{{ __('Order summary') }}">
                    <section class="mh-co-card" aria-labelledby="mh-track-summary">
                        <h2 id="mh-track-summary" class="mh-co-card-title">{{ __('Order summary') }}</h2>
                        <dl class="mh-co-rows">
                            {{-- A reseller's customer only ever sees the reseller's prices (no company breakdown). --}}
                            @if ($page->showsBreakdown)
                                <div><dt>{{ __('Subtotal') }}</dt><dd>{{ $money($page->subtotal) }}</dd></div>
                                @if ($page->discount > 0)
                                    <div><dt>{{ __('Discount') }}</dt><dd class="!text-[var(--mh-sale)]">- {{ $money($page->discount) }}</dd></div>
                                @endif
                                @if ($page->vat > 0)
                                    <div><dt>{{ $page->vatLabel }}</dt><dd>{{ $money($page->vat) }}</dd></div>
                                @endif
                                <div><dt>{{ __('Delivery charge') }}</dt><dd>{{ $money($page->shippingFee) }}</dd></div>
                                @if ($page->packagingFee > 0)
                                    <div><dt>{{ __('Packaging fee') }}</dt><dd>{{ $money($page->packagingFee) }}</dd></div>
                                @endif
                            @endif
                            <div class="is-total"><dt>{{ __('Total') }}</dt><dd>{{ $money($page->total) }}</dd></div>
                            @if ($page->showsBreakdown)
                                @if ($page->paid > 0)
                                    <div><dt>{{ __('Paid') }}</dt><dd>{{ $money($page->paid) }}</dd></div>
                                @endif
                                <div class="is-strong"><dt>{{ __('Amount due on delivery') }}</dt><dd data-track-due>{{ $money($page->due) }}</dd></div>
                            @endif
                        </dl>
                    </section>

                    @if (! $page->exceptionMessage && ! $page->isDelivered && ($page->areaLabel || $page->deliveryTime))
                        <section class="mh-co-card" aria-labelledby="mh-track-area">
                            <h2 id="mh-track-area" class="mh-co-card-title">{{ __('Delivery details') }}</h2>
                            <dl class="mh-co-dl">
                                @if ($page->areaLabel)
                                    <div><dt>{{ __('Delivery area') }}</dt><dd>{{ $page->areaLabel }}</dd></div>
                                @endif
                                @if ($page->deliveryTime)
                                    <div data-track-delivery-time><dt>{{ __('Delivery time') }}</dt><dd>{{ $page->deliveryTime }}</dd></div>
                                @endif
                            </dl>
                        </section>
                    @endif

                    <section class="mh-panel" aria-labelledby="mh-track-help">
                        <h2 id="mh-track-help" class="text-base font-semibold">{{ __('Need help with this order?') }}</h2>
                        <p class="mh-co-muted mt-2 text-sm">{{ __('Report damaged products, wrong items, or a quantity mismatch using this order ID.') }}</p>
                        <div class="mt-4 grid gap-2">
                            <a class="mh-btn mh-btn-outline" href="{{ $page->complaintUrl }}">{{ __('Submit a complaint') }}</a>
                            @if ($helplineHref)
                                <a class="mh-btn mh-btn-outline" href="{{ $helplineHref }}">{{ __('Call :phone', ['phone' => $helpline]) }}</a>
                            @endif
                            <a class="mh-btn mh-btn-primary" href="{{ $page->productsUrl }}">{{ __('Continue shopping') }}</a>
                        </div>
                    </section>
                </aside>
            </div>
        @endif
    </div>
@endsection
