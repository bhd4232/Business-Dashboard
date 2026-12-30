@php
    use App\Filament\Pages\NeedsAttention;
    use Illuminate\Support\Str;

    $item = $record;
    $name = $item->conversation?->profileDisplayName() ?? $item->lead?->name ?? '—';
    $reason = $item->reason ? __(\App\Models\Conversation::HANDOVER_REASONS[$item->reason] ?? $item->reason) : '—';
    $waitTone = $item->isOverdue() ? 'is-late' : ($item->first_response_at ? 'is-answered' : 'is-open');
    $handler = NeedsAttention::handlerName($item);
@endphp

<div class="zz-attention-card">
    <div class="zz-attention-card-head">
        <div class="zz-attention-identity">
            <b>{{ $name }}</b>
            <span>{{ __('Opened :time', ['time' => NeedsAttention::openedText($item)]) }}</span>
        </div>

        <span class="zz-attention-wait {{ $waitTone }}">{{ NeedsAttention::waitText($item) }}</span>
    </div>

    <div class="zz-attention-reason">
        <b>{{ $reason }}</b>
        @if (filled($item->note))
            <span>{{ Str::limit(\App\Models\ConversationModeEvent::noteForScreen($item->note), 160) }}</span>
        @endif
    </div>

    @if ($item->isOverdue() || $item->firstResponder || $handler || $item->resolved_at)
        <div class="zz-attention-meta">
            @if ($item->isOverdue())
                <span class="zz-attention-late">{{ __('Late') }}</span>
            @endif
            @if ($item->firstResponder)
                <span>{{ __('Answered by :name', ['name' => $item->firstResponder->name]) }}</span>
            @endif
            @if ($handler)
                <span>{{ __('Handled by :name', ['name' => $handler]) }}</span>
            @endif
            @if ($item->resolved_at)
                <span>{{ __('Outcome') }}: {{ __(\App\Models\AttentionItem::OUTCOMES[$item->outcome] ?? $item->outcome ?? '—') }}</span>
            @endif
        </div>
    @endif
</div>
