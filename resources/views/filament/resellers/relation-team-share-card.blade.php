@php
    use App\Support\LocalTime;
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-reseller-rel-card">
    <div class="zz-reseller-rel-card-top">
        <div>
            <b>{{ $record->order?->order_number ?: '—' }}</b>
            <small>{{ $record->member?->name ?: __('Deleted') }} · {{ LocalTime::date($record->created_at) }}</small>
        </div>
        <span class="zz-reseller-rel-status">{{ $record->stateLabel() }}</span>
    </div>
    <div class="zz-reseller-rel-card-meta">
        <span>{{ __('Leader\'s share') }}: {{ MoneyFormatter::screenCurrency((float) $record->amount) }}</span>
        <span>{{ __('Company gets') }}: {{ MoneyFormatter::screenCurrency((float) $record->company_amount) }}</span>
        @if ((float) $record->held_amount > 0)
            <span>{{ __('On hold') }}: {{ MoneyFormatter::screenCurrency((float) $record->held_amount) }}</span>
        @endif
    </div>
</div>
