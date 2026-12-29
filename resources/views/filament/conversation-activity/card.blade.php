@php
    use Illuminate\Support\Str;

    $event = $record;
    $name = $event->conversation?->profileDisplayName() ?? '—';
    $initials = (function (string $name): string {
        $name = trim($name);
        if ($name === '' || $name === '—') {
            return '?';
        }
        if (preg_match('/^\+?[\d\s-]+$/', $name)) {
            return '#';
        }
        $parts = preg_split('/\s+/', $name) ?: [];

        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    })($name);
@endphp

<div class="zz-activity-card">
    <div class="zz-activity-head">
        <span class="zz-activity-avatar" aria-hidden="true">{{ $initials }}</span>
        <div class="zz-activity-identity">
            <b>{{ $name }}</b>
            <span>{{ \App\Support\LocalTime::dateTime($event->created_at, '—') }}</span>
        </div>
        <span class="zz-activity-change">{{ \App\Filament\Pages\ConversationActivity::modeLabel($event->from_mode) }} → {{ \App\Filament\Pages\ConversationActivity::modeLabel($event->to_mode) }}</span>
    </div>

    <div class="zz-activity-meta">
        <span class="zz-activity-source">{{ __(\App\Models\ConversationModeEvent::SOURCES[$event->source] ?? $event->source) }}</span>
        @if ($event->revert_at)
            <span>{{ __('Back to AI at') }}: {{ \App\Support\LocalTime::dateTime($event->revert_at) }}</span>
        @endif
        @if ($event->user)
            <span>{{ __('By') }}: {{ $event->user->name }}</span>
        @endif
    </div>

    @if ($event->reason)
        <div class="zz-activity-reason">
            <b>{{ __(\App\Models\Conversation::HANDOVER_REASONS[$event->reason] ?? $event->reason) }}</b>
            @if ($event->note)
                <span>{{ Str::limit(\App\Models\ConversationModeEvent::noteForScreen($event->note), 160) }}</span>
            @endif
        </div>
    @endif
</div>
