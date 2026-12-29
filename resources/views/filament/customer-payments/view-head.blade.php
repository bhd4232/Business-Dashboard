@php
    use App\Models\CustomerPayment;
    use App\Support\MoneyFormatter;

    $payment = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $payment->payment_number }}</p>
        <h2>{{ $payment->customer?->name ?: __('Customer payment') }}</h2>
        <p class="zz-pd-sub">{{ $payment->payment_date?->localFormat('d M Y') ?: '—' }} · {{ $payment->account?->name ?: __(CustomerPayment::METHODS[$payment->method] ?? $payment->method) }}</p>
    </div>
    <b class="zz-payment-head-amount">{{ MoneyFormatter::screenCurrency((float) $payment->amount, 'BDT') }}</b>
</div>
