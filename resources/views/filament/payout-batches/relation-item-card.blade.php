@php
    use App\Models\PayoutBatchItem;
    use App\Models\SettlementPayout;
    use App\Support\MoneyFormatter;

    $kind = $record->payable_type === (new SettlementPayout)->getMorphClass() ? __('Investor') : __('Channel partner');

    $tone = match ($record->status) {
        PayoutBatchItem::STATUS_PAID => 'ok',
        PayoutBatchItem::STATUS_FAILED => 'bad',
        default => 'warn',
    };
@endphp

<div class="zz-batch-item-card">
    <div class="zz-batch-item-top">
        <div class="zz-batch-item-identity">
            <b>{{ $record->payee_name }}</b>
            <span>{{ $kind }}@if ($record->payable?->settlement?->project) · {{ $record->payable->settlement->project->project_code }}@endif</span>
        </div>
        <span class="zz-batch-item-amount">{{ MoneyFormatter::screenCurrency((float) $record->amount) }}</span>
    </div>
    <div class="zz-batch-item-account">{{ $record->accountDisplay() ?: '—' }}</div>
    <div class="zz-batch-item-meta">
        <span class="zz-batch-item-status zz-batch-item-status-{{ $tone }}">{{ PayoutBatchItem::statusLabel($record->status) }}</span>
        @if ($record->routing_number)
            <span>{{ __('Routing :number', ['number' => $record->routing_number]) }}</span>
        @endif
    </div>
    @if ($record->failure_reason)
        <p class="zz-batch-item-failure">{{ $record->failure_reason }}</p>
    @endif
</div>
