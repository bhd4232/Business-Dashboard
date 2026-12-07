@php
    use App\Models\SupplierAccountAdjustment;
    use App\Support\Lang;
    use App\Support\MoneyFormatter;

    $type = __(Lang::map(SupplierAccountAdjustment::TYPES)[$record->type] ?? $record->type);
    $tone = match ($record->type) {
        SupplierAccountAdjustment::TYPE_CASH => 'warn',
        SupplierAccountAdjustment::TYPE_SHIPPING => 'ok',
        SupplierAccountAdjustment::TYPE_AD_COST => 'bad',
        default => '',
    };
@endphp

<div class="zz-sae-card">
    <div class="zz-sae-card-top">
        <div class="zz-sae-card-identity">
            <b>{{ $record->supplier?->name ?: __('No supplier') }}</b>
            <span>{{ __('Entry date') }}: {{ $record->entry_date?->localFormat('d M Y') }}</span>
        </div>
        <span class="zz-sae-card-status {{ $tone ? 'zz-sae-card-status-'.$tone : '' }}">{{ $type }}</span>
    </div>

    <div class="zz-sae-card-meta">
        @if ($record->external_reference)
            <span class="zz-sae-card-chip">{{ $record->external_reference }}</span>
        @endif
        @if ($record->trashed())
            <span class="zz-sae-card-chip zz-sae-card-chip-bad">{{ __('Moved to trash') }}</span>
        @endif
    </div>

    @if ($record->note)
        <div class="zz-sae-card-note">{{ $record->note }}</div>
    @endif

    <div class="zz-sae-card-money">
        <b>{{ MoneyFormatter::currency((float) $record->amount, 'BDT') }}</b>
        <span>{{ __('Amount') }}</span>
    </div>
</div>
