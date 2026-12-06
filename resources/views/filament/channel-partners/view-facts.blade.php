@php
    use App\Support\MoneyFormatter;

    $partner = $getLivewire()->getRecord();
    $due = $partner->totalDue();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Active capital') }}</span>
        <b>{{ MoneyFormatter::currency($partner->referredCapital(), 'BDT') }}</b>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Commission earned') }}</span>
        <b>{{ MoneyFormatter::currency($partner->totalEarned(), 'BDT') }}</b>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Commission paid') }}</span>
        <b>{{ MoneyFormatter::currency($partner->totalPaid(), 'BDT') }}</b>
    </div>
    <div @class(['zz-pd-fact', 'is-due' => $due > 0])>
        <span>{{ __('Commission due') }}</span>
        <b>{{ MoneyFormatter::currency($due, 'BDT') }}</b>
    </div>
</div>
