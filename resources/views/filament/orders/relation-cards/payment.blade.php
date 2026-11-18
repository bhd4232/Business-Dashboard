@php
    use App\Models\OrderPayment;
    use App\Support\MoneyFormatter;
    use Illuminate\Support\Carbon;

    $type = OrderPayment::TYPES[$record->type] ?? str($record->type)->headline()->toString();
    $method = $record->account?->name
        ?? OrderPayment::METHODS[$record->method]
        ?? str($record->method)->headline()->toString();
    $paidAt = $record->paid_at ? Carbon::parse($record->paid_at)->localFormat('d M Y') : '—';
@endphp

<div class="zz-ov-ledger-row">
    <div class="zz-ov-ledger-line">
        <div class="zz-ov-ledger-left">
            <span class="zz-ov-chip {{ $record->type === OrderPayment::TYPE_ADVANCE ? 'zz-ov-chip-pri' : '' }}">{{ $type }}</span>
        </div>
        <span class="zz-ov-ledger-amount">{{ MoneyFormatter::screenCurrency($record->amount, 'BDT') }}</span>
    </div>

    <div class="zz-ov-ledger-meta">
        {{ $method }} · {{ $paidAt }} · {{ $record->receivedBy?->name ?? __('System') }}
    </div>

    @if (filled($record->note))
        <div class="zz-ov-ledger-note">{{ $record->note }}</div>
    @endif
</div>
