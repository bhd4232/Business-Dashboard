@php
    use App\Support\MoneyFormatter;

    $partner = $getLivewire()->getRecord();
    $due = $partner->totalDue();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Active capital') }}</span>
        <b>{{ MoneyFormatter::screenCurrency($partner->referredCapital(), 'BDT') }}</b>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Commission earned') }}</span>
        <b>{{ MoneyFormatter::screenCurrency($partner->totalEarned(), 'BDT') }}</b>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Commission paid') }}</span>
        <b>{{ MoneyFormatter::screenCurrency($partner->totalPaid(), 'BDT') }}</b>
    </div>
    <div @class(['zz-pd-fact', 'is-due' => $due > 0])>
        <span>{{ __('Commission due') }}</span>
        <b>{{ MoneyFormatter::screenCurrency($due, 'BDT') }}</b>
    </div>
</div>
