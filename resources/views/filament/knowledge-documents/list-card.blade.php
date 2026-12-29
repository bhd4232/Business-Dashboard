@php
    use Illuminate\Support\Str;

    $document = $record;
    $excerpt = filled($document->content) ? Str::limit((string) $document->content, 180) : null;
@endphp

<div class="zz-knowledge-card">
    <div class="zz-knowledge-card-top">
        <div class="zz-knowledge-card-media">
            <x-filament::icon icon="heroicon-o-book-open" class="h-5 w-5" />
        </div>

        <div class="zz-knowledge-card-identity">
            <b>{{ $document->title }}</b>
            @if ($document->source_file)
                <span>{{ __('File') }}: {{ $document->source_file }}</span>
            @endif
            @if ($excerpt)
                <span>{{ $excerpt }}</span>
            @endif
        </div>

        <span class="zz-knowledge-card-status {{ $document->is_active ? 'is-ok' : 'is-inactive' }}">
            {{ $document->is_active ? __('Active') : __('Inactive') }}
        </span>
    </div>

    <div class="zz-knowledge-card-meta">
        @if ($document->updated_at)
            <span>{{ __('Updated') }} {{ \App\Support\BanglaDigits::localize($document->updated_at->diffForHumans()) }}</span>
        @endif
        @if ($document->trashed())
            <span>{{ __('Moved to trash at') }} {{ \App\Support\LocalTime::dateTime($document->deleted_at) }}</span>
        @endif
    </div>
</div>
