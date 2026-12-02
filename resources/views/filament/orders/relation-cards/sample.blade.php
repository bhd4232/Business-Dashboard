@php
    use App\Models\OrderSample;
    use App\Support\MoneyFormatter;

    $how = __(OrderSample::HANDED_OVER[$record->handed_over] ?? $record->handed_over);
    $charge = (float) $record->delivery_charge;
    $trackingLink = filled($record->tracking_link) && preg_match('#^https?://#i', $record->tracking_link) === 1 ? $record->tracking_link : null;
@endphp

<div class="zz-ov-ledger-row">
    <div class="zz-ov-ledger-line">
        <div class="zz-ov-ledger-left">
            <span class="zz-ov-chip zz-ov-chip-ok">{{ $how }}</span>
        </div>
        @if ((float) $record->goods_cost > 0)
            <span class="zz-ov-ledger-amount">{{ MoneyFormatter::screenCurrency($record->goods_cost, 'BDT') }}</span>
        @endif
    </div>

    <div class="zz-ov-ledger-meta">
        {{ $record->itemsText() }}
        @if ($record->given_on)
            · {{ $record->given_on->localFormat('d M Y') }}
        @endif
    </div>

    @if ($record->wasSent() && (filled($record->courier_name) || filled($record->tracking_id) || $trackingLink))
        <div class="zz-ov-ledger-note">
            @if (filled($record->courier_name)){{ __('Courier') }}: {{ $record->courier_name }}@endif
            @if (filled($record->tracking_id))
                @if (filled($record->courier_name)) · @endif{{ __('Tracking ID') }}: {{ $record->tracking_id }}
            @endif
            @if ($trackingLink)
                · <a href="{{ $trackingLink }}" target="_blank" rel="noopener noreferrer" class="underline">{{ __('Track') }}</a>
            @endif
        </div>
    @endif

    @if ($record->wasSent() && $charge > 0)
        <div class="zz-ov-ledger-note">
            {{ __(OrderSample::PAID_BY[$record->charge_paid_by] ?? $record->charge_paid_by) }}: {{ MoneyFormatter::screenCurrency($charge, 'BDT') }}
        </div>
    @endif

    @if (filled($record->taken_by))
        <div class="zz-ov-ledger-note">{{ __('Taken by') }}: {{ $record->taken_by }}</div>
    @endif

    @if (filled($record->note))
        <div class="zz-ov-ledger-note">{{ $record->note }}</div>
    @endif
</div>
