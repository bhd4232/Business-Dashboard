@php
    use App\Models\SupplierPayment;
    use App\Support\MoneyFormatter;

    $payment = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Amount') }}</span>
        <b>{{ MoneyFormatter::currency((float) $payment->amount, 'BDT') }}</b>
        <small>{{ __('Paid out') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Account') }}</span>
        <b>{{ $payment->account?->name ?: '—' }}</b>
        <small>{{ __(SupplierPayment::METHODS[$payment->method] ?? $payment->method) }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Date') }}</span>
        <b>{{ $payment->payment_date?->format('d M Y') ?: '—' }}</b>
        <small>{{ __('Payment date') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Reference') }}</span>
        <b>{{ $payment->reference ?: '—' }}</b>
        <small>{{ __('Payment reference') }}</small>
    </div>
</div>
