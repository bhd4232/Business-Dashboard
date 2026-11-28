@php
    use App\Models\OrderSample;

    $how = __(OrderSample::HANDED_OVER[$record->handed_over] ?? $record->handed_over);
@endphp

<div class="zz-ov-ledger-row">
    <div class="zz-ov-ledger-line">
        <div class="zz-ov-ledger-left">
            <span class="zz-ov-chip zz-ov-chip-ok">{{ $how }}</span>
        </div>
        <span class="zz-ov-ledger-meta">{{ $record->given_on?->localFormat('d M Y') }}</span>
    </div>

    <div class="zz-ov-ledger-meta">{{ $record->itemsText() }}</div>

    @if (filled($record->taken_by))
        <div class="zz-ov-ledger-note">{{ __('Taken by') }}: {{ $record->taken_by }}</div>
    @endif

    @if (filled($record->note))
        <div class="zz-ov-ledger-note">{{ $record->note }}</div>
    @endif
</div>
