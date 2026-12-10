@php
    use App\Models\StorefrontCartRecord;
    use App\Support\Lang;
    use App\Support\MoneyFormatter;

    $cart = $record;
    $status = __(Lang::map(StorefrontCartRecord::STATUSES)[$cart->status] ?? ucfirst((string) $cart->status));
    $tone = match ($cart->status) {
        StorefrontCartRecord::STATUS_CONVERTED => 'ok',
        StorefrontCartRecord::STATUS_REMINDED => 'warn',
        StorefrontCartRecord::STATUS_CHECKOUT_STARTED => 'info',
        default => 'plain',
    };
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $cart->customer_name ?: __('Unknown') }}</b>
            <span>{{ collect([$cart->phone, $cart->updated_at?->localFormat('d M Y, H:i')])->filter()->implode(' · ') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $tone }}">{{ $status }}</span>
    </div>

    <div class="zz-cl-line">
        <span class="zz-cl-chip">{{ \App\Filament\Resources\StorefrontCartRecords\StorefrontCartRecordResource::itemCountLabel($cart->itemCount()) }}</span>
        <span>{{ MoneyFormatter::screenCurrency((float) $cart->subtotal) }}</span>
        @if ($cart->reminder_count > 0)
            <span>{{ __('Reminders') }} {{ $cart->reminder_count }}</span>
        @endif
    </div>

    @if ($cart->recoveredOrder?->order_number)
        <div class="zz-cl-meta">
            <span>{{ __('Recovered order') }} {{ $cart->recoveredOrder->order_number }}</span>
            <span>{{ $cart->recovered_at?->localFormat('d M Y') }}</span>
        </div>
    @endif
</div>
