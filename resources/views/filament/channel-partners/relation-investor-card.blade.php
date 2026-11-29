@php
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $record->name }}</b>
            <span>{{ $record->phone ?: '—' }}</span>
        </div>
        <span class="zz-pr-card-amount">{{ MoneyFormatter::currency((float) ($record->active_capital ?? 0), 'BDT') }}</span>
    </div>
    <div class="zz-pr-card-meta">
        <span>{{ __('Active capital') }}</span>
    </div>
</div>
