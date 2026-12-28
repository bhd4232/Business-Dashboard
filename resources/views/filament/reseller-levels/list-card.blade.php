@php
    use App\Support\LocalTime;
    use App\Support\BanglaDigits;
    use App\Support\MoneyFormatter;

    $returnCharge = $record->return_charge === null ? __('Company amount') : MoneyFormatter::screenCurrency($record->return_charge);
    $minWithdrawal = $record->min_withdrawal === null ? __('Company amount') : MoneyFormatter::screenCurrency($record->min_withdrawal);
@endphp

<div class="zz-level-card">
    <div class="zz-level-card-top">
        <div class="zz-level-card-identity">
            <b>{{ $record->name }}</b>
            <span>{{ __('Order in lists') }} {{ BanglaDigits::number((int) $record->sort_order) }}</span>
        </div>
        <span class="zz-level-card-chip">{{ BanglaDigits::number((int) $record->resellers_count) }} {{ __('Resellers') }}</span>
    </div>

    <div class="zz-level-card-values">
        <div>
            <span>{{ __('Return charge') }}</span>
            <b>{{ $returnCharge }}</b>
        </div>
        <div>
            <span>{{ __('Minimum withdrawal') }}</span>
            <b>{{ $minWithdrawal }}</b>
        </div>
    </div>

    @if ($record->trashed() && $record->deleted_at)
        <p class="zz-level-card-note">{{ __('Moved to trash at') }} {{ LocalTime::dateTime($record->deleted_at) }}</p>
    @endif
</div>
