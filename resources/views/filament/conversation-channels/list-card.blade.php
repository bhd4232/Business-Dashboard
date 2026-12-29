@php
    use App\Models\ConversationChannel;
    use Illuminate\Support\Str;

    $channel = $record;
    $status = $channel->diagnosticStatus();
    $provider = __(ConversationChannel::PROVIDERS[$channel->provider] ?? (string) $channel->provider);
    $tone = match ($status) {
        'Inbound confirmed', 'Connected' => 'ok',
        'Needs attention' => 'bad',
        'Configured', 'Verify callback', 'Subscribe app', 'Callback verified' => 'warn',
        default => 'plain',
    };
@endphp

<div class="zz-channel-card">
    <div class="zz-channel-card-top">
        <div class="zz-channel-card-media">
            <x-filament::icon icon="heroicon-o-signal" class="h-5 w-5" />
        </div>

        <div class="zz-channel-card-identity">
            <b>{{ $channel->display_name }}</b>
            <span>{{ $provider }}@if ($channel->company) · {{ $channel->company->name }}@endif</span>
            <span>{{ $channel->external_id }}</span>
        </div>

        <span @class(['zz-channel-card-status', 'is-inactive' => ! $channel->is_active])>
            {{ $channel->is_active ? __('Active') : __('Inactive') }}
        </span>
    </div>

    <div class="zz-channel-card-chips">
        <span @class([
            'zz-channel-card-chip',
            'is-ok' => $tone === 'ok',
            'is-warn' => $tone === 'warn',
            'is-bad' => $tone === 'bad',
        ])>{{ __($status) }}</span>
        <span class="zz-channel-card-chip">{{ __('Conversations') }}: {{ \App\Support\BanglaDigits::number((int) $channel->conversations_count) }}</span>
        @if ($channel->last_webhook_at)
            <span class="zz-channel-card-chip">{{ __('Last Webhook') }}: {{ \App\Support\BanglaDigits::localize($channel->last_webhook_at->diffForHumans()) }}</span>
        @endif
    </div>

    @if ($channel->last_error)
        <div class="zz-channel-card-error">{{ Str::limit(__((string) $channel->last_error), 140) }}</div>
    @endif

    @if ($channel->trashed())
        <div class="zz-channel-card-meta">{{ __('Moved to trash at') }} {{ \App\Support\LocalTime::dateTime($channel->deleted_at) }}</div>
    @endif
</div>
