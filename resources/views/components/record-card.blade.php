{{-- The phone card of a list row, shared by the redesigned list pages (their page has the class zz-card-list-page):
     a name, under it the phone number (it calls) or a short line, something short at the right, then the page's own
     lines (zz-rcard-body, zz-rcard-meta, zz-rcard-note). --}}
@props(['title' => null, 'phone' => null, 'sub' => null, 'aside' => null])

<div {{ $attributes->class(['zz-rcard']) }}>
    <div class="zz-rcard-head">
        <div class="zz-rcard-identity">
            @if (filled($title))
                <b>{{ $title }}</b>
            @endif
            @if (filled($phone))
                <a href="tel:{{ $phone }}">{{ $phone }}</a>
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
