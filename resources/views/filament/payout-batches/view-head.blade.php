@php
    use App\Models\PayoutBatch;

    $batch = $getLivewire()->getRecord();
    $tone = match ($batch->status) {
        PayoutBatch::STATUS_COMPLETED => 'ok',
        PayoutBatch::STATUS_CANCELLED => 'plain',
        PayoutBatch::STATUS_APPROVED, PayoutBatch::STATUS_EXPORTED => 'info',
        default => 'warn',
    };
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-batch-media">
        <x-filament::icon icon="heroicon-o-queue-list" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ __('Payout batch') }}</p>
        <h2>{{ $batch->label() }}</h2>
        <p class="zz-pd-sub">
            {{ $batch->payout_date?->localFormat('d M Y') ?: '—' }}
            · {{ \App\Support\BanglaDigits::numberFormat((int) $batch->item_count) }} {{ __('Payouts') }}
        </p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $tone }}">{{ PayoutBatch::statusLabel($batch->status) }}</span>
            <span class="zz-pd-chip">{{ \App\Support\MoneyFormatter::screenCurrency((float) $batch->total_amount) }}</span>
            @if ($batch->approved_at)
                <span class="zz-pd-chip">{{ __('Approved') }} {{ $batch->approved_at->localFormat('d M Y') }}</span>
            @endif
        </div>
    </div>
</div>
