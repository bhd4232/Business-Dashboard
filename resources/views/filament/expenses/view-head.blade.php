@php
    $d = \App\Filament\Resources\Expenses\Support\ExpenseViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-expense-media">
        <x-filament::icon icon="heroicon-o-receipt-percent" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $d['category'] }}</p>
        <h2>{{ $d['number'] }}</h2>
        <p class="zz-pd-sub">{{ $d['date'] }} · {{ $d['account'] }}</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-ok">{{ __('Paid') }}</span>
            @if ($d['reference'])
                <span class="zz-pd-chip">{{ $d['reference'] }}</span>
            @endif
        </div>
    </div>
</div>
