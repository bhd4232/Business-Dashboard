@php
    use App\Models\TransactionLedger;
    use App\Support\MoneyFormatter;

    $ledger = $getLivewire()->getRecord();
    $sign = $ledger->direction === 'in' ? '+' : '−';
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-ledger-media">
        <x-filament::icon icon="heroicon-o-clipboard-document-list" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ __('Transaction ledger') }}</p>
        <h2>{{ __(TransactionLedger::TYPES[$ledger->type] ?? $ledger->type) }}</h2>
        <p class="zz-pd-sub">{{ $ledger->account?->name ?: __('No account') }} · {{ \App\Support\LocalTime::date($ledger->transaction_date, '—') }}</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip zz-pd-chip-{{ $ledger->direction === 'in' ? 'ok' : 'bad' }}">{{ __(TransactionLedger::DIRECTIONS[$ledger->direction] ?? $ledger->direction) }}</span>
            <span class="zz-pd-chip">{{ $sign }} {{ MoneyFormatter::screenCurrency((float) $ledger->amount, 'BDT') }}</span>
        </div>
    </div>
</div>
