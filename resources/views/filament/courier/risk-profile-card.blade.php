@php
    use App\Models\CustomerRiskProfile;
    use App\Support\Lang;

    $profile = $record;
    $level = __(Lang::map(CustomerRiskProfile::LEVELS)[$profile->risk_level] ?? str($profile->risk_level)->headline()->toString());
    $tone = match ($profile->risk_level) {
        CustomerRiskProfile::LEVEL_LOW => 'ok',
        CustomerRiskProfile::LEVEL_MEDIUM => 'warn',
        CustomerRiskProfile::LEVEL_HIGH, CustomerRiskProfile::LEVEL_BLACKLISTED => 'bad',
        default => 'plain',
    };
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $profile->customer?->name ?: __('Customer') }}</b>
            <span>{{ $profile->phone ?: '—' }} · {{ $profile->evaluated_at?->format('d M Y') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $tone }}">{{ $level }}</span>
    </div>

    <div class="zz-cl-facts">
        <div class="zz-cl-fact">
            <span>{{ __('Risk score') }}</span>
            <b @class(['is-bad' => $tone === 'bad', 'is-warn' => $tone === 'warn', 'is-ok' => $tone === 'ok'])>{{ (int) $profile->risk_score }}</b>
        </div>
        <div class="zz-cl-fact">
            <span>{{ __('Courier Orders') }}</span>
            <b>{{ number_format((int) $profile->total_courier_orders) }}</b>
        </div>
        <div class="zz-cl-fact">
            <span>{{ __('Success') }}</span>
            <b>{{ number_format((float) $profile->success_ratio, 1) }}%</b>
        </div>
        <div class="zz-cl-fact">
            <span>{{ __('Returns') }}</span>
            <b>{{ number_format((float) $profile->return_ratio, 1) }}%</b>
        </div>
        <div class="zz-cl-fact">
            <span>{{ __('Cancelled') }}</span>
            <b>{{ number_format((float) $profile->cancel_ratio, 1) }}%</b>
        </div>
    </div>
</div>
