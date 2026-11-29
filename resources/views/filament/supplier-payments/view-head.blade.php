@php
    use App\Models\SupplierPayment;
    use App\Support\MoneyFormatter;

    $payment = $getLivewire()->getRecord();
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-payment-media">
        <x-filament::icon icon="heroicon-o-arrow-up-tray" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ $payment->payment_number }}</p>
        <h2>{{ $payment->supplier?->name ?: __('Supplier payment') }}</h2>
        <p class="zz-pd-sub">{{ $payment->payment_date?->format('d M Y') ?: '—' }} · {{ __(SupplierPayment::METHODS[$payment->method] ?? $payment->method) }}</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-bad">{{ MoneyFormatter::currency((float) $payment->amount, 'BDT') }}</span>
            <span class="zz-pd-chip">{{ $payment->account?->name ?: '—' }}</span>
        </div>
    </div>
</div>
