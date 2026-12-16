@php
    use App\Models\Purchase;
    use App\Support\MoneyFormatter;

    $purchase = $record;
    $status = __(Purchase::STATUSES[$purchase->status] ?? str($purchase->status)->headline()->toString());
    $tone = match ($purchase->status) {
        Purchase::STATUS_RECEIVED => 'ok',
        Purchase::STATUS_CANCELLED => 'bad',
        Purchase::STATUS_DRAFT => 'warn',
        default => 'info',
    };
    $items = trans_choice(':count item|:count items', (int) ($purchase->items_count ?? 0), ['count' => (int) ($purchase->items_count ?? 0)]);
@endphp

<div class="zz-purchase-card">
    <div class="zz-purchase-card-top">
        <div class="zz-purchase-card-identity">
            <b>{{ $purchase->purchase_number }}</b>
            <span>{{ $purchase->purchase_date?->format('d M Y') }} · {{ $items }}</span>
        </div>
        <span class="zz-purchase-card-status zz-purchase-card-status-{{ $tone }}">{{ __($status) }}</span>
    </div>

    <div class="zz-purchase-card-party">
        <span>{{ $purchase->supplier?->name ?: '—' }}</span>
        @if ($purchase->warehouse?->name)
            <span>· {{ $purchase->warehouse->name }}</span>
        @endif
    </div>

    <div class="zz-purchase-card-meta">
        @if ($purchase->nextStatus())
            <span class="zz-purchase-card-chip">{{ __('Next: :status', ['status' => __(Purchase::STATUSES[$purchase->nextStatus()] ?? $purchase->nextStatus())]) }}</span>
        @endif
        @if ($purchase->due_amount > 0)
            <span class="zz-purchase-card-chip is-warn">{{ __('Due') }} {{ MoneyFormatter::currency((float) $purchase->due_amount, 'BDT') }}</span>
        @endif
        @if ($purchase->trashed() && $purchase->deleted_at)
            <span class="zz-purchase-card-chip">{{ __('Deleted') }}: {{ $purchase->deleted_at->format('d M Y') }}</span>
        @endif
    </div>

    <div class="zz-purchase-card-money">
        <b>{{ MoneyFormatter::currency((float) $purchase->total_amount, 'BDT') }}</b>
        <span>{{ __('Landed') }} {{ MoneyFormatter::currency($purchase->landedCostTotal(), 'BDT') }}</span>
    </div>
</div>
