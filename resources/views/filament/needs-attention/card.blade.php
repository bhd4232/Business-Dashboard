@php
    use Illuminate\Support\Str;

    $item = $record;
    $name = $item->conversation?->profileDisplayName() ?? $item->lead?->name ?? '—';
    $reason = $item->reason ? __(\App\Models\Conversation::HANDOVER_REASONS[$item->reason] ?? $item->reason) : '—';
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
    $waitTone = $item->isOverdue() ? 'is-late' : ($item->first_response_at ? 'is-answered' : 'is-open');
@endphp

<div class="zz-attention-card">
    <div class="zz-attention-card-head">
        <span class="zz-attention-avatar" aria-hidden="true">{{ $initials }}</span>

        <div class="zz-attention-identity">
            <b>{{ $name }}</b>
            <span>{{ __('Opened :time', ['time' => $item->opened_at?->format('d M, H:i') ?? '—']) }}</span>
        </div>

        <span class="zz-attention-wait {{ $waitTone }}">{{ __(':minutes min', ['minutes' => $item->waitMinutes()]) }}</span>
    </div>

    <div class="zz-attention-reason">
        <b>{{ $reason }}</b>
        @if (filled($item->note))
            <span>{{ Str::limit($item->note, 160) }}</span>
        @endif
    </div>

    <div class="zz-attention-meta">
        <span>{{ __('First reply') }}: {{ $item->first_response_at?->format('d M, H:i') ?? '—' }}@if ($item->firstResponder) · {{ $item->firstResponder->name }}@endif</span>
        <span>{{ __('Handled by') }}: {{ $item->conversation?->assignedUser?->name ?? '—' }}</span>
        @if ($item->resolved_at)
            <span>{{ __('Outcome') }}: {{ __(\App\Models\AttentionItem::OUTCOMES[$item->outcome] ?? $item->outcome ?? '—') }}</span>
        @else
            <span>{{ __('Still open') }}</span>
        @endif
        @if ($item->isOverdue())
            <span class="zz-attention-late">{{ __('Late') }}</span>
        @endif
    </div>
</div>
