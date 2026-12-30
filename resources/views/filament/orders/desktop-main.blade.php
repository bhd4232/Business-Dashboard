{{-- Order page on a wide screen, left column: the items with the totals under them, and the note (owner request 2026-11-04). --}}
@php
    use App\Models\Order;
    use App\Support\MoneyFormatter;

    /** @var Order $order */
    $order = $getLivewire()->getRecord();
    $order->loadMissing(['items.product', 'items.productVariant']);

    $money = fn ($amount): string => MoneyFormatter::screenCurrency($amount, 'BDT');
    $items = $order->items;
    $showReturned = $items->contains(fn ($item): bool => (int) $item->returned_quantity > 0);
    // A reseller's order shows what each unit costs the reseller (the store rate) beside the sale rate the
    // reseller set for their customer -- the rate the invoice prints (owner rule 2026-11-15).
    $resellerRates = $order->showsResellerSaleRates();
@endphp

<div class="zz-od-card">
    <h3 class="zz-od-h"><x-filament::icon icon="heroicon-o-shopping-bag" class="zz-od-i zz-od-sm" />{{ __('Items') }} · {{ \App\Support\BanglaDigits::number($items->count()) }}</h3>
    <div class="zz-od-tbl">
        <table>
            <thead>
                <tr>
                    <th>{{ __('Product') }}</th>
                    <th>{{ __('Variant') }}</th>
                    <th class="zz-od-n">{{ __('Quantity') }}</th>
                    @if ($showReturned)
                        <th class="zz-od-n">{{ __('Returned') }}</th>
                    @endif
                    @if ($resellerRates)
                        <th class="zz-od-n">{{ __('Store rate (reseller\'s cost)') }}</th>
                        <th class="zz-od-n">{{ __('Reseller\'s sale rate (customer pays)') }}</th>
                    @else
                        <th class="zz-od-n">{{ __('Unit price') }}</th>
                    @endif
                    <th class="zz-od-n">{{ __('Weight (kg)') }}</th>
                    <th class="zz-od-n">{{ __('Subtotal') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($items as $item)
                    <tr>
                        <td>
                            <div class="zz-od-prod">
                                @if ($imageUrl = $item->imageUrl())
                                    <img src="{{ $imageUrl }}" alt="{{ $item->product?->name }}" class="zz-od-thumb" loading="lazy">
                                @else
                                    <span class="zz-od-thumb zz-od-thumb-none" aria-hidden="true"><x-filament::icon icon="heroicon-o-photo" class="zz-od-i zz-od-sm" /></span>
                                @endif
                                <span>
                                    <b>{{ $item->product?->name ?? __('Item') }}</b>
                                    @if ($item->is_upsell)
                                        <span class="zz-od-chip zz-od-chip-ok zz-od-tiny">{{ __('Upsell') }}</span>
                                    @endif
                                </span>
                            </div>
                        </td>
                        <td>{{ filled($item->variant_label) ? $item->variant_label : '—' }}</td>
                        <td class="zz-od-n"><span class="zz-od-qty">{{ $item->quantity }}</span></td>
                        @if ($showReturned)
                            <td class="zz-od-n">{{ (int) $item->returned_quantity > 0 ? $item->returned_quantity : '—' }}</td>
                        @endif
                        @if ($resellerRates)
                            @php($costRate = $order->resellerCostRate($item))
                            <td class="zz-od-n">{{ $costRate !== null ? $money($costRate) : '—' }}</td>
                            <td class="zz-od-n"><b>{{ $money($order->lineUnitPrice($item)) }}</b></td>
                        @else
                            <td class="zz-od-n">{{ $money($item->unit_price) }}</td>
                        @endif
                        <td class="zz-od-n">{{ $item->unitWeightKg() !== null ? \App\Support\BanglaDigits::numberFormat($item->unitWeightKg(), 3) : '—' }}</td>
                        <td class="zz-od-n"><b>{{ $money($item->subtotal) }}</b></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <div class="zz-od-sum zz-od-kv">
        <div><span>{{ __('Subtotal') }}</span><b>{{ $money($order->subtotal) }}</b></div>
        <div><span>{{ __('Discount') }}</span><b>{{ $money($order->discount) }}</b></div>
        <div><span>{{ __('VAT') }}</span><b>{{ $money($order->vat) }}</b></div>
        @if ((float) $order->packaging_fee > 0)
            <div><span>{{ __('Packaging charge') }}</span><b>{{ $money($order->packaging_fee) }}</b></div>
        @endif
        <div class="zz-od-grand"><span>{{ __('Grand total') }}</span><b>{{ $money($order->total_amount) }}</b></div>
    </div>
</div>

@if (filled($order->note))
    <div class="zz-od-card">
        <h3 class="zz-od-h">{{ __('Note') }}</h3>
        <p class="zz-od-note">{{ \App\Support\SystemText::forScreen($order->note) }}</p>
    </div>
@endif
