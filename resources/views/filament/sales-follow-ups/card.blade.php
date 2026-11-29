@php
    use Illuminate\Support\Str;

    $followUp = $record;
    $name = $followUp->conversation?->profileDisplayName() ?? '—';
    $initials = (function (string $name): string {
        $name = trim($name);
        if ($name === '' || $name === '—') return '?';
        if (preg_match('/^\+?[\d\s-]+$/', $name)) return '#';
        $parts = preg_split('/\s+/', $name) ?: [];
        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    })($name);
@endphp

<div class="zz-sales-followup-card">
    <div class="zz-sales-followup-head">
        <span class="zz-sales-followup-avatar" aria-hidden="true">{{ $initials }}</span>
        <div class="zz-sales-followup-identity">
            <b>{{ $name }}</b>
            <span>{{ __('Due') }} {{ $followUp->due_at?->format('d M, H:i') ?? '—' }}</span>
        </div>
        <span class="zz-sales-followup-status is-{{ $followUp->status }}">{{ __(ucfirst((string) $followUp->status)) }}</span>
    </div>
    <div class="zz-sales-followup-meta">
        <span>{{ __('Trigger') }}: {{ $followUp->event_key }}</span>
        <span>{{ __(':count reminders done', ['count' => $followUp->step]) }}</span>
        @if ($followUp->sent_at) <span>{{ __('Sent') }} {{ $followUp->sent_at->format('d M, H:i') }}</span> @endif
    </div>
    @if ($followUp->reason)
        <p class="zz-sales-followup-reason">{{ Str::limit($followUp->reason, 150) }}</p>
    @endif
</div>
