@php
    use App\Models\Investor;

    $investor = $getLivewire()->getRecord();
    $status = match ($investor->investmentStatus()) {
        Investor::STATUS_WITHDRAWN => __('Withdrawn'),
        Investor::STATUS_ACTIVE => __('Active'),
        Investor::STATUS_PENDING => __('Waiting for the money'),
        default => __('No investment'),
    };
    $statusTone = match ($investor->investmentStatus()) {
        Investor::STATUS_WITHDRAWN => 'plain',
        Investor::STATUS_ACTIVE => 'ok',
        default => 'warn',
    };
    $kycTone = match ($investor->kyc_status) {
        Investor::KYC_VERIFIED => 'ok',
        Investor::KYC_REJECTED => 'bad',
        Investor::KYC_PENDING => 'warn',
        default => 'plain',
    };
@endphp

<div class="zz-pv zz-pd-head">
    <div class="zz-pd-media zz-investor-media zz-pd-media-icon">
        <x-filament::icon :icon="$investor->isCompany() ? 'heroicon-o-building-office-2' : 'heroicon-o-user-group'" class="h-8 w-8" />
    </div>
    <div class="zz-pd-id">
        <p class="zz-pd-kicker">{{ __('Investor') }} @if ($investor->display_name) · {{ $investor->display_name }} @endif</p>
        <h2>{{ $investor->name }}</h2>
        <p class="zz-pd-sub">{{ $investor->phone ?: '—' }}@if ($investor->email) · {{ $investor->email }} @endif</p>
        <div class="zz-pd-chips">
            <span class="zz-pd-chip">{{ Investor::typeLabel($investor->investor_type) }}</span>
            <span class="zz-pd-chip zz-pd-chip-{{ $statusTone }}">{{ $status }}</span>
            <span class="zz-pd-chip zz-pd-chip-{{ $kycTone }}">{{ __('KYC') }} {{ Investor::kycStatusLabel($investor->kyc_status) }}</span>
            <span class="zz-pd-chip">{{ $investor->channelPartner?->name ?: __('Direct') }}</span>
        </div>
    </div>
</div>
