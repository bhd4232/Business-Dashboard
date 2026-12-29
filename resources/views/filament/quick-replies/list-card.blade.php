@php
    use Illuminate\Support\Str;

    $reply = $record;
    $body = filled($reply->body) ? Str::limit((string) $reply->body, 180) : null;
@endphp

<div class="zz-quick-reply-card">
    <div class="zz-quick-reply-card-top">
        <div class="zz-quick-reply-card-media">
            <x-filament::icon icon="heroicon-o-bookmark" class="h-5 w-5" />
        </div>

        <div class="zz-quick-reply-card-identity">
            <b>{{ $reply->shortcut }}</b>
            @if ($body)
                <span>{{ $body }}</span>
            @endif
        </div>

        <span @class(['zz-quick-reply-card-status', 'is-inactive' => ! $reply->is_active])>
            {{ $reply->is_active ? __('Active') : __('Inactive') }}
        </span>
    </div>

    <div class="zz-quick-reply-card-meta">
        @if ($reply->updated_at)
            <span>{{ __('Updated') }} {{ \App\Support\BanglaDigits::localize($reply->updated_at->diffForHumans()) }}</span>
        @endif
        @if ($reply->trashed())
            <span>{{ __('Moved to trash at') }} {{ \App\Support\LocalTime::dateTime($reply->deleted_at) }}</span>
        @endif
    </div>
</div>
