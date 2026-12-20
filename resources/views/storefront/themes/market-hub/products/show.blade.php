{{--
    Market Hub product page (docs/storefront-redesign PLAN.md P2). The default storefront/products/show in the
    Market Hub look: gallery left, buy box right, description / shipping tabs, related products rail.
    Same behaviour as the default page: product-meta-events, the purchase form #product-purchase-form
    (cart.add, "quantity" or "quantities[variant]", "buy_now"), the variant rows, MOQ / tier pricing, pre-order
    note, delivery times and VAT note, WhatsApp link, the phone purchase bar and product-page-script (thumbnails,
    double-submit guard, variant counter). The gallery has no hover zoom (no data-zoom-frame).
    Ratings are drawn only from approved reviews the controller loaded (reviews_avg_rating / reviews_count).
--}}
@extends(\App\Support\StorefrontThemeRegistry::layoutView($setting->storefrontTheme()))

@include('storefront.products.partials.product-meta-events')

@section('content')
    @php
        use Filament\Forms\Components\RichEditor\RichContentRenderer;

        $previewSlug = $previewSlug ?? null;
        $isHtmlDescription = str_contains((string) $product->description, '<');
        $homeUrl = \App\Support\StorefrontUrl::home($previewSlug);
        $productsUrl = \App\Support\StorefrontUrl::route('products.index', [], $previewSlug);
        $categoryUrl = $product->category
            ? \App\Support\StorefrontUrl::route('categories.show', [$product->category->slug], $previewSlug)
            : null;

        $productPage = \App\Support\StorefrontProductPage::make($product, $company);
        $galleryImages = $productPage->galleryImages;
        $productVideoUrl = $productPage->videoUrl;
        $isVariableProduct = $productPage->isVariableProduct;
        $variantData = $productPage->variantData;
        $inStock = $productPage->inStock;
        $isPreorder = $productPage->isPreorder;
        $orderable = $productPage->orderable;
        $moq = $productPage->moq;
        $maxOrderQuantity = $productPage->maxOrderQuantity;
        $minOrderQuantity = $productPage->minOrderQuantity;
        $tiers = $productPage->tiers;
        $unit = $product->unit ?: __('pcs');
        $money = fn ($amount) => \App\Support\MoneyFormatter::currency((float) $amount);

        $addLabel = $inStock ? __('Add to cart') : ($isPreorder ? __('Pre-order now') : __('Out of stock'));
        $addLabelShort = $inStock ? __('Add to cart') : ($isPreorder ? __('Pre-order') : __('Out of stock'));
        $buyLabel = $isPreorder && ! $inStock ? __('Pre-order now') : __('Buy now');
        $stockSignal = match (true) {
            $isVariableProduct && $inStock => ['class' => 'is-in', 'label' => __('In stock')],
            $inStock && $product->stock <= 5 => ['class' => 'is-low', 'label' => __('Only :count left', ['count' => (int) $product->stock])],
            $inStock => ['class' => 'is-in', 'label' => __('In stock')],
            $isPreorder => ['class' => 'is-preorder', 'label' => __('Pre-order')],
            default => ['class' => 'is-out', 'label' => __('Out of stock')],
        };

        $ratingAverage = $product->getAttribute('reviews_avg_rating');
        $ratingCount = (int) $product->getAttribute('reviews_count');
        $showRating = $ratingAverage !== null && $ratingCount > 0;

        $whatsappDigits = preg_replace('/\D+/', '', (string) $setting->whatsapp_number);
        $whatsappUrl = $whatsappDigits !== ''
            ? 'https://wa.me/'.$whatsappDigits.'?text='.rawurlencode(__('I am interested in :product', ['product' => $product->name]))
            : null;

        $deliveryTimeInside = $setting->deliveryTimeFor('inside');
        $deliveryTimeOutside = $setting->deliveryTimeFor('outside');
        $trustItems = $setting->marketplace_trust_strip_enabled ? $setting->marketplaceTrustItems() : [];
    @endphp

    <div class="mh-container mt-5 lg:mt-8">
        <nav class="mh-breadcrumb" aria-label="{{ __('Breadcrumb') }}">
            <ol>
                <li><a href="{{ $homeUrl }}">{{ __('Home') }}</a></li>
                <li><a href="{{ $productsUrl }}">{{ __('Shop all') }}</a></li>
                @if ($categoryUrl)
                    <li><a href="{{ $categoryUrl }}">{{ $product->category->name }}</a></li>
                @endif
                <li aria-current="page"><span class="line-clamp-1">{{ $product->name }}</span></li>
            </ol>
        </nav>
    </div>

    <section class="mh-container mh-pdp" data-product-page data-mh-product-page data-mh-viewed="{{ $product->getKey() }}">
        {{-- Gallery --}}
        <div class="mh-pdp-gallery">
            @if ($galleryImages->isNotEmpty())
                <div class="mh-gallery-main">
                    <img data-main-image src="{{ $galleryImages->first() }}" alt="{{ $product->name }}" width="960" height="960" fetchpriority="high">
                    @if ($productPage->discountPercent > 0)
                        <span class="mh-badge mh-badge-sale mh-gallery-badge">{{ __(':percent% off', ['percent' => $productPage->discountPercent]) }}</span>
                    @endif
                </div>
                <div data-thumbnails data-thumb-class="mh-thumb" class="mh-thumbs {{ $galleryImages->count() < 2 && ! $productPage->variantsHaveImages() ? 'hidden' : '' }}">
                    @foreach ($galleryImages as $galleryImage)
                        <button type="button" data-thumb data-src="{{ $galleryImage }}" class="mh-thumb" aria-label="{{ __('Show photo :number', ['number' => $loop->iteration]) }}">
                            <img src="{{ $galleryImage }}" alt="" width="160" height="160" loading="lazy" decoding="async">
                        </button>
                    @endforeach
                </div>
            @else
                <div class="mh-gallery-main is-empty" aria-hidden="true">{{ mb_substr($product->name, 0, 1) }}</div>
            @endif

            @if ($productVideoUrl)
                <div class="mt-4" data-product-video>
                    <video
                        class="mh-gallery-video"
                        src="{{ $productVideoUrl }}"
                        @if ($galleryImages->isNotEmpty()) poster="{{ $galleryImages->first() }}" @endif
                        controls
                        playsinline
                        preload="metadata"
                        aria-label="{{ __(':product video', ['product' => $product->name]) }}"
                    ></video>
                </div>
            @endif
        </div>

        {{-- Buy box --}}
        <div class="mh-pdp-info">
            @if ($product->category)
                <a class="mh-eyebrow mh-eyebrow-link" href="{{ $categoryUrl }}">{{ $product->category->name }}</a>
            @endif
            <h1 class="mh-pdp-title">{{ $product->name }}</h1>

            <div class="mh-pdp-meta">
                @if ($showRating)
                    <span class="inline-flex items-center gap-1.5" data-mh-rating>
                        <span class="mh-stars" role="img" aria-label="{{ __('Rated :rating out of 5', ['rating' => number_format((float) $ratingAverage, 1)]) }}">
                            @for ($star = 1; $star <= 5; $star++)
                                <svg class="{{ $star <= (int) round((float) $ratingAverage) ? '' : 'is-empty' }}" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor"><path d="M9.05 2.93c.3-.92 1.6-.92 1.9 0l1.26 3.88a1 1 0 0 0 .95.69h4.08c.97 0 1.37 1.24.59 1.81l-3.3 2.4a1 1 0 0 0-.36 1.12l1.26 3.88c.3.92-.75 1.69-1.54 1.12l-3.3-2.4a1 1 0 0 0-1.18 0l-3.3 2.4c-.78.57-1.83-.2-1.53-1.12l1.26-3.88a1 1 0 0 0-.36-1.12l-3.3-2.4c-.78-.57-.38-1.81.59-1.81h4.08a1 1 0 0 0 .95-.69l1.26-3.88Z"/></svg>
                            @endfor
                        </span>
                        <span class="font-semibold">{{ number_format((float) $ratingAverage, 1) }}</span>
                        <span class="mh-muted">{{ trans_choice(':count review|:count reviews', $ratingCount, ['count' => $ratingCount]) }}</span>
                    </span>
                    <span class="mh-meta-sep" aria-hidden="true"></span>
                @endif
                <span class="mh-stock-signal {{ $stockSignal['class'] }}">{{ $stockSignal['label'] }}</span>
            </div>

            <div class="mh-pdp-pricebox">
                <div class="mh-price">
                    <span data-price class="mh-pdp-price {{ $productPage->discountPercent > 0 ? 'is-sale' : '' }}">{{ $money($productPage->sellingPrice) }}</span>
                    @if ($productPage->discountPercent > 0)
                        <span class="mh-price-old mh-pdp-price-old">{{ $money($productPage->comparePrice) }}</span>
                        <span class="mh-badge mh-badge-sale">{{ __('Save :amount', ['amount' => $money($productPage->comparePrice - $productPage->sellingPrice)]) }}</span>
                    @endif
                </div>
                @if ($setting->vatActive())
                    <p class="mh-pdp-note" data-product-vat-note>
                        {{ $setting->vatInclusive() ? __('Price includes :vat', ['vat' => $setting->vatDisplayLabel()]) : __('Price excludes :vat', ['vat' => $setting->vatDisplayLabel()]) }}
                    </p>
                @endif

                @if ($tiers !== [] && ! $isVariableProduct)
                    <p class="mh-tier-title" id="mh-tier-title">{{ __('Wholesale pricing') }}</p>
                    <div class="mh-tier-box">
                        <table class="mh-tier-table" aria-labelledby="mh-tier-title">
                            <thead>
                                <tr><th scope="col">{{ __('Quantity') }}</th><th scope="col">{{ __('Unit price') }}</th></tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td>{{ $moq }}{{ ($tiers[0]['min_qty'] ?? 0) > $moq ? ' - '.($tiers[0]['min_qty'] - 1) : '+' }} {{ $unit }}</td>
                                    <td>{{ $money($productPage->sellingPrice) }}</td>
                                </tr>
                                @foreach ($tiers as $index => $tier)
                                    <tr>
                                        <td>{{ $tier['min_qty'] }}{{ isset($tiers[$index + 1]) ? ' - '.($tiers[$index + 1]['min_qty'] - 1) : '+' }} {{ $unit }}</td>
                                        <td>{{ $money($tier['price']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif

                @if ($moq > 1)
                    <p class="mt-4"><span class="mh-badge mh-badge-outline-muted mh-moq-pill">{{ __('Minimum order: :moq :unit', ['moq' => $moq, 'unit' => $unit]) }}</span></p>
                @endif
            </div>

            @if ($isPreorder && ! $inStock)
                <div class="mh-pdp-callout">
                    {{ __('This item is available for pre-order. An advance payment of :product% is collected online at checkout; cash on delivery is not available for pre-order quantities.', ['product' => $product->preorderAdvancePercent()]) }}
                </div>
            @endif

            <dl class="mh-pdp-facts">
                <div>
                    <dt>{{ __('Stock') }}</dt>
                    <dd data-stock>{{ (int) $product->stock }}</dd>
                </div>
                <div>
                    <dt>SKU</dt>
                    <dd data-sku class="truncate">{{ $product->sku }}</dd>
                </div>
                <div>
                    <dt>{{ __('Status') }}</dt>
                    <dd data-status class="{{ $inStock ? 'text-[var(--mh-success)]' : ($isPreorder ? 'text-[var(--mh-primary)]' : 'text-[var(--mh-sale)]') }}">
                        {{ $inStock ? __('Available') : ($isPreorder ? __('Pre-order') : __('Out of stock')) }}
                    </dd>
                </div>
            </dl>

            <form id="product-purchase-form" class="mt-5" method="POST" action="{{ \App\Support\StorefrontUrl::route('cart.add', [$product->slug], $previewSlug) }}" data-purchase-form>
                @csrf

                @if ($isVariableProduct)
                    <div class="mb-5">
                        <p class="mh-pdp-label">{{ __('Choose options and quantities') }}</p>
                        @if ($variantData->isNotEmpty())
                            <div class="mh-variants" data-variant-rows>
                                @foreach ($variantData as $variant)
                                    <div class="mh-variant-row {{ $variant['stock'] < 1 ? 'is-out' : '' }}" data-variant-row data-variant='@json($variant)'>
                                        <button type="button" data-variant-preview class="min-w-0 flex-1 text-left">
                                            <span class="block truncate text-sm font-semibold">{{ $variant['label'] }}</span>
                                            <span class="mt-0.5 block text-xs mh-muted">
                                                {{ $money($variant['price']) }}
                                                &middot;
                                                @if ($variant['stock'] > 0)
                                                    {{ __(':variant in stock', ['variant' => $variant['stock']]) }}
                                                @else
                                                    <span class="font-medium text-[var(--mh-sale)]">{{ __('Out of stock') }}</span>
                                                @endif
                                            </span>
                                        </button>
                                        @if ($variant['stock'] > 0)
                                            <div class="mh-qty" data-qty-stepper>
                                                <button type="button" data-qty-decrement aria-label="{{ __('Decrease quantity') }}">&minus;</button>
                                                <label class="sr-only" for="variant-qty-{{ $variant['id'] }}">{{ __('Quantity for :variant', ['variant' => $variant['label']]) }}</label>
                                                <input id="variant-qty-{{ $variant['id'] }}" data-qty-input data-variant-qty type="number" name="quantities[{{ $variant['id'] }}]" value="0" min="0" max="{{ $variant['stock'] }}" autocomplete="off">
                                                <button type="button" data-qty-increment aria-label="{{ __('Increase quantity') }}">+</button>
                                            </div>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                            <p data-variant-hint class="mt-2 text-xs mh-muted">{{ __('Set the quantity for each option you want, then add everything to your cart in one click.') }}</p>
                        @else
                            <div class="mh-pdp-callout is-warning">
                                {{ __('Options are currently unavailable. Please check back later or contact us for availability.') }}
                            </div>
                        @endif
                    </div>
                @endif

                <div class="mh-pdp-actions">
                    @if (! $isVariableProduct)
                        <div class="mh-qty mh-qty-lg" data-qty-stepper>
                            <button type="button" data-qty-decrement aria-label="{{ __('Decrease quantity') }}">&minus;</button>
                            <label class="sr-only" for="quantity">{{ __('Quantity') }}</label>
                            <input id="quantity" data-qty-input type="number" name="quantity" value="{{ $minOrderQuantity }}" min="{{ $minOrderQuantity }}" max="{{ $maxOrderQuantity }}" autocomplete="off">
                            <button type="button" data-qty-increment aria-label="{{ __('Increase quantity') }}">+</button>
                        </div>
                    @endif
                    <button type="submit" class="mh-btn mh-btn-primary mh-btn-lg flex-1" data-add-to-cart data-idle-label="{{ $addLabel }}" data-count-label="{{ __('Add to cart (:count)') }}" data-pending-label="{{ __('Adding…') }}" @disabled(! $orderable || $isVariableProduct)>
                        {{ $addLabel }}
                    </button>
                    @if (! $isVariableProduct)
                        <button type="submit" name="buy_now" value="1" class="mh-btn mh-btn-dark mh-btn-lg flex-1" data-buy-now data-pending-label="{{ __('Opening checkout…') }}" @disabled(! $orderable)>
                            {{ $buyLabel }}
                        </button>
                    @endif
                </div>
                @if ($whatsappUrl)
                    <a class="mh-btn mh-btn-outline mh-btn-lg mt-3 w-full" href="{{ $whatsappUrl }}" target="_blank" rel="noopener">
                        <svg class="h-5 w-5 text-[#25d366]" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M12.04 2a9.9 9.9 0 0 0-8.5 15l-1.4 5 5.2-1.4A9.9 9.9 0 1 0 12.04 2Zm0 18.1a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3.1.8.8-3-.2-.3a8.2 8.2 0 1 1 7 3.9Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.2-.4.7-1.3.1-.2 0-.3 0-.4l-.8-1.8c-.2-.5-.4-.4-.6-.4h-.5a1 1 0 0 0-.7.3 3 3 0 0 0-.9 2.2 5.2 5.2 0 0 0 1.1 2.8 11.9 11.9 0 0 0 4.6 4c1.7.7 2.4.8 3.2.7.5-.1 1.5-.6 1.8-1.2.2-.6.2-1.1.1-1.2l-.4-.2Z"/></svg>
                        {{ __('Ask on WhatsApp') }}
                    </a>
                @endif
            </form>

            @if ($deliveryTimeInside || $deliveryTimeOutside)
                <ul class="mh-pdp-delivery" data-product-delivery-info>
                    @if ($deliveryTimeInside)
                        <li>
                            <svg class="h-5 w-5 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12"/></svg>
                            <span><span class="font-semibold">{{ __('Delivery inside Dhaka:') }}</span> {{ $deliveryTimeInside }}</span>
                        </li>
                    @endif
                    @if ($deliveryTimeOutside)
                        <li>
                            <svg class="h-5 w-5 shrink-0" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M12 21a9.004 9.004 0 0 0 8.716-6.747M12 21a9.004 9.004 0 0 1-8.716-6.747M12 21c2.485 0 4.5-4.03 4.5-9S14.485 3 12 3m0 18c-2.485 0-4.5-4.03-4.5-9S9.515 3 12 3m0 0a8.997 8.997 0 0 1 7.843 4.582M12 3a8.997 8.997 0 0 0-7.843 4.582m15.686 0A11.953 11.953 0 0 1 12 10.5c-2.998 0-5.74-1.1-7.843-2.918m15.686 0A8.959 8.959 0 0 1 21 12c0 .778-.099 1.533-.284 2.253m0 0A17.919 17.919 0 0 1 12 16.5c-3.162 0-6.133-.815-8.716-2.247m0 0A9.015 9.015 0 0 1 3 12c0-1.605.42-3.113 1.157-4.418"/></svg>
                            <span><span class="font-semibold">{{ __('Delivery outside Dhaka:') }}</span> {{ $deliveryTimeOutside }}</span>
                        </li>
                    @endif
                </ul>
            @endif

            @if ($trustItems !== [])
                <ul class="mh-pdp-trust" aria-label="{{ __('Store benefits') }}" data-mh-product-trust>
                    @foreach ($trustItems as $trustItem)
                        <li>
                            <span class="mh-pdp-trust-icon" aria-hidden="true">@include('storefront.themes.marketplace-pro.partials.trust-icon', ['icon' => $trustItem['icon']])</span>
                            <span class="min-w-0">
                                <span class="block text-sm font-semibold">{{ $trustItem['title'] }}</span>
                                @if (filled($trustItem['subtitle'] ?? null))
                                    <span class="block text-xs mh-muted">{{ $trustItem['subtitle'] }}</span>
                                @endif
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    </section>

    {{-- Description / shipping tabs (same tabs, ids and Alpine state as the default page). --}}
    <section class="mh-container mh-section" x-data="{ tab: 'description' }" data-mh-product-details>
        <div class="mh-panel mh-pdp-details">
            <div class="mh-scroll-x flex gap-2.5" role="tablist" aria-label="{{ __('Product information') }}">
                <button
                    id="product-tab-description"
                    x-ref="descriptionTab"
                    type="button"
                    role="tab"
                    class="mh-chip"
                    aria-controls="product-panel-description"
                    aria-selected="true"
                    :aria-selected="(tab === 'description').toString()"
                    :tabindex="tab === 'description' ? 0 : -1"
                    @click="tab = 'description'"
                    @keydown.right.prevent="tab = 'shipping'; $nextTick(() => $refs.shippingTab.focus())"
                    @keydown.end.prevent="tab = 'shipping'; $nextTick(() => $refs.shippingTab.focus())"
                >{{ __('Description') }}</button>
                <button
                    id="product-tab-shipping"
                    x-ref="shippingTab"
                    type="button"
                    role="tab"
                    class="mh-chip"
                    aria-controls="product-panel-shipping"
                    aria-selected="false"
                    tabindex="-1"
                    :aria-selected="(tab === 'shipping').toString()"
                    :tabindex="tab === 'shipping' ? 0 : -1"
                    @click="tab = 'shipping'"
                    @keydown.left.prevent="tab = 'description'; $nextTick(() => $refs.descriptionTab.focus())"
                    @keydown.home.prevent="tab = 'description'; $nextTick(() => $refs.descriptionTab.focus())"
                >{{ __('Shipping & Return') }}</button>
            </div>
            <div class="mh-pdp-details-body">
                <div id="product-panel-description" role="tabpanel" aria-labelledby="product-tab-description" tabindex="0" x-show="tab === 'description'">
                    <div class="storefront-richtext mh-richtext">
                        @if (! $product->description)
                            <p>{{ __('Product details will be updated soon. Contact us for specifications, availability, and delivery details.') }}</p>
                        @elseif ($isHtmlDescription)
                            {{ RichContentRenderer::make($product->description) }}
                        @else
                            <p>{{ $product->description }}</p>
                        @endif
                    </div>
                </div>
                <div id="product-panel-shipping" role="tabpanel" aria-labelledby="product-tab-shipping" tabindex="0" x-show="tab === 'shipping'" x-cloak>
                    <p>{{ __('Orders are processed and shipped after confirmation. Delivery time and charges depend on your location and are confirmed at checkout.') }}</p>
                    @if ($setting->whatsapp_number)
                        <p class="mt-3">{{ __('For questions about returns or exchanges, message us on WhatsApp before returning an item.') }}</p>
                    @endif
                </div>
            </div>
        </div>
    </section>

    @include('storefront.themes.market-hub.partials.product-rail', [
        'tabs' => [['label' => __('You may also like'), 'products' => $related, 'badges' => [], 'url' => null]],
        'title' => __('You may also like'),
        'key' => 'related',
        'company' => $company,
        'previewSlug' => $previewSlug,
        'viewAllUrl' => $categoryUrl ?? $productsUrl,
        'panel' => false,
    ])

    {{-- Phone: the buy buttons stay reachable above the bottom navigation. --}}
    @if ($orderable)
        <div class="mh-sticky-buy sm:hidden" data-mobile-purchase-bar>
            <div class="min-w-0 shrink-0">
                <span class="block text-[11px] mh-muted">{{ __('Price') }}</span>
                <span class="block truncate text-base font-bold {{ $productPage->discountPercent > 0 ? 'text-[var(--mh-sale)]' : '' }}">{{ $money($productPage->sellingPrice) }}</span>
            </div>
            <button type="submit" form="product-purchase-form" class="mh-btn mh-btn-primary flex-1 px-3" data-add-to-cart data-add-to-cart-mobile data-idle-label="{{ $addLabelShort }}" data-count-label="{{ __('Add to cart (:count)') }}" data-pending-label="{{ __('Adding…') }}" @disabled($isVariableProduct)>
                {{ $addLabelShort }}
            </button>
            @if (! $isVariableProduct)
                <button type="submit" form="product-purchase-form" name="buy_now" value="1" class="mh-btn mh-btn-dark flex-1 px-3" data-pending-label="{{ __('Opening checkout…') }}">
                    {{ $buyLabel }}
                </button>
            @endif
        </div>
        <div class="sm:hidden" style="height: calc(4.5rem + env(safe-area-inset-bottom));" aria-hidden="true" data-mobile-purchase-spacer></div>
    @endif

    @include('storefront.products.partials.product-page-script')
@endsection
