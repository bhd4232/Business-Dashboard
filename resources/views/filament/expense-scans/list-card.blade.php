@php
    use App\Models\ExpenseScan;
    use App\Support\MoneyFormatter;

    $tone = match ($record->status) {
        ExpenseScan::STATUS_PUBLISHED => 'ok',
        ExpenseScan::STATUS_READY => 'warn',
        ExpenseScan::STATUS_FAILED => 'bad',
        default => 'info',
    };
@endphp

<div class="zz-scan-card">
    <div class="zz-scan-card-top">
        <div class="zz-scan-card-identity">
            <b>{{ __('Scan #:id', ['id' => $record->getKey()]) }}</b>
            <span>{{ \App\Support\LocalTime::dateTime($record->created_at) }} · {{ $record->user?->name ?: __('Unknown user') }}</span>
        </div>
        <span class="zz-scan-card-status zz-scan-card-status-{{ $tone }}">{{ __(ExpenseScan::STATUSES[$record->status] ?? $record->status) }}</span>
    </div>

    <div class="zz-scan-card-meta">
        <span class="zz-scan-card-chip">{{ __(':count line(s)', ['count' => \App\Support\BanglaDigits::numberFormat($record->items_count)]) }}</span>
        <span class="zz-scan-card-chip">{{ __('Total') }} {{ $record->items_sum_amount !== null ? MoneyFormatter::screenCurrency((float) $record->items_sum_amount, 'BDT') : '—' }}</span>
        @if ($record->published_at)
            <span class="zz-scan-card-chip">{{ __('Published') }} {{ \App\Support\LocalTime::date($record->published_at) }}</span>
        @endif
    </div>

    @if ($record->error_message)
        <p class="zz-scan-card-error">{{ \Illuminate\Support\Str::limit($record->error_message, 120) }}</p>
    @endif
</div>
