@php
    use App\Models\PayoutBatch;
    use App\Support\MoneyFormatter;

    $tone = match ($record->status) {
        PayoutBatch::STATUS_COMPLETED => 'ok',
        PayoutBatch::STATUS_CANCELLED => 'plain',
        PayoutBatch::STATUS_APPROVED, PayoutBatch::STATUS_EXPORTED => 'info',
        default => 'warn',
    };
@endphp

<div class="zz-batch-card">
    <div class="zz-batch-card-top">
        <div class="zz-batch-card-identity">
            <b>{{ $record->label() }}</b>
            <span>{{ $record->payout_date?->localFormat('d M Y') ?: '—' }} · {{ $record->creator?->name ?: '—' }}</span>
        </div>
        <span class="zz-batch-card-status zz-batch-card-status-{{ $tone }}">{{ PayoutBatch::statusLabel($record->status) }}</span>
    </div>

    <div class="zz-batch-card-metrics">
        <div>
            <span>{{ __('Total') }}</span>
            <b>{{ MoneyFormatter::screenCurrency((float) $record->total_amount) }}</b>
        </div>
        <div>
            <span>{{ __('Payouts') }}</span>
            <b>{{ \App\Support\BanglaDigits::numberFormat((int) $record->item_count) }}</b>
        </div>
    </div>

    @if ($record->approver)
        <p class="zz-batch-card-meta">{{ __('Approved by') }} {{ $record->approver->name }}</p>
    @endif
</div>
