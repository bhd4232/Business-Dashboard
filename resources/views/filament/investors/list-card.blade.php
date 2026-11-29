@php
    use App\Models\Investor;
    use App\Support\MoneyFormatter;

    $status = match ($record->investmentStatus()) {
        Investor::STATUS_WITHDRAWN => __('Withdrawn'),
        Investor::STATUS_ACTIVE => __('Active'),
        Investor::STATUS_PENDING => __('Waiting for the money'),
        default => __('No investment'),
    };
    $statusTone = match ($record->investmentStatus()) {
        Investor::STATUS_WITHDRAWN => 'plain',
        Investor::STATUS_ACTIVE => 'ok',
        default => 'warn',
    };
    $kycTone = match ($record->kyc_status) {
        Investor::KYC_VERIFIED => 'ok',
        Investor::KYC_REJECTED => 'bad',
        Investor::KYC_PENDING => 'warn',
        default => 'plain',
    };
@endphp

<div class="zz-investor-card">
    <div class="zz-investor-card-top">
        <div class="zz-investor-card-identity">
            <b>{{ $record->name }}</b>
            <span>{{ $record->phone ?: '—' }}@if ($record->display_name) · {{ $record->display_name }} @endif</span>
        </div>
        <span class="zz-investor-card-status zz-investor-card-status-{{ $statusTone }}">{{ $status }}</span>
    </div>

    <div class="zz-investor-card-meta">
        <span class="zz-investor-card-chip {{ $kycTone === 'bad' ? 'is-bad' : ($kycTone === 'warn' ? 'is-warn' : '') }}">{{ __('KYC') }} {{ Investor::kycStatusLabel($record->kyc_status) }}</span>
        @if ($record->channelPartner?->name)
            <span class="zz-investor-card-chip">{{ $record->channelPartner->name }}</span>
        @else
            <span class="zz-investor-card-chip">{{ __('Direct') }}</span>
        @endif
        <span class="zz-investor-card-chip">{{ MoneyFormatter::currency((float) ($record->investments_sum_amount ?? 0), 'BDT') }} {{ __('invested') }}</span>
    </div>

    @if ($record->investments->isNotEmpty())
        <div class="zz-investor-card-projects">
            {{ $record->investments->map(fn ($investment): ?string => $investment->project?->project_code ?: $investment->project?->name)->filter()->unique()->implode(' · ') }}
        </div>
    @endif
</div>
