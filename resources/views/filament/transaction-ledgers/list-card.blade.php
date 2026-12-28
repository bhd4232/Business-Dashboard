@php
    use App\Models\TransactionLedger;
    use App\Support\MoneyFormatter;

    $sign = $record->direction === 'in' ? '+' : '−';
@endphp

<div class="zz-ledger-card">
    <div class="zz-ledger-card-top">
        <div class="zz-ledger-card-identity">
            <b>{{ \App\Support\LocalTime::date($record->transaction_date, '—') }}</b>
            <span>{{ __(TransactionLedger::TYPES[$record->type] ?? $record->type) }} · {{ $record->account?->name ?: __('No account') }}</span>
        </div>
        <span class="zz-ledger-card-amount {{ $record->direction === 'in' ? 'is-in' : 'is-out' }}">{{ $sign }} {{ MoneyFormatter::screenCurrency((float) $record->amount, 'BDT') }}</span>
    </div>

    <div class="zz-ledger-card-meta">
        <span class="zz-ledger-card-chip">{{ __(TransactionLedger::DIRECTIONS[$record->direction] ?? $record->direction) }}</span>
        @if ($record->note)
            <span>{{ TransactionLedger::noteForScreen($record->note) }}</span>
        @endif
    </div>
</div>
