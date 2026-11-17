@php
    use App\Models\Broadcast;

    $broadcast = $record;
    $tone = match ($broadcast->status) {
        'completed' => 'ok',
        'failed' => 'bad',
        'queued', 'sending' => 'warn',
        default => 'plain',
    };
@endphp

<div class="zz-broadcast-card">
    <div class="zz-broadcast-card-top">
        <div class="zz-broadcast-card-identity">
            <b>{{ $broadcast->name }}</b>
            <span>{{ $broadcast->created_at?->format('d M Y') }} · {{ $broadcast->creator?->name ?: __('No creator') }}</span>
        </div>
        <span class="zz-broadcast-card-status zz-broadcast-card-status-{{ $tone }}">{{ __(Broadcast::STATUSES[$broadcast->status] ?? $broadcast->status) }}</span>
    </div>

    <div class="zz-broadcast-card-party">
        <span>{{ $broadcast->audience_type === Broadcast::MESSENGER_AUDIENCE ? __('Recent Messenger chats') : __(Broadcast::AUDIENCE_TYPES[$broadcast->audience_type] ?? $broadcast->audience_type) }}</span>
        <span>· {{ __(Broadcast::CHANNELS[$broadcast->channel] ?? $broadcast->channel) }}</span>
    </div>

    <div class="zz-broadcast-card-meta">
        <span class="zz-broadcast-card-chip">{{ __('Recipients') }} {{ number_format($broadcast->recipients_count) }}</span>
        <span class="zz-broadcast-card-chip">{{ __(':sent sent', ['sent' => $broadcast->sent_count]) }}</span>
        @if ($broadcast->failed_count > 0)
            <span class="zz-broadcast-card-chip is-bad">{{ __(':failed failed', ['failed' => $broadcast->failed_count]) }}</span>
        @endif
    </div>
</div>
