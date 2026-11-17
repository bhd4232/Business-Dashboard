@php
    use App\Support\ImsNumbers;

    $purchase = $record;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $purchase->purchase_number }}</b>
            <span>{{ __('Purchase') }}</span>
        </div>
        <b class="zz-pr-card-amount">{{ ImsNumbers::money($purchase->landedCostTotal()) }}</b>
    </div>
    <div class="zz-pr-card-meta">
        <span>{{ __('Date') }} {{ ImsNumbers::date($purchase->purchase_date) }}</span>
        <span>{{ __('Landed cost') }}</span>
    </div>
</div>
