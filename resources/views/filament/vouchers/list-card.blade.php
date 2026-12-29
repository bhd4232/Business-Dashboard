@php
    use App\Filament\Resources\Vouchers\VoucherResource;
    use App\Models\Voucher;
    use App\Support\MoneyFormatter;
    $voucher = $record;
    $statusLabel = __(Voucher::STATUSES[$voucher->status] ?? ucfirst((string) $voucher->status));
    $statusTone = match ($voucher->status) {
        Voucher::STATUS_APPROVED => 'ok',
        Voucher::STATUS_REJECTED, Voucher::STATUS_CANCELLED => 'bad',
        Voucher::STATUS_VERIFIED => 'info',
        default => 'warn',
    };
    $typeLabel = __(Voucher::TYPES[$voucher->type] ?? ucfirst((string) $voucher->type));
@endphp

<a href="{{ VoucherResource::getUrl('view', ['record' => $voucher]) }}" wire:navigate class="zz-voucher-card-link">
<div class="zz-voucher-card">
    <div class="zz-voucher-card-top">
        <div class="zz-voucher-card-identity">
            <b>{{ $voucher->voucher_number }}</b>
            <span>{{ $voucher->created_at?->localFormat('d M Y') }} @if ($voucher->submitter) · {{ $voucher->submitter->name }} @endif</span>
        </div>
        <span class="zz-voucher-card-status zz-voucher-card-status-{{ $statusTone }}">{{ $statusLabel }}</span>
    </div>

    <div class="zz-voucher-card-meta">
        <span class="zz-voucher-card-chip">{{ $typeLabel }}</span>
        @if ($voucher->transaction_type)
            <span class="zz-voucher-card-chip">{{ __(Voucher::TRANSACTION_TYPES[$voucher->transaction_type] ?? $voucher->transaction_type) }}</span>
        @endif
    </div>

    <div class="zz-voucher-card-money">
        <b>{{ MoneyFormatter::screenCurrency((float) $voucher->amount, 'BDT') }}</b>
        <span>{{ $voucher->account?->name ?: '—' }}</span>
    </div>
</div>
</a>
