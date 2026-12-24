@extends(\App\Support\StorefrontThemeRegistry::layoutView($setting->storefrontTheme()))

@include('storefront.checkout.partials.checkout-meta-events')

@section('content')
    @php
        $page = \App\Support\StorefrontCheckoutPage::make(
            $setting,
            $paymentMethods,
            (float) ($advanceDue ?? 0),
            (bool) ($onlinePaymentAvailable ?? false),
            $insideQuote,
            $outsideQuote,
            $previewSlug ?? null,
            old('payment_method'),
        );
        // $paymentMethods is the dashboard-managed, company-scoped list from
        // CheckoutController::activePaymentMethods() — any number of manual
        // (send-money/bank-transfer) channels, plus at most one cod row and
        // one online_gateway row.
        $hasPaymentPath = $page->hasPaymentPath;
        $manualPaymentMethods = $page->manualPaymentMethods;
        $onlineGatewayMethod = $page->onlineGatewayMethod;
        $defaultPaymentMethod = $page->defaultPaymentMethod;
        $checkoutBlocked = $page->blocked;
        $checkoutBlockDescription = $page->blockDescription;
        $actualWeight = $page->actualWeight;
        $billedWeight = $page->billedWeight;
        $loggedInCustomer = $page->customer;

        $money = fn (float $amount) => \App\Support\MoneyFormatter::currency($amount);
        $homeUrl = \App\Support\StorefrontUrl::home($previewSlug ?? null);
        $cartUrl = \App\Support\StorefrontUrl::route('cart.show', [], $previewSlug ?? null);
        $advanceDue = (float) ($advanceDue ?? 0);
        $onlinePaymentAvailable = (bool) ($onlinePaymentAvailable ?? false);
        $vatAmount = (float) ($vatAmount ?? 0);
        $vatIncluded = (float) ($vatIncluded ?? 0);
        // $advanceApplies is false in a reseller's store that leaves the mandatory advance out
        // (StorefrontCheckoutService::advanceApplies()): then no advance notice is drawn.
        $advanceApplies = (bool) ($advanceApplies ?? true);
        $advanceEnabled = $advanceApplies && (bool) ($setting->new_customer_delivery_advance_enabled ?? true);
        $storeReseller = request()->attributes->get('storefront_reseller');
        $storeName = $storeReseller ? $storeReseller->resellerStoreName() : $company->name;
        $itemCount = (int) collect($items)->sum('quantity');
    @endphp

    <script>
        // Same figure as MoneyFormatter::currency(): symbol, grouped thousands, no needless decimals.
        window.mhCoMoney = function (amount) {
            return {{ Illuminate\Support\Js::from(\App\Support\MoneyFormatter::symbol('BDT')) }} + ' ' + Number(amount).toLocaleString('en-US', { maximumFractionDigits: 2 });
        };
    </script>

    <div class="mh-container mh-co-page" data-mh-page="checkout" x-data="@include('storefront.checkout.partials.checkout-alpine-state')">
        @include('storefront.themes.market-hub.partials.checkout.page-head', [
            'crumbs' => [['label' => __('Home'), 'url' => $homeUrl], ['label' => __('Cart'), 'url' => $cartUrl], ['label' => __('Checkout'), 'url' => null]],
            'title' => __('Checkout'),
            'lead' => __('Your order is sent to :store for review and confirmation.', ['store' => $storeName]),
            'step' => 2,
        ])

        <div class="mh-co-layout">
            <form id="checkout-form" class="mh-panel mh-co-flat-sm mh-co-stack" method="POST" action="{{ \App\Support\StorefrontUrl::route('checkout.store', [], $previewSlug ?? null) }}" @if ($errors->any()) aria-describedby="checkout-errors" @endif>
                @csrf
                @if (($couponAvailable ?? false) && filled($couponCode ?? null) && ($couponDiscount ?? 0) > 0)
                    <input type="hidden" name="coupon_code" value="{{ $couponCode }}">
                @endif

                @if ($errors->any())
                    <div id="checkout-errors" class="mh-co-note is-danger" role="alert" tabindex="-1" data-checkout-errors>
                        <p class="font-semibold">{{ __('Please review the highlighted checkout details.') }}</p>
                        <ul class="mt-2 list-disc space-y-1 ps-5">
                            @foreach ($errors->all() as $message)
                                <li>{{ $message }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <section class="mh-co-card" aria-labelledby="mh-checkout-contact">
                    <h2 id="mh-checkout-contact" class="mh-co-card-title"><span class="mh-co-step-num" aria-hidden="true">1</span>{{ __('Contact details') }}</h2>
                    <div class="mt-5 grid gap-4 sm:grid-cols-2">
                        <label class="mh-co-field">
                            <span class="mh-co-label">{{ __('Full name') }}</span>
                            <input id="checkout-name" class="mh-co-input" name="name" autocomplete="name" value="{{ old('name', $loggedInCustomer->name ?? '') }}" required @error('name') aria-invalid="true" aria-describedby="checkout-name-error" @enderror>
                            @error('name') <span id="checkout-name-error" class="mh-co-field-error">{{ $message }}</span> @enderror
                        </label>
                        <label class="mh-co-field">
                            <span class="mh-co-label">{{ __('Phone number') }}</span>
                            <input id="checkout-phone" class="mh-co-input" type="tel" inputmode="tel" name="phone" autocomplete="tel" value="{{ old('phone', $loggedInCustomer->phone ?? '') }}" required @error('phone') aria-invalid="true" aria-describedby="checkout-phone-error" @enderror>
                            @error('phone') <span id="checkout-phone-error" class="mh-co-field-error">{{ $message }}</span> @enderror
                        </label>
                        <label class="mh-co-field sm:col-span-2">
                            <span class="mh-co-label">{{ __('Email address') }} <span class="mh-co-optional">{{ __('(optional)') }}</span></span>
                            <input id="checkout-email" class="mh-co-input" type="email" name="email" autocomplete="email" spellcheck="false" value="{{ old('email', $loggedInCustomer->email ?? '') }}" @error('email') aria-invalid="true" aria-describedby="checkout-email-error" @enderror>
                            @error('email') <span id="checkout-email-error" class="mh-co-field-error">{{ $message }}</span> @enderror
                        </label>
                    </div>
                </section>

                <section class="mh-co-card" aria-labelledby="mh-checkout-address">
                    <h2 id="mh-checkout-address" class="mh-co-card-title"><span class="mh-co-step-num" aria-hidden="true">2</span>{{ __('Delivery address') }}</h2>
                    <label class="mh-co-field mt-5">
                        <span class="sr-only">{{ __('Delivery address') }}</span>
                        <textarea id="checkout-address" class="mh-co-input" rows="3" name="address" autocomplete="street-address" required x-model.debounce.300ms="address" @error('address') aria-invalid="true" aria-describedby="checkout-address-error" @enderror>{{ old('address', $loggedInCustomer->address ?? '') }}</textarea>
                        @error('address') <span id="checkout-address-error" class="mh-co-field-error">{{ $message }}</span> @enderror
                    </label>
                    <p class="mh-co-hint" aria-live="polite">
                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-[var(--storefront-brand)]" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21s6-4.35 6-11a6 6 0 1 0-12 0c0 6.65 6 11 6 11Z"/><circle cx="12" cy="10" r="2"/></svg>
                        <span x-show="area === null">{{ __('Enter the full address to calculate delivery automatically.') }}</span>
                        <span x-show="area !== null" x-cloak>{{ __('Detected delivery area:') }} <strong class="text-[var(--mh-ink)]" x-text="area === 'inside' ? {{ Illuminate\Support\Js::from(__('Inside Dhaka')) }} : {{ Illuminate\Support\Js::from(__('Outside Dhaka')) }}"></strong></span>
                    </p>

                    @if ($advanceEnabled)
                        <div class="mh-co-note is-brand mt-4" role="note" data-mh-advance-note>
                            <div class="flex gap-3">
                                <svg class="mt-0.5 h-5 w-5 shrink-0 text-[var(--storefront-brand)]" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m9-.75a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 3.75h.008v.008H12v-.008Z"/></svg>
                                <div>
                                    <h3 class="font-semibold">{{ __('New customer delivery advance') }}</h3>
                                    <p class="mt-1 whitespace-pre-line">{{ $setting->customerAdvanceMessage() }}</p>
                                    @if ($onlinePaymentAvailable)
                                        <p class="mt-2 text-xs font-medium">{{ __('If this phone number is not in our customer list, the secure payment page will collect only the calculated delivery charge before the order is created.') }}</p>
                                    @else
                                        <p class="mh-co-danger-text mt-2 text-xs font-medium">{{ __('Online delivery-charge payment is temporarily unavailable. Existing customers can still use the payment methods below.') }}</p>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endif

                    @if ($advanceApplies && ($setting->risk_payment_enabled ?? false))
                        <div class="mh-co-note mt-4" role="note">
                            <h3 class="font-semibold">{{ __('Verified advance eligibility') }}</h3>
                            <p class="mt-1">{{ $setting->riskPaymentCustomerMessage() }}</p>
                        </div>
                    @endif
                </section>

                <fieldset
                    id="checkout-payment-method"
                    class="mh-co-card"
                    @if ($errors->has('payment_method') || $errors->has('payment'))
                        aria-invalid="true"
                        aria-describedby="checkout-payment-errors"
                    @endif
                >
                    <legend class="sr-only">{{ __('Payment method') }}</legend>
                    <h2 class="mh-co-card-title" aria-hidden="true"><span class="mh-co-step-num">3</span>{{ __('Payment method') }}</h2>
                    <div class="mh-co-pay-list mt-5">
                        @foreach ($paymentMethods as $paymentMethod)
                            @php $paymentMethodValue = $paymentMethod->paymentValue(); @endphp
                            <label class="mh-co-pay" :class="{ 'is-selected': method === {{ Illuminate\Support\Js::from($paymentMethodValue) }} }">
                                <input id="payment-method-{{ $paymentMethod->getKey() }}" type="radio" name="payment_method" value="{{ $paymentMethodValue }}" x-model="method" required @checked($defaultPaymentMethod === $paymentMethodValue)>
                                <span>{{ $paymentMethod->name }}</span>
                            </label>
                        @endforeach

                        @if ($manualPaymentMethods->isNotEmpty())
                            <div x-show="method.startsWith('manual:')" x-cloak class="mh-co-note">
                                @foreach ($manualPaymentMethods as $manualMethod)
                                    <div id="manual-payment-instructions-{{ $manualMethod->getKey() }}" x-show="method === {{ Illuminate\Support\Js::from($manualMethod->paymentValue()) }}">
                                        @if ($manualMethod->account_number)
                                            <p>{{ __('Send Money to') }} <span class="font-semibold">{{ $manualMethod->account_number }}</span></p>
                                        @endif
                                        @if ($manualMethod->instructions)
                                            <p class="mh-co-muted mt-1 text-xs">{{ $manualMethod->instructions }}</p>
                                        @endif
                                    </div>
                                @endforeach
                                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                                    <label class="mh-co-field">
                                        <span class="mh-co-label">{{ __('Your sender number') }}</span>
                                        <input id="checkout-sender-number" class="mh-co-input" type="tel" inputmode="tel" name="sender_number" autocomplete="tel" value="{{ old('sender_number') }}" x-bind:required="method.startsWith('manual:')" @error('sender_number') aria-invalid="true" aria-describedby="checkout-sender-number-error" @enderror>
                                        @error('sender_number') <span id="checkout-sender-number-error" class="mh-co-field-error">{{ $message }}</span> @enderror
                                    </label>
                                    <label class="mh-co-field">
                                        <span class="mh-co-label">{{ __('Transaction ID') }}</span>
                                        <input id="checkout-transaction-id" class="mh-co-input" name="trx_id" autocomplete="off" spellcheck="false" value="{{ old('trx_id') }}" x-bind:required="method.startsWith('manual:')" @error('trx_id') aria-invalid="true" aria-describedby="checkout-transaction-id-error" @enderror>
                                        @error('trx_id') <span id="checkout-transaction-id-error" class="mh-co-field-error">{{ $message }}</span> @enderror
                                    </label>
                                </div>
                            </div>
                        @endif

                        @if ($onlineGatewayMethod)
                            <div id="online-gateway-payment-instructions" x-show="method === {{ Illuminate\Support\Js::from($onlineGatewayMethod->paymentValue()) }}" x-cloak class="mh-co-note">
                                <p>{{ __("You'll be redirected to a secure payment page to pay the full order amount online.") }}</p>
                                @if ($onlineGatewayMethod->instructions)
                                    <p class="mh-co-muted mt-1 text-xs">{{ $onlineGatewayMethod->instructions }}</p>
                                @endif
                            </div>
                        @endif
                    </div>

                    @unless ($hasPaymentPath)
                        <p id="checkout-payment-unavailable" class="mh-co-note is-danger mt-3 font-medium" role="alert">
                            {{ __('No payment method is available right now. Please contact the store before placing this order.') }}
                        </p>
                    @endunless
                    @if ($errors->has('payment_method') || $errors->has('payment'))
                        <div id="checkout-payment-errors" class="mh-co-danger-text mt-3 space-y-1 text-sm font-medium" role="alert">
                            @error('payment_method') <p>{{ $message }}</p> @enderror
                            @error('payment') <p>{{ $message }}</p> @enderror
                        </div>
                    @endif
                </fieldset>

                <section class="mh-co-card" aria-labelledby="mh-checkout-note">
                    <h2 id="mh-checkout-note" class="mh-co-card-title"><span class="mh-co-step-num" aria-hidden="true">4</span><span>{{ __('Order note') }} <span class="mh-co-optional">{{ __('(optional)') }}</span></span></h2>
                    <label class="mh-co-field mt-5">
                        <span class="sr-only">{{ __('Order note') }}</span>
                        <textarea id="checkout-note" class="mh-co-input" rows="2" name="note" autocomplete="off" @error('note') aria-invalid="true" aria-describedby="checkout-note-error" @enderror>{{ old('note') }}</textarea>
                        @error('note') <span id="checkout-note-error" class="mh-co-field-error">{{ $message }}</span> @enderror
                    </label>
                </section>
            </form>

            <aside class="mh-co-summary" aria-labelledby="mh-checkout-summary" data-mh-order-summary>
                <div class="mh-co-card">
                    <div class="mh-co-summary-head">
                        <h2 id="mh-checkout-summary" class="mh-co-card-title">{{ __('Order summary') }}</h2>
                        <a class="mh-co-link" href="{{ $cartUrl }}">{{ __('Edit cart') }}</a>
                    </div>

                    <ul class="mh-co-lines" aria-label="{{ trans_choice(':count item|:count items', $itemCount, ['count' => $itemCount]) }}">
                        @foreach ($items as $item)
                            @php $line = \App\Support\StorefrontCartLine::make($item, $company); @endphp
                            <li>
                                <span class="mh-co-thumb" aria-hidden="true">
                                    @if ($line->imageUrl)
                                        <img src="{{ $line->imageUrl }}" alt="" width="112" height="112" loading="lazy" decoding="async">
                                    @else
                                        <span>{{ mb_substr($line->product->name, 0, 1) }}</span>
                                    @endif
                                    <span class="mh-co-thumb-qty">{{ $line->quantity }}</span>
                                </span>
                                <span class="min-w-0 flex-1">
                                    <span class="block truncate text-sm font-semibold">{{ $line->product->name }}</span>
                                    @if ($line->variant)
                                        <span class="mh-co-muted block truncate text-xs">{{ $line->variant->label() }}</span>
                                    @endif
                                    <span class="mh-co-muted block text-xs">{{ $money($line->unitPrice) }} &times; {{ $line->quantity }}</span>
                                </span>
                                <span class="shrink-0 text-sm font-semibold">{{ $money($line->lineTotal) }}</span>
                            </li>
                        @endforeach
                    </ul>

                    <dl class="mh-co-rows">
                        <div><dt>{{ __('Subtotal') }}</dt><dd>{{ $money((float) $subtotal) }}</dd></div>
                        @if ($vatAmount > 0)
                            <div data-checkout-vat><dt>{{ $setting->vatDisplayLabel() }}</dt><dd>{{ $money($vatAmount) }}</dd></div>
                        @elseif ($vatIncluded > 0)
                            <div class="is-small" data-checkout-vat-included><dt>{{ __('Includes :vat', ['vat' => $setting->vatDisplayLabel()]) }}</dt><dd>{{ $money($vatIncluded) }}</dd></div>
                        @endif
                        <div class="is-small"><dt>{{ __('Parcel weight') }}</dt><dd>{{ __(':actualweight kg (charged as :billedweight kg)', ['actualweight' => number_format($actualWeight, 3), 'billedweight' => $billedWeight]) }}</dd></div>
                        <div><dt>{{ __('Delivery charge') }}</dt><dd x-text="area === null ? {{ Illuminate\Support\Js::from(__('Enter address')) }} : mhCoMoney(deliveryCharge)" aria-live="polite">{{ __('Enter address') }}</dd></div>
                        <div class="is-small" x-show="deliveryTime" x-cloak data-checkout-delivery-time><dt>{{ __('Delivery time') }}</dt><dd x-text="deliveryTime" aria-live="polite"></dd></div>
                        @if (($couponDiscount ?? 0) > 0)
                            <div data-checkout-coupon><dt>{{ __('Coupon :code', ['code' => $couponCode]) }}</dt><dd>- {{ $money((float) $couponDiscount) }}</dd></div>
                        @endif
                        <div class="is-total"><dt>{{ __('Total') }}</dt><dd x-text="mhCoMoney(total)" aria-live="polite">{{ $money((float) $subtotal + $vatAmount) }}</dd></div>
                    </dl>

                    @if ($couponAvailable ?? false)
                        <form class="mt-4" method="GET" action="">
                            <label class="mh-co-field">
                                <span>{{ __('Coupon code') }} <span class="mh-co-optional">{{ __('(optional)') }}</span></span>
                                <input id="checkout-coupon-code" class="mh-co-input" name="coupon_code" autocomplete="off" value="{{ $couponCode ?? '' }}">
                            </label>
                            @if ($couponError ?? null)
                                <span class="mh-co-field-error">{{ $couponError }}</span>
                            @endif
                            @error('coupon_code') <span class="mh-co-field-error">{{ $message }}</span> @enderror
                            <button class="mh-co-link mt-2" type="submit">{{ __('Apply coupon') }}</button>
                        </form>
                    @endif

                    @if ($advanceDue > 0)
                        <div class="mh-co-note is-brand mt-4" data-mh-advance-due>
                            <div class="flex justify-between gap-3 font-semibold">
                                <span>{{ __('Advance payable online now') }}</span>
                                <span>{{ $money($advanceDue) }}</span>
                            </div>
                            @if ($onlinePaymentAvailable)
                                <p class="mh-co-muted mt-1 text-xs">{{ __('Your cart includes pre-order items. The order will be created only after the secure payment verifies this advance.') }}</p>
                            @else
                                <p id="checkout-preorder-payment-unavailable" class="mh-co-danger-text mt-2 text-xs font-medium" role="alert">{{ __('Online payment is currently unavailable. Please contact the store to complete this pre-order.') }}</p>
                            @endif
                        </div>
                    @endif

                    @if ($advanceEnabled)
                        <p class="mh-co-note mt-4 text-xs">
                            <span class="font-semibold">{{ __('Weight-based rate:') }}</span>
                            {{ __('first 1 kg :inside inside Dhaka / :outside outside Dhaka, then :extra per additional started kg.', [
                                'inside' => $money((float) $setting->delivery_first_kg_inside),
                                'outside' => $money((float) $setting->delivery_first_kg_outside),
                                'extra' => $money((float) $setting->delivery_additional_per_kg),
                            ]) }}
                        </p>
                    @endif

                    <button
                        class="mh-btn mh-btn-primary mh-co-submit mt-5"
                        type="submit"
                        form="checkout-form"
                        data-checkout-submit
                        data-pending-label="{{ __('Processing…') }}"
                        @disabled($checkoutBlocked)
                        @if ($checkoutBlocked) aria-disabled="true" aria-describedby="{{ $checkoutBlockDescription }}" @endif
                    >{{ __('Place order / continue to payment') }}</button>
                </div>
            </aside>
        </div>

        {{-- Phone: the live total and the order button stay above the bottom navigation. --}}
        <div class="mh-co-sticky-bar" data-mobile-checkout-bar>
            <div class="min-w-0">
                <span class="mh-co-muted block text-[11px]">{{ __('Total') }}</span>
                <span class="block truncate text-base font-bold" x-text="mhCoMoney(total)">{{ $money((float) $subtotal + $vatAmount) }}</span>
            </div>
            <button
                class="mh-btn mh-btn-primary flex-1"
                type="submit"
                form="checkout-form"
                data-checkout-submit
                data-pending-label="{{ __('Processing…') }}"
                @disabled($checkoutBlocked)
                @if ($checkoutBlocked) aria-disabled="true" aria-describedby="{{ $checkoutBlockDescription }}" @endif
            >{{ __('Place order') }}</button>
        </div>
        <div class="mh-co-sticky-spacer" aria-hidden="true"></div>
    </div>

    @include('storefront.checkout.partials.checkout-script')
@endsection
