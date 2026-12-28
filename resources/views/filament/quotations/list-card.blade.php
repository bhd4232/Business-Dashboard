@php
    use App\Filament\Resources\Quotations\QuotationResource;
    use App\Models\Quotation;
    use App\Support\MoneyFormatter;
    $quotation = $record;
    $status = Quotation::STATUSES[$quotation->status] ?? ucfirst((string) $quotation->status);
    $tone = match ($quotation->status) {
        'sent' => 'info',
        'accepted' => 'ok',
        'rejected', 'expired' => 'bad',
        default => 'warn',
    };
    $party = $quotation->customer?->name ?: ($quotation->lead?->name ?: __('No customer or lead'));
    $days = $quotation->valid_until ? (int) today()->diffInDays($quotation->valid_until, false) : null;
    $items = trans_choice(':count item|:count items', (int) ($quotation->items_count ?? 0), ['count' => \App\Support\BanglaDigits::number((int) ($quotation->items_count ?? 0))]);
@endphp

<div class="zz-quotation-card">
    <div class="zz-quotation-card-top">
        <div class="zz-quotation-card-identity">
            <b>{{ $quotation->quotation_number }}</b>
            <span>{{ $quotation->created_at?->localFormat('d M Y') }} · {{ $items }}</span>
        </div>
        @if ($quotation->trashed())
            <span class="zz-quotation-card-status zz-quotation-card-status-bad">{{ __('Deleted') }}</span>
        @else
            <span class="zz-quotation-card-status zz-quotation-card-status-{{ $tone }}">{{ __($status) }}</span>
        @endif
    </div>

    <div class="zz-quotation-card-party">
        <span>{{ $party }}</span>
        @if ($quotation->customer?->phone)
            <span>· {{ $quotation->customer->phone }}</span>
        @elseif ($quotation->lead?->phone)
            <span>· {{ $quotation->lead->phone }}</span>
        @endif
    </div>

    <div class="zz-quotation-card-meta">
        @if ($quotation->valid_until)
            <span @class(['zz-quotation-card-chip', 'is-bad' => $days !== null && $days < 0, 'is-warn' => $days !== null && $days >= 0 && $days <= 7])>
                {{ __('Valid until') }}: {{ $quotation->valid_until->localFormat('d M Y') }}
            </span>
        @endif
        @if ($quotation->trashed() && $quotation->deleted_at)
            <span class="zz-quotation-card-chip">{{ __('Deleted') }}: {{ $quotation->deleted_at->localFormat('d M Y') }}</span>
        @endif
    </div>

    <div class="zz-quotation-card-money">
        <b>{{ MoneyFormatter::screenCurrency((float) $quotation->total_amount, 'BDT') }}</b>
        <span>{{ __('After discount') }}</span>
    </div>
</div>
