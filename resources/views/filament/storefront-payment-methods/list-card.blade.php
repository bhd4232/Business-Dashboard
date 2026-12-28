@php
    use App\Models\StorefrontPaymentMethod;
    use Illuminate\Support\Str;

    $method = $record;
    $type = __(StorefrontPaymentMethod::TYPES[$method->type] ?? (string) $method->type);
    $icon = match ($method->type) {
        StorefrontPaymentMethod::TYPE_COD => 'heroicon-o-banknotes',
        StorefrontPaymentMethod::TYPE_ONLINE_GATEWAY => 'heroicon-o-credit-card',
        default => 'heroicon-o-device-phone-mobile',
    };
    $instructions = filled($method->instructions) ? Str::limit((string) $method->instructions, 160) : null;
@endphp

<div class="zz-payment-method-card">
    <div class="zz-payment-method-card-top">
        <div class="zz-payment-method-card-media">
            <x-filament::icon :icon="$icon" class="h-5 w-5" />
        </div>

        <div class="zz-payment-method-card-identity">
            <b>{{ $method->name }}</b>
            @if ($method->account_number)
                <span>{{ $method->account_number }}</span>
            @endif
        </div>

        <span @class(['zz-payment-method-card-status', 'is-inactive' => ! $method->is_active])>
            {{ $method->is_active ? __('Active') : __('Inactive') }}
        </span>
    </div>

    <div class="zz-payment-method-card-chips">
        <span class="zz-payment-method-card-chip">{{ $type }}</span>
        @if ($method->company && app(\App\Services\CompanyContext::class)->isAllCompanies())
            <span class="zz-payment-method-card-chip">{{ $method->company->name }}</span>
        @endif
        <span class="zz-payment-method-card-chip">{{ __('Sort order') }}: {{ \App\Support\BanglaDigits::numberFormat($method->sort_order) }}</span>
    </div>

    @if ($instructions)
        <p class="zz-payment-method-card-instructions">{{ $instructions }}</p>
    @endif

    <div class="zz-payment-method-card-meta">
        @if ($method->updated_at)
            <span>{{ __('Updated') }} {{ \App\Support\BanglaDigits::localize($method->updated_at->diffForHumans()) }}</span>
        @endif
        @if ($method->trashed())
            <span>{{ __('Moved to trash at') }} {{ $method->deleted_at?->localFormat(\App\Support\LocalTime::dateTimeFormat()) }}</span>
        @endif
    </div>
</div>
