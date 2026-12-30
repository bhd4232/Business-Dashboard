@php
    use App\Models\OrderCost;
    use App\Support\MoneyFormatter;

    $head = __(OrderCost::HEADS[$record->cost_head] ?? str($record->cost_head)->headline()->toString());
@endphp

<div class="zz-ov-ledger-row">
    <div class="zz-ov-ledger-line">
        <div class="zz-ov-ledger-left">
            <span class="zz-ov-chip zz-ov-chip-warn">{{ $head }}</span>
        </div>
        <span class="zz-ov-ledger-amount">{{ MoneyFormatter::screenCurrency($record->amount, 'BDT') }}</span>
    </div>

    @if (filled($record->note))
        <div class="zz-ov-ledger-meta">{{ \App\Support\SystemText::forScreen($record->note) }}</div>
    @endif

    <div class="zz-ov-ledger-note">
        {{ __('Updated :date', ['date' => $record->updated_at?->localFormat('d M Y') ?? '—']) }}
    </div>
</div>
