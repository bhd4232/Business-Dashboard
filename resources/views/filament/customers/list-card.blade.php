@php
    use App\Models\Customer;
    use App\Models\CustomerRiskProfile;
    $balance = (float) $record->current_balance;
    $risk = $record->riskProfile?->risk_level;
    $riskLabel = $risk ? (CustomerRiskProfile::LEVELS[$risk] ?? __('Not checked')) : __('Not checked');
    $riskTone = match ($risk) {
        CustomerRiskProfile::LEVEL_LOW => 'ok',
        CustomerRiskProfile::LEVEL_MEDIUM => 'warn',
        CustomerRiskProfile::LEVEL_HIGH, CustomerRiskProfile::LEVEL_BLACKLISTED => 'bad',
        default => 'plain',
    };
@endphp

<div class="zz-customer-card">
    <div class="zz-customer-card-top">
        <div class="zz-customer-card-identity">
            <b>{{ $record->name }}</b>
            <span>
                {{ $record->phone ?: __('No phone') }}
                @if ($record->address) · {{ \Illuminate\Support\Str::limit($record->address, 60) }} @endif
            </span>
        </div>
        <span @class(['zz-customer-card-status', 'is-active' => $record->is_active])>
            {{ $record->is_active ? __('Active') : __('Inactive') }}
        </span>
    </div>

    <div class="zz-customer-card-meta">
        <span class="zz-customer-card-chip">{{ Customer::typeLabel($record->customer_type) ?: __('Type') }}</span>
        @if ($record->customer_source)
            <span class="zz-customer-card-chip">{{ Customer::sourceLabel($record->customer_source) }}</span>
        @endif
        <span class="zz-customer-card-chip zz-customer-card-risk-{{ $riskTone }}">{{ $riskLabel }}</span>
    </div>

    <div class="zz-customer-card-money">
        <b>৳ {{ number_format(abs($balance), 0) }}</b>
        <span class="{{ $balance > 0 ? 'is-due' : 'is-clear' }}">
            {{ $balance > 0 ? __('Due') : __('Paid in full') }}
        </span>
    </div>
</div>
