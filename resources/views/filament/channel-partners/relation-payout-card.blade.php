@php
    use App\Support\MoneyFormatter;
@endphp

<div class="zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $record->settlement?->project?->project_code ?: '—' }}</b>
            <span>{{ $record->settlement?->project?->name ?: '—' }}</span>
        </div>
        <span class="zz-pr-card-amount">{{ MoneyFormatter::screenCurrency((float) $record->amount, 'BDT') }}</span>
    </div>
    <div class="zz-pr-card-meta">
        <span class="zz-pr-card-chip {{ $record->payment_status === 'paid' ? 'is-ok' : '' }}">{{ $record->payment_status === 'paid' ? __('Paid') : __('Pending') }}</span>
        @if ($record->paid_at)
            <span>{{ __('Paid at') }} {{ $record->paid_at->localFormat('d M Y') }}</span>
        @endif
        @if ($record->voucher?->voucher_number)
            <span>{{ __('Voucher') }} {{ $record->voucher->voucher_number }}</span>
        @endif
    </div>
</div>
