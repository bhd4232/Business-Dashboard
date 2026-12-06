@php
    $tone = $record->is_active ? 'ok' : 'plain';
@endphp

<div class="zz-ad-account-card">
    <div class="zz-ad-account-card-top">
        <div class="zz-ad-account-card-identity">
            <b>{{ $record->name }}</b>
            <span>{{ $record->currency ?: __('No currency set') }}@if ($record->is_default) · {{ __('Default') }} @endif</span>
        </div>
        <span class="zz-ad-account-card-status zz-ad-account-card-status-{{ $tone }}">{{ $record->is_active ? __('Active') : __('Inactive') }}</span>
    </div>

    <div class="zz-ad-account-card-meta">
        @if ($record->is_default)
            <span class="zz-ad-account-card-chip">{{ __('Default') }}</span>
        @endif
        <span class="zz-ad-account-card-chip">{{ __('Last sync') }} {{ $record->last_synced_at?->format('d M Y H:i') ?: __('Never') }}</span>
        @if (($record->sync_failure_count ?? 0) > 0)
            <span class="zz-ad-account-card-chip is-bad">{{ __('Sync failures') }} {{ $record->sync_failure_count }}</span>
        @endif
        @if ($record->ai_daily_budget_max)
            <span class="zz-ad-account-card-chip">{{ __('AI budget max') }} {{ \App\Support\MoneyFormatter::currency((float) $record->ai_daily_budget_max, $record->currency ?: 'USD') }}</span>
        @endif
    </div>

    @if ($record->last_sync_error)
        <p class="zz-ad-account-card-error">{{ \Illuminate\Support\Str::limit($record->last_sync_error, 120) }}</p>
    @endif

    @if ($record->trashed())
        <div class="zz-ad-account-card-trash">{{ __('Moved to trash at') }} {{ $record->deleted_at?->format('d M Y H:i') }}</div>
    @endif
</div>
