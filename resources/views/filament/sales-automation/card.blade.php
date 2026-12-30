@php
    use Illuminate\Support\Str;

    $run = $record;
    $name = $run->conversation?->profileDisplayName() ?? '—';
    $initials = (function (string $name): string {
        $name = trim($name);
        if ($name === '' || $name === '—') return '?';
        if (preg_match('/^\+?[\d\s-]+$/', $name)) return '#';
        $parts = preg_split('/\s+/', $name) ?: [];
        return mb_strtoupper(mb_substr($parts[0] ?? '', 0, 1).mb_substr($parts[1] ?? '', 0, 1));
    })($name);
@endphp

<div class="zz-sales-run-card">
    <div class="zz-sales-run-head">
        <span class="zz-sales-run-avatar" aria-hidden="true">{{ $initials }}</span>
        <div class="zz-sales-run-identity">
            <b>{{ $name }}</b>
            <span>{{ $run->created_at ? \App\Support\LocalTime::dateTime($run->created_at) : '—' }}</span>
        </div>
        <span class="zz-sales-run-status is-{{ $run->status }}">{{ __((string) str_replace('_', ' ', ucfirst((string) $run->status))) }}</span>
    </div>
    @if ($run->reason)
        <p class="zz-sales-run-reason">{{ Str::limit(\App\Models\ConversationModeEvent::noteForScreen($run->reason), 160) }}</p>
    @endif
    <div class="zz-sales-run-meta">
        @if ($run->model) <span>{{ $run->model }}</span> @endif
        @if ($run->estimated_cost_usd !== null) <span>${{ \App\Support\BanglaDigits::numberFormat((float) $run->estimated_cost_usd, 4) }}</span> @endif
        @if ($run->input_tokens !== null || $run->output_tokens !== null) <span>{{ __(':in in / :out out', ['in' => \App\Support\BanglaDigits::numberFormat((int) $run->input_tokens), 'out' => \App\Support\BanglaDigits::numberFormat((int) $run->output_tokens)]) }}</span> @endif
        @if ($run->duration_ms !== null) <span>{{ \App\Support\BanglaDigits::numberFormat((int) $run->duration_ms) }} ms</span> @endif
    </div>
</div>
