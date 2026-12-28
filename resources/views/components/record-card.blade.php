{{-- The phone card of a list row, shared by the redesigned list pages (their page has the class zz-card-list-page):
     a name, under it the phone number (it calls) or a short line, something short at the right, then the page's own
     lines (zz-rcard-body, zz-rcard-meta, zz-rcard-note). --}}
{{-- in-link: the card sits inside the row's link, where a second <a> would break the markup, so the number is a
     span that calls when tapped. --}}
@props(['title' => null, 'phone' => null, 'sub' => null, 'aside' => null, 'image' => null, 'inLink' => false])

<div {{ $attributes->class(['zz-rcard']) }}>
    <div class="zz-rcard-head">
        @if (filled($image))
            <img src="{{ $image }}" alt="" loading="lazy" class="zz-rcard-image">
        @endif
        <div class="zz-rcard-identity">
            @if (filled($title))
                <b>{{ $title }}</b>
            @endif
            @if (filled($phone))
                @if ($inLink)
                    <span class="zz-rcard-call" role="link" x-data x-on:click.prevent.stop="window.location.href = @js('tel:'.$phone)">{{ $phone }}</span>
                @else
                    <a href="tel:{{ $phone }}">{{ $phone }}</a>
                @endif
            @endif
            @if (filled($sub))
                <span>{{ $sub }}</span>
            @endif
        </div>
        @if (filled($aside))
            <div class="zz-rcard-aside">{{ $aside }}</div>
        @endif
    </div>
    {{ $slot }}
</div>
