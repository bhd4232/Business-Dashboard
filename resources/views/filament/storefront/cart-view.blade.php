@php
    use App\Models\Product;
    use App\Models\StorefrontCartRecord;
    use App\Support\Lang;
    use App\Support\MoneyFormatter;

    $cart = $this->record;
    $statusLabel = __(Lang::map(StorefrontCartRecord::STATUSES)[$cart->status] ?? ucfirst((string) $cart->status));
    $tone = match ($cart->status) {
        StorefrontCartRecord::STATUS_CONVERTED => 'ok',
        StorefrontCartRecord::STATUS_REMINDED => 'warn',
        StorefrontCartRecord::STATUS_CHECKOUT_STARTED => 'info',
        default => 'plain',
    };
    $initials = str($cart->customer_name ?: __('Guest'))
        ->explode(' ')
        ->filter()
        ->map(fn (string $part): string => mb_strtoupper(mb_substr($part, 0, 1)))
        ->take(2)
        ->implode('');

    $items = collect($cart->items);
    $products = Product::withoutGlobalScopes()
        ->where('company_id', $cart->company_id)
        ->whereIn('id', $items->pluck('product_id')->filter()->unique()->all())
        ->pluck('name', 'id');
    $lines = $items->map(fn (array $item): array => [
        'name' => $products[(int) ($item['product_id'] ?? 0)] ?? __('Unavailable product'),
        'quantity' => (int) ($item['quantity'] ?? 0),
    ]);

    $timeline = [
        ['label' => __('Checkout started'), 'at' => $cart->checkout_started_at],
        ['label' => __('Last activity'), 'at' => $cart->last_activity_at],
        ['label' => __('Reminder sent'), 'at' => $cart->reminded_at, 'note' => is_array($cart->last_reminder_channels) ? implode(', ', $cart->last_reminder_channels) : null],
        ['label' => __('Recovery link opened'), 'at' => $cart->recovery_opened_at],
        ['label' => __('Converted'), 'at' => $cart->converted_at],
        ['label' => __('Recovered'), 'at' => $cart->recovered_at, 'note' => $cart->recoveredOrder?->order_number],
    ];
@endphp

<div class="zz-cart-page">
    <div class="zz-cart-shell">
        <header class="zz-cart-hero">
            <span class="zz-cart-avatar" aria-hidden="true">{{ $initials }}</span>
            <div class="zz-cart-hero-id">
                <span class="zz-cart-kicker">{{ __('Incomplete checkout') }}</span>
                <h2>{{ $cart->customer_name ?: __('Unknown') }}</h2>
                <p>{{ collect([$cart->phone, $cart->email])->filter()->implode(' · ') ?: __('No contact details yet') }}</p>
            </div>
            <div class="zz-cart-stats">
                <div class="zz-cart-stat">
                    <span>{{ __('Status') }}</span>
                    <b class="zz-cl-status is-{{ $tone }}">{{ $statusLabel }}</b>
                </div>
                <div class="zz-cart-stat">
                    <span>{{ __('Cart value') }}</span>
                    <b>{{ MoneyFormatter::screenCurrency((float) $cart->subtotal) }}</b>
                </div>
                <div class="zz-cart-stat">
                    <span>{{ __('Last activity') }}</span>
                    <b>{{ $cart->last_activity_at?->localFormat('d M Y, H:i') ?: '—' }}</b>
                </div>
            </div>
        </header>

        <div class="zz-cart-grid">
            <div class="zz-cart-main">
                <section class="zz-cart-card">
                    <header class="zz-cart-card-head">
                        <h3>{{ __('Cart snapshot') }}</h3>
                        <span>{{ \App\Filament\Resources\StorefrontCartRecords\StorefrontCartRecordResource::itemCountLabel($cart->itemCount()) }}</span>
                    </header>

                    @if ($lines->isEmpty())
                        <p class="zz-cart-empty">{{ __('This cart has no saved lines.') }}</p>
                    @else
                        <div class="zz-cart-lines">
                            @foreach ($lines as $line)
                                <div class="zz-cart-line">
                                    <span class="zz-cart-line-icon" aria-hidden="true">
                                        <x-filament::icon icon="heroicon-o-shopping-bag" />
                                    </span>
                                    <b>{{ $line['name'] }}</b>
                                    <span class="zz-cart-qty">× {{ $line['quantity'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    @endif

                    <footer class="zz-cart-total">
                        <span>{{ __('Subtotal') }}</span>
                        <b>{{ MoneyFormatter::screenCurrency((float) $cart->subtotal) }}</b>
                    </footer>
                </section>

                <section class="zz-cart-card">
                    <header class="zz-cart-card-head">
                        <h3>{{ __('Checkout contact') }}</h3>
                    </header>
                    <dl class="zz-cart-facts">
                        <div>
                            <dt>{{ __('Name') }}</dt>
                            <dd>{{ $cart->customer_name ?: '—' }}</dd>
                        </div>
                        <div>
                            <dt>{{ __('Phone') }}</dt>
                            <dd>{{ $cart->phone ?: '—' }}</dd>
                        </div>
                        <div class="zz-cart-fact-wide">
                            <dt>{{ __('Email') }}</dt>
                            <dd>{{ $cart->email ?: '—' }}</dd>
                        </div>
                        <div class="zz-cart-fact-wide">
                            <dt>{{ __('Address') }}</dt>
                            <dd>{{ $cart->address ?: '—' }}</dd>
                        </div>
                    </dl>
                </section>
            </div>

            <aside class="zz-cart-side">
                <section class="zz-cart-card">
                    <header class="zz-cart-card-head">
                        <h3>{{ __('Recovery lifecycle') }}</h3>
                    </header>
                    <ol class="zz-cart-timeline">
                        @foreach ($timeline as $step)
                            <li class="{{ $step['at'] ? 'is-done' : '' }}">
                                <span class="zz-cart-dot" aria-hidden="true"></span>
                                <div>
                                    <b>{{ $step['label'] }}</b>
                                    <span>{{ $step['at']?->localFormat('d M Y, H:i') ?: '—' }}</span>
                                    @if (filled($step['note'] ?? null))
                                        <span>{{ $step['note'] }}</span>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ol>
                </section>
            </aside>
        </div>
    </div>
</div>
