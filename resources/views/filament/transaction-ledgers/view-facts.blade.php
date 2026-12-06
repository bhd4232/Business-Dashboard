@php
    use App\Models\TransactionLedger;
    use App\Support\MoneyFormatter;

    $ledger = $getLivewire()->getRecord();
    $sign = $ledger->direction === 'in' ? '+' : '−';
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Amount') }}</span>
        <b>{{ $sign }} {{ MoneyFormatter::currency((float) $ledger->amount, 'BDT') }}</b>
        <small>{{ __(TransactionLedger::DIRECTIONS[$ledger->direction] ?? $ledger->direction) }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Account') }}</span>
        <b>{{ $ledger->account?->name ?: '—' }}</b>
        <small>{{ __('Money account') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Date') }}</span>
        <b>{{ $ledger->transaction_date?->format('d M Y') ?: '—' }}</b>
        <small>{{ __('Transaction date') }}</small>
    </div>
    <div class="zz-pd-fact">
        <span>{{ __('Type') }}</span>
        <b>{{ __(TransactionLedger::TYPES[$ledger->type] ?? $ledger->type) }}</b>
        <small>{{ __('Ledger entry') }}</small>
    </div>
</div>
