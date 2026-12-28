@php
    use App\Support\MoneyFormatter;

    $investor = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Lifetime invested') }}</span>
        <b>{{ MoneyFormatter::screenCurrency($investor->totalInvestedLifetime(), 'BDT') }}</b>
        <small>{{ __('Across all projects') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Lifetime profit') }}</span>
        <b>{{ MoneyFormatter::screenCurrency($investor->totalProfitReceivedLifetime(), 'BDT') }}</b>
        <small>{{ __('Received payouts') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Status') }}</span>
        <b>{{ match ($investor->investmentStatus()) {
            \App\Models\Investor::STATUS_WITHDRAWN => __('Withdrawn'),
            \App\Models\Investor::STATUS_ACTIVE => __('Active'),
            \App\Models\Investor::STATUS_PENDING => __('Waiting for the money'),
            default => __('No investment'),
        } }}</b>
        <small>{{ __('Investment status') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('KYC') }}</span>
        <b>{{ \App\Models\Investor::kycStatusLabel($investor->kyc_status) }}</b>
        <small>{{ __('Identity review') }}</small>
    </div>
</div>
