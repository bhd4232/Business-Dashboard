@php
    use App\Models\Order;

    $stage = __(Order::WORKFLOW_STAGES[$record->stage ?? ''] ?? ($record->stage ? str($record->stage)->headline()->toString() : __('Direct update')));
    $from = __(Order::STATUSES[$record->from_status ?? ''] ?? ($record->from_status ? str($record->from_status)->headline()->toString() : '—'));
    $to = __(Order::STATUSES[$record->to_status ?? ''] ?? str($record->to_status)->headline()->toString());
    $fromDelivery = __(Order::DELIVERY_STATUSES[$record->from_delivery_status ?? ''] ?? ($record->from_delivery_status ? str($record->from_delivery_status)->headline()->toString() : '—'));
    $toDelivery = __(Order::DELIVERY_STATUSES[$record->to_delivery_status ?? ''] ?? ($record->to_delivery_status ? str($record->to_delivery_status)->headline()->toString() : '—'));
    $tone = match ($record->to_status) {
        Order::STATUS_CONFIRMED, Order::STATUS_COMPLETED => 'zz-ov-chip-ok',
        Order::STATUS_CANCELLED, Order::STATUS_RETURNED => 'zz-ov-chip-bad',
        Order::STATUS_PROCESSING => 'zz-ov-chip-warn',
        default => '',
    };
@endphp

<div class="zz-ov-ledger-row">
    <div class="zz-ov-ledger-line">
        <div class="zz-ov-ledger-left">
            <span class="zz-ov-chip {{ $tone }}">{{ $stage }}</span>
        </div>
        <span class="zz-ov-ledger-time">{{ \App\Support\LocalTime::dateTime($record->created_at) }}</span>
    </div>

    <div class="zz-ov-ledger-meta">
        {{ $from }} → {{ $to }} · {{ $record->changedBy?->name ?? __('System') }}
    </div>

    @if ($fromDelivery !== $toDelivery)
        <div class="zz-ov-ledger-meta">
            {{ __('Delivery') }}: {{ $fromDelivery }} → {{ $toDelivery }}
        </div>
    @endif

    @if (filled($record->reason))
        <div class="zz-ov-ledger-note">{{ \App\Support\SystemText::forScreen($record->reason) }}</div>
    @endif
</div>
