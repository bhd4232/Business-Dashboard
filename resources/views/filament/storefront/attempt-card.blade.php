@php
    use App\Models\StorefrontCheckoutAttempt;
    use App\Support\MoneyFormatter;

    $attempt = $record;
    $outcome = \App\Filament\Resources\StorefrontCheckoutAttempts\StorefrontCheckoutAttemptResource::outcomeLabels()[$attempt->outcome] ?? ucfirst((string) $attempt->outcome);
    $tone = match ($attempt->outcome) {
        StorefrontCheckoutAttempt::OUTCOME_ACCEPTED => 'ok',
        StorefrontCheckoutAttempt::OUTCOME_BLOCKED => 'bad',
        StorefrontCheckoutAttempt::OUTCOME_OBSERVED => 'warn',
        StorefrontCheckoutAttempt::OUTCOME_PENDING_PAYMENT => 'info',
        default => 'plain',
    };
    $signals = is_array($attempt->violations)
        ? collect($attempt->violations)->keys()->map(fn (string $key): string => \App\Filament\Resources\StorefrontCheckoutAttempts\StorefrontCheckoutAttemptResource::signalLabel($key))
        : collect();
@endphp

<div class="zz-cl-card">
    <div class="zz-cl-top">
        <div class="zz-cl-identity">
            <b>{{ $attempt->phone_mask ?: __('Attempt') }}</b>
            <span>{{ collect([$attempt->created_at?->localFormat('d M Y, H:i'), $attempt->ip_mask])->filter()->implode(' · ') ?: '—' }}</span>
        </div>
        <span class="zz-cl-status is-{{ $tone }}">{{ $outcome }}</span>
    </div>

    <div class="zz-cl-line">
        <span class="zz-cl-chip">{{ MoneyFormatter::screenCurrency((float) $attempt->cart_total) }}</span>
        @if ($attempt->required_advance > 0)
            <span>{{ __('Required advance') }} {{ MoneyFormatter::screenCurrency((float) $attempt->required_advance) }}</span>
        @endif
        @if ($attempt->order?->order_number)
            <span>{{ __('Order') }} {{ $attempt->order->order_number }}</span>
        @endif
    </div>

    @if ($signals->isNotEmpty())
        <div class="zz-cl-meta">
            @foreach ($signals as $signal)
                <span>{{ $signal }}</span>
            @endforeach
        </div>
    @endif

    @if ($attempt->email_mask)
        <div class="zz-cl-meta">
            <span>{{ $attempt->email_mask }}</span>
            @if ($attempt->policy_mode)
                <span>{{ __('Mode') }}: {{ $attempt->policy_mode }}</span>
            @endif
        </div>
    @endif
</div>
