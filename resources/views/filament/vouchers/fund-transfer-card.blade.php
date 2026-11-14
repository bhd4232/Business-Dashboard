@php
    use App\Models\FundTransfer;
    use App\Support\MoneyFormatter;
    $transfer = $record;
    $status = FundTransfer::STATUSES[$transfer->status] ?? ucfirst((string) $transfer->status);
    $tone = match ($transfer->status) {
        FundTransfer::STATUS_APPROVED => 'ok',
        FundTransfer::STATUS_REJECTED => 'bad',
        default => 'warn',
    };
@endphp

<div class="zz-fund-transfer-card">
    <div class="zz-fund-transfer-card-top">
        <div class="zz-fund-transfer-card-identity">
            <b>{{ $transfer->transfer_number }}</b>
            <span>{{ $transfer->created_at?->format('d M Y') }} @if ($transfer->requester) · {{ $transfer->requester->name }} @endif</span>
        </div>
        <span class="zz-fund-transfer-card-status zz-fund-transfer-card-status-{{ $tone }}">{{ $status }}</span>
    </div>

    <div class="zz-fund-transfer-card-route">
        <span>{{ $transfer->fromAccount?->name ?: '—' }}</span>
        <x-filament::icon icon="heroicon-o-arrow-right" class="h-4 w-4" />
        <span>{{ $transfer->toAccount?->name ?: '—' }}</span>
    </div>

    <div class="zz-fund-transfer-card-money">
        <b>{{ MoneyFormatter::currency((float) $transfer->amount, 'BDT') }}</b>
        @if ((float) $transfer->transaction_cost > 0)
            <span>{{ __('Cost') }}: {{ MoneyFormatter::currency((float) $transfer->transaction_cost, 'BDT') }}</span>
        @endif
    </div>
</div>
