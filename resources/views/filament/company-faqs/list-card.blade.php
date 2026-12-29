@php
    use Illuminate\Support\Str;

    $faq = $record;
    $answer = filled($faq->answer) ? Str::limit((string) $faq->answer, 180) : null;
    $keywords = collect(explode(',', (string) $faq->keywords))
        ->map(fn (string $keyword): string => trim($keyword))
        ->filter()
        ->take(4);
@endphp

<div class="zz-faq-card">
    <div class="zz-faq-card-top">
        <div class="zz-faq-card-media">
            <x-filament::icon icon="heroicon-o-question-mark-circle" class="h-5 w-5" />
        </div>

        <div class="zz-faq-card-identity">
            <b>{{ $faq->question }}</b>
            @if ($answer)
                <span>{{ $answer }}</span>
            @endif
        </div>

        <span @class(['zz-faq-card-status', 'is-inactive' => ! $faq->is_active])>
            {{ $faq->is_active ? __('Active') : __('Inactive') }}
        </span>
    </div>

    @if ($keywords->isNotEmpty())
        <div class="zz-faq-card-chips">
            @foreach ($keywords as $keyword)
                <span class="zz-faq-card-chip">{{ $keyword }}</span>
            @endforeach
        </div>
    @endif

    <div class="zz-faq-card-meta">
        @if ($faq->updated_at)
            <span>{{ __('Updated') }} {{ \App\Support\BanglaDigits::localize($faq->updated_at->diffForHumans()) }}</span>
        @endif
        @if ($faq->trashed())
            <span>{{ __('Moved to trash at') }} {{ \App\Support\LocalTime::dateTime($faq->deleted_at) }}</span>
        @endif
    </div>
</div>
