@php
    use App\Models\SupplierPayment;

    $payment = $getLivewire()->getRecord();
@endphp

<div class="zz-pv">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-document-text" class="zz-pd-hi" />
            {{ __('Payment details') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Supplier') }}</dt><dd>{{ $payment->supplier?->name ?: '—' }}</dd></div>
            <div><dt>{{ __('Pay From Account') }}</dt><dd>{{ $payment->account?->name ?: '—' }}</dd></div>
            <div><dt>{{ __('Method') }}</dt><dd>{{ __(SupplierPayment::METHODS[$payment->method] ?? $payment->method) }}</dd></div>
            <div><dt>{{ __('Reference') }}</dt><dd>{{ $payment->reference ?: '—' }}</dd></div>
            <div><dt>{{ __('Payment number') }}</dt><dd>{{ $payment->payment_number }}</dd></div>
            <div><dt>{{ __('Cash into the supplier account') }}</dt><dd>{{ $payment->for_supplier_account ? __('Yes') : __('No') }}</dd></div>
        </dl>
        <h3 class="zz-pd-h zz-payment-note-heading">
            <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="zz-pd-hi" />
            {{ __('Note') }}
        </h3>
        @if ($payment->note)
            <p class="zz-pv-notetext">{{ $payment->note }}</p>
        @else
            <p class="zz-pd-empty">{{ __('No note.') }}</p>
        @endif
    </section>
</div>
