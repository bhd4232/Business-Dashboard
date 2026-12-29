@php
    use App\Support\MoneyFormatter;

    $scan = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Lines') }}</span>
        <b>{{ \App\Support\BanglaDigits::numberFormat($scan->items->count()) }}</b>
        <small>{{ __('Expense lines') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Total') }}</span>
        <b>{{ MoneyFormatter::screenCurrency((float) $scan->items->sum('amount'), 'BDT') }}</b>
        <small>{{ __('Before publishing') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Uploaded') }}</span>
        <b>{{ \App\Support\LocalTime::date($scan->created_at, '—') }}</b>
        <small>{{ $scan->user?->name ?: '—' }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Published') }}</span>
        <b>{{ \App\Support\LocalTime::date($scan->published_at, '—') }}</b>
        <small>{{ $scan->published_at ? ($scan->publisher?->name ?: __('Published')) : __('Not published') }}</small>
    </div>
</div>
