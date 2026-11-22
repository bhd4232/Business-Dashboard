@php
    use Illuminate\Support\Str;

    $event = $record;
    $name = $event->conversation?->profileDisplayName() ?? '—';
    $question = $this->questionFor($event);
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

<div class="zz-unanswered-card">
    <div class="zz-unanswered-head">
        <span class="zz-unanswered-avatar" aria-hidden="true">{{ $initials }}</span>
        <div class="zz-unanswered-identity">
            <b>{{ $name }}</b>
            <span>{{ __('Time :time', ['time' => $event->created_at?->format('d M, H:i') ?? '—']) }}</span>
        </div>
    </div>

    <div class="zz-unanswered-question">
        <span>{{ __('Customer asked') }}</span>
        <b>{{ $question ? Str::limit($question, 220) : '—' }}</b>
    </div>

    @if (filled($event->note))
        <div class="zz-unanswered-note">
            <span>{{ __('Why the AI handed over') }}</span>
            <p>{{ Str::limit($event->note, 160) }}</p>
        </div>
    @endif
</div>
