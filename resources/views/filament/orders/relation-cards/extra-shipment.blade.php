@php
    use App\Models\OrderExtraShipment;
    use App\Support\MoneyFormatter;

    $reason = __(OrderExtraShipment::REASONS[$record->reason] ?? $record->reason);
    $paidBy = __(OrderExtraShipment::PAID_BY[$record->charge_paid_by] ?? $record->charge_paid_by);
    $proofCount = count($record->proofs ?? []);
@endphp

<div class="zz-ov-ledger-row">
    <div class="zz-ov-ledger-line">
        <div class="zz-ov-ledger-left">
            <span class="zz-ov-chip zz-ov-chip-ok">{{ $reason }}</span>
        </div>
        @if ((float) $record->delivery_charge > 0)
            <span class="zz-ov-ledger-amount">{{ MoneyFormatter::screenCurrency($record->delivery_charge, 'BDT') }}</span>
        @endif
    </div>

    <div class="zz-ov-ledger-meta">
        {{ $record->itemsText() }}
        @if ($record->sent_on)
            · {{ $record->sent_on->localFormat('d M Y') }}
        @endif
        @if ((float) $record->delivery_charge > 0)
            · {{ $paidBy }}
        @endif
    </div>

    @if (filled($record->tracking_id) || $proofCount > 0)
        <div class="zz-ov-ledger-note">
            @if (filled($record->tracking_id))
                {{ __('Tracking ID') }}: {{ $record->tracking_id }}
            @endif
            @if (filled($record->tracking_id) && $proofCount > 0)
                ·
            @endif
            {{ __('Proof') }}: {{ $proofCount }}
        </div>
    @endif

    @if (filled($record->note))
        <div class="zz-ov-ledger-note">{{ $record->note }}</div>
    @endif
</div>
