@php
    use App\Models\MetaAdProposal;
    use App\Support\BanglaDigits;
    use App\Support\MoneyFormatter;

    $status = match ($record->status) {
        MetaAdProposal::STATUS_DRAFT => __('Draft'),
        MetaAdProposal::STATUS_LAUNCHED => __('Launched'),
        default => __(ucfirst((string) $record->status)),
    };
    $tone = match ($record->status) {
        MetaAdProposal::STATUS_DRAFT => 'warn',
        MetaAdProposal::STATUS_LAUNCHED => 'ok',
        default => 'plain',
    };
    $currency = $record->account?->currency ?? 'USD';
@endphp

<div class="zz-ai-proposal-card">
    <div class="zz-ai-proposal-top">
        <div class="zz-ai-proposal-identity">
            <b>{{ $record->product?->name ?: __('Product') }}</b>
            <span>{{ $record->headline ?: __('No headline') }}</span>
        </div>
        <span class="zz-ai-proposal-status zz-ai-proposal-status-{{ $tone }}">{{ $status }}</span>
    </div>

    @if ($record->is_recommended)
        <div class="zz-ai-proposal-recommended">{{ __('Recommended pick') }}</div>
    @endif

    <div class="zz-ai-proposal-meta">
        <span class="zz-ai-proposal-chip">{{ __('Daily budget') }} {{ MoneyFormatter::screenCurrency((float) $record->suggested_budget, $currency) }}</span>
        <span class="zz-ai-proposal-chip">{{ BanglaDigits::localize(__(':count days', ['count' => $record->suggested_duration_days ?: '—'])) }}</span>
        <span class="zz-ai-proposal-generated">{{ __('Generated') }} {{ $record->created_at ? BanglaDigits::localize($record->created_at->diffForHumans()) : '—' }}</span>
    </div>

    @if ($record->primary_text)
        <p class="zz-ai-proposal-text">{{ \Illuminate\Support\Str::limit($record->primary_text, 130) }}</p>
    @endif
</div>
