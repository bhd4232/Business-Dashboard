@php
    use App\Models\ExpenseScan;
    use App\Support\MoneyFormatter;

    $scan = $getLivewire()->getRecord();
    $tone = match ($scan->status) {
        ExpenseScan::STATUS_PUBLISHED => 'ok',
        ExpenseScan::STATUS_READY => 'warn',
        ExpenseScan::STATUS_FAILED => 'bad',
        default => 'info',
    };
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-scan-media">
        <x-filament::icon icon="heroicon-o-camera" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ __('Smart scan') }} #{{ $scan->getKey() }}</p>
        <h2>{{ __('Scan #:id', ['id' => $scan->getKey()]) }}</h2>
        <p class="zz-pd-sub">{{ __('Uploaded by') }} {{ $scan->user?->name ?: '—' }} · {{ $scan->created_at?->format('d M Y H:i') ?: '—' }}</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $tone }}">{{ __(ExpenseScan::STATUSES[$scan->status] ?? $scan->status) }}</span>
            <span class="zz-pd-chip">{{ __(':count line(s)', ['count' => $scan->items->count()]) }}</span>
            <span class="zz-pd-chip">{{ MoneyFormatter::currency((float) $scan->items->sum('amount'), 'BDT') }}</span>
        </div>
    </div>
</div>
