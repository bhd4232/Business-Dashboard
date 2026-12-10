@php
    use App\Models\StorefrontPayment;
    use App\Support\Lang;
    use App\Support\MoneyFormatter;

    $payment = $record;
    $status = __(Lang::map(StorefrontPayment::STATUSES)[$payment->status] ?? ucfirst((string) $payment->status));
    $tone = match ($payment->status) {
        StorefrontPayment::STATUS_COMPLETED => 'ok',
        StorefrontPayment::STATUS_FAILED => 'bad',
        default => 'warn',
    };
    $purpose = \App\Filament\Resources\StorefrontPayments\StorefrontPaymentResource::purposeLabels()[$payment->purpose] ?? __('Order payment');
    $gateway = \App\Filament\Resources\StorefrontPayments\StorefrontPaymentResource::gatewayLabel((string) $payment->gateway, $payment);
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $payment->invoice_id ?: __('Payment').' #'.$payment->getKey() }}</b>
            <span>{{ collect([$payment->order?->order_number ? __('Order').' '.$payment->order->order_number : null, $payment->created_at?->localFormat('d M Y, H:i')])->filter()->implode(' · ') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $tone }}">{{ $status }}</span>
    </div>

    <div class="zz-cl-line">
        <span class="zz-cl-chip">{{ MoneyFormatter::screenCurrency((float) $payment->amount) }}</span>
        <span>{{ $purpose }}</span>
    </div>

    <div class="zz-cl-meta">
        <span>{{ $gateway }}</span>
        @if ($payment->payment_method)
            <span>{{ $payment->payment_method }}</span>
        @endif
        @if ($payment->transaction_id)
            <span>{{ $payment->transaction_id }}</span>
        @endif
    </div>
</div>
