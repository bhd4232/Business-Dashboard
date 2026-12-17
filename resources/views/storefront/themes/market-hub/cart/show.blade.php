@extends(\App\Support\StorefrontThemeRegistry::layoutView($setting->storefrontTheme()))

@include('storefront.cart.partials.cart-meta-events')

@section('content')
    @php
        $money = fn (float $amount) => \App\Support\MoneyFormatter::currency($amount);
        $homeUrl = \App\Support\StorefrontUrl::home($previewSlug ?? null);
        $productsUrl = \App\Support\StorefrontUrl::route('products.index', [], $previewSlug ?? null);
        $checkoutUrl = \App\Support\StorefrontUrl::route('checkout.show', [], $previewSlug ?? null);
        $itemCount = (int) $items->sum('quantity');
        // Inside a reseller's store the order goes to the reseller's store name, never the company's.
        $storeReseller = request()->attributes->get('storefront_reseller');
        $storeName = $storeReseller ? $storeReseller->resellerStoreName() : $company->name;
    @endphp

    <div class="mh-container mh-co-page" data-mh-page="cart">
        @include('storefront.themes.market-hub.partials.checkout.page-head', [
            'crumbs' => [['label' => __('Home'), 'url' => $homeUrl], ['label' => __('Cart'), 'url' => null]],
            'title' => __('Shopping cart'),
            'lead' => $items->isNotEmpty() ? trans_choice(':count item|:count items', $itemCount, ['count' => $itemCount]) : null,
            'step' => 1,
        ])

        @if ($items->isEmpty())
            <div class="mh-co-empty mt-6" data-mh-cart-empty>
                <span class="mh-co-empty-icon" aria-hidden="true">
                    <svg class="h-8 w-8" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007Z"/></svg>
                </span>
                <h2 class="mt-2 text-xl font-semibold">{{ __('Your cart is empty') }}</h2>
                <p class="mh-co-muted text-sm">{{ __('Add products from the catalog to start a storefront order.') }}</p>
                <a class="mh-btn mh-btn-primary mt-3" href="{{ $productsUrl }}">{{ __('Browse products') }}</a>
            </div>
        @else
            <div class="mh-co-layout">
                <section class="mh-panel mh-co-flat-sm min-w-0" aria-labelledby="mh-cart-items-title">
                    <div class="mb-3 flex items-center justify-between gap-3 px-1 md:mb-5">
                        <h2 id="mh-cart-items-title" class="text-lg font-semibold md:text-xl">{{ __('Items in your cart') }}</h2>
                        <a class="mh-co-link" href="{{ $productsUrl }}">{{ __('Continue shopping') }}</a>
                    </div>

                    <ul class="mh-co-cart-lines">
                        @foreach ($items as $item)
                            @php
                                $line = \App\Support\StorefrontCartLine::make($item, $company);
                                $product = $line->product;
                                $variant = $line->variant;
                                $unit = $product->unit ?: __('pcs');
                                $updateUrl = \App\Support\StorefrontUrl::route('cart.update', [$product->slug], $previewSlug ?? null);
                                $removeUrl = \App\Support\StorefrontUrl::route('cart.remove', [$product->slug], $previewSlug ?? null);
                                $productUrl = \App\Support\StorefrontUrl::route('products.show', [$product->slug], $previewSlug ?? null);
                                // The struck-through regular price only for a base product sold below it (as on the product card).
                                $regularPrice = (float) ($product->price ?? 0);
                                $onSale = ! $variant && $regularPrice > 0 && $line->unitPrice < $regularPrice;
                                $stockState = match (true) {
                                    $line->isPreorder && $line->stock < 1 => ['class' => 'is-preorder', 'label' => __('Available for pre-order')],
                                    $line->isPreorder => ['class' => 'is-preorder', 'label' => __(':linestock in stock; additional quantity available for pre-order', ['linestock' => $line->stock])],
                                    $line->stock <= 5 => ['class' => 'is-low', 'label' => __('Only :count left', ['count' => $line->stock])],
                                    default => ['class' => 'is-in', 'label' => __('In stock')],
                                };
                                $inputId = 'quantity-'.$product->id.'-'.($variant?->getKey() ?? 0);
                            @endphp
                            <li class="mh-co-cart-line" data-cart-line>
                                <a href="{{ $productUrl }}" class="mh-co-cart-thumb" tabindex="-1" aria-hidden="true">
                                    @if ($line->imageUrl)
                                        <img src="{{ $line->imageUrl }}" alt="" width="224" height="224" loading="lazy" decoding="async">
                                    @else
                                        <span>{{ mb_substr($product->name, 0, 1) }}</span>
                                    @endif
                                </a>

                                <div class="min-w-0">
                                    @if ($product->category)
                                        <p class="mh-co-cart-category">{{ $product->category->name }}</p>
                                    @endif
                                    <a href="{{ $productUrl }}" class="mh-co-cart-name">{{ $product->name }}</a>
                                    @if ($variant)
                                        <p class="mh-co-muted mt-0.5 text-xs font-medium">{{ $variant->label() }}</p>
                                    @endif
                                    <div class="mh-price mt-1.5">
                                        <span class="mh-price-now !text-base {{ $onSale ? 'is-sale' : '' }}">{{ __(':price each', ['price' => $money($line->unitPrice)]) }}</span>
                                        @if ($onSale)
                                            <span class="mh-price-old">{{ $money($regularPrice) }}</span>
                                        @endif
                                    </div>
                                    <p class="mt-2 flex flex-wrap items-center gap-x-2 gap-y-1">
                                        <span class="mh-co-stock {{ $stockState['class'] }}">{{ $stockState['label'] }}</span>
                                        @if ($product->effectiveMoq() > 1)
                                            <span class="mh-co-muted text-xs font-medium">{{ __('Minimum order: :product :unit', ['product' => $product->effectiveMoq(), 'unit' => $unit]) }}</span>
                                        @endif
                                    </p>
                                    @if ($line->nextTier)
                                        <p class="mh-co-tier">{{ __('Add :count more to pay :price each', ['count' => $line->nextTier['add_qty'], 'price' => $money($line->nextTier['price'])]) }}</p>
                                    @endif
                                </div>

                                <div class="mh-co-cart-actions">
                                    <p class="mh-co-cart-total md:order-first" data-cart-line-total>{{ $money($line->lineTotal) }}</p>
                                    <div class="mh-co-cart-forms">
                                        <form method="POST" action="{{ $updateUrl }}" class="flex items-center gap-2" data-cart-line-form>
                                            @csrf
                                            @method('PATCH')
                                            @if ($variant)
                                                <input type="hidden" name="variant" value="{{ $variant->getKey() }}">
                                            @endif
                                            <div class="mh-co-qty" data-qty-stepper>
                                                <button type="button" data-qty-decrement aria-label="{{ __('Decrease quantity') }}">&minus;</button>
                                                <label class="sr-only" for="{{ $inputId }}">{{ __('Quantity') }}</label>
                                                <input id="{{ $inputId }}" data-qty-input type="number" name="quantity" min="{{ $line->minQuantity }}" max="{{ $line->maxQuantity }}" value="{{ $item['quantity'] }}" autocomplete="off">
                                                <button type="button" data-qty-increment aria-label="{{ __('Increase quantity') }}">+</button>
                                            </div>
                                            <button class="mh-btn mh-btn-outline mh-co-small-btn" type="submit" data-pending-label="{{ __('Updating…') }}">{{ __('Update') }}</button>
                                        </form>
                                        <form method="POST" action="{{ $removeUrl }}" data-cart-line-form data-confirm="{{ __('Remove :product from your cart?', ['product' => $product->name]) }}">
                                            @csrf
                                            @method('DELETE')
                                            @if ($variant)
                                                <input type="hidden" name="variant" value="{{ $variant->getKey() }}">
                                            @endif
                                            <button class="mh-co-remove" type="submit" data-pending-label="…" aria-label="{{ __('Remove :product', ['product' => $product->name]) }}" title="{{ __('Remove') }}">
                                                <svg class="h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="m14.74 9-.346 9m-4.788 0L9.26 9m9.968-3.21c.342.052.682.107 1.022.166m-1.022-.165L18.16 19.673a2.25 2.25 0 0 1-2.244 2.077H8.084a2.25 2.25 0 0 1-2.244-2.077L4.772 5.79m14.456 0a48.108 48.108 0 0 0-3.478-.397m-12 .562c.34-.059.68-.114 1.022-.165m0 0a48.11 48.11 0 0 1 3.478-.397m7.5 0v-.916c0-1.18-.91-2.164-2.09-2.201a51.964 51.964 0 0 0-3.32 0c-1.18.037-2.09 1.022-2.09 2.201v.916m7.5 0a48.667 48.667 0 0 0-7.5 0"/></svg>
                                            </button>
                                        </form>
                                    </div>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </section>

                <aside class="mh-co-summary" aria-labelledby="mh-cart-summary-title" data-mh-order-summary>
                    <div class="mh-co-card">
                        <h2 id="mh-cart-summary-title" class="mh-co-card-title">{{ __('Order summary') }}</h2>
                        <dl class="mh-co-rows">
                            <div><dt>{{ __('Items') }}</dt><dd>{{ $itemCount }}</dd></div>
                            <div><dt>{{ __('Subtotal') }}</dt><dd data-cart-subtotal>{{ $money((float) $subtotal) }}</dd></div>
                            <div><dt>{{ __('Delivery') }}</dt><dd class="mh-co-muted">{{ __('Calculated at checkout') }}</dd></div>
                            <div class="is-total"><dt>{{ __('Total') }}</dt><dd>{{ $money((float) $subtotal) }}</dd></div>
                        </dl>
                        @if ($setting->vatActive())
                            <p class="mh-co-muted mt-3 text-xs" data-cart-vat-note>
                                {{ $setting->vatInclusive() ? __('Prices include :vat', ['vat' => $setting->vatDisplayLabel()]) : __(':vat is added at checkout', ['vat' => $setting->vatDisplayLabel()]) }}
                            </p>
                        @endif
                        <a class="mh-btn mh-btn-primary mh-co-submit mt-5" href="{{ $checkoutUrl }}" data-mh-checkout-link>
                            {{ __('Continue to checkout') }}
                            <svg class="h-4 w-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M13.5 4.5 21 12m0 0-7.5 7.5M21 12H3"/></svg>
                        </a>
                        <a class="mh-btn mh-btn-outline mt-3 w-full" href="{{ $productsUrl }}">{{ __('Continue shopping') }}</a>
                    </div>
                    <p class="mh-co-note text-xs">{{ __('Review selected products before checkout. Your order will be submitted to :name for review and confirmation.', ['name' => $storeName]) }}</p>
                </aside>
            </div>

            {{-- Phone: the total and the checkout button stay above the bottom navigation. --}}
            <div class="mh-co-sticky-bar" data-mobile-checkout-bar>
                <div class="min-w-0">
                    <span class="mh-co-muted block text-[11px]">{{ __('Subtotal') }}</span>
                    <span class="block truncate text-base font-bold">{{ $money((float) $subtotal) }}</span>
                </div>
                <a class="mh-btn mh-btn-primary flex-1" href="{{ $checkoutUrl }}">{{ __('Continue to checkout') }}</a>
            </div>
            <div class="mh-co-sticky-spacer" aria-hidden="true"></div>
        @endif
    </div>

    @include('storefront.cart.partials.cart-script')
@endsection
