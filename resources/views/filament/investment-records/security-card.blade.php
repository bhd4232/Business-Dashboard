@php
    use App\Models\InvestorSecurityInstrument;
    use App\Support\MoneyFormatter;

    $instrument = $record;
    $status = $instrument->cheque_status;
    $statusLabel = __(InvestorSecurityInstrument::CHEQUE_STATUSES[$status] ?? (string) $status);
    $statusTone = match ($status) {
        'cashed' => 'is-ok',
        'returned' => 'is-warn',
        default => '',
    };
@endphp

<div class="zz-security-card zz-pr-card">
    <div class="zz-pr-card-top">
        <div class="zz-pr-card-identity">
            <b>{{ $instrument->cheque_number ?: __('Security instrument') }}</b>
            <span>{{ collect([$instrument->cheque_bank_name, $instrument->cheque_branch])->filter()->implode(' · ') ?: __('Security cheque') }}</span>
        </div>
        <span class="zz-pr-card-chip {{ $statusTone }}">{{ $statusLabel }}</span>
    </div>

    @if (filled($instrument->cheque_amount))
        <div class="zz-pr-card-money">{{ MoneyFormatter::screenCurrency((float) $instrument->cheque_amount, 'BDT') }}</div>
    @endif

    <div class="zz-pr-card-meta">
        @if ($instrument->guarantor_name)
            <span>{{ __('Guarantor') }} {{ $instrument->guarantor_name }}</span>
        @endif
        @if ($instrument->contract_reference)
            <span>{{ $instrument->contract_reference }}</span>
        @endif
        <span>{{ $instrument->contract_document_path ? __('Uploaded') : __('Not uploaded') }}</span>
    </div>
</div>
