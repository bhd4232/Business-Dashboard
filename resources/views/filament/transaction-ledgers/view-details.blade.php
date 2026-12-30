@php
    use App\Models\TransactionLedger;

    $ledger = $getLivewire()->getRecord();
    $reference = \App\Support\RecordReference::label($ledger->reference_type, $ledger->reference_id);
@endphp

<div class="zz-pv">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-document-text" class="zz-pd-hi" />
            {{ __('Transaction details') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Type') }}</dt><dd>{{ __(TransactionLedger::TYPES[$ledger->type] ?? $ledger->type) }}</dd></div>
            <div><dt>{{ __('Account') }}</dt><dd>{{ $ledger->account?->name ?: '—' }}</dd></div>
            <div><dt>{{ __('Reference') }}</dt><dd>{{ $reference ?: '—' }}</dd></div>
            <div><dt>{{ __('Recorded') }}</dt><dd>{{ \App\Support\LocalTime::dateTime($ledger->created_at, '—') }}</dd></div>
        </dl>
        <h3 class="zz-pd-h zz-ledger-note-heading">
            <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="zz-pd-hi" />
            {{ __('Note') }}
        </h3>
        @if ($ledger->note)
            <p class="zz-pv-notetext">{{ TransactionLedger::noteForScreen($ledger->note) }}</p>
        @else
            <p class="zz-pd-empty">{{ __('No note.') }}</p>
        @endif
    </section>
</div>
