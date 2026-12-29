@php
    use App\Models\TransactionLedger;
    use App\Support\MoneyFormatter;

    $ledger = $record;
    $sign = $ledger->direction === 'in' ? '+' : '−';
@endphp

<div class="zz-account-ledger-card">
    <div class="zz-account-ledger-top">
        <div>
            <b>{{ \App\Support\LocalTime::date($ledger->transaction_date) }}</b>
            <small>{{ __(TransactionLedger::TYPES[$ledger->type] ?? $ledger->type) }}</small>
        </div>
        <span class="zz-account-ledger-amount {{ $ledger->direction === 'in' ? 'is-in' : 'is-out' }}">
            {{ $sign }} {{ MoneyFormatter::screenCurrency((float) $ledger->amount, 'BDT') }}
        </span>
    </div>
    <div class="zz-account-ledger-meta">
        <span class="zz-account-ledger-chip">{{ __(TransactionLedger::DIRECTIONS[$ledger->direction] ?? $ledger->direction) }}</span>
        @if ($ledger->note)
            <span>{{ TransactionLedger::noteForScreen($ledger->note) }}</span>
        @endif
    </div>
</div>
