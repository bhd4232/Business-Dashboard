{{--
    Market Hub section heading: a title and an optional "View all" link on the right (DESIGN.md §3).
    Variables:
      $title     string (required), already translated / admin text.
      $url       ?string, optional: the "View all" link; no link is drawn without it.
      $urlLabel  ?string, optional: the link text (default __('View all')).
      $id        ?string, optional: id of the <h2> (use it for the section's aria-labelledby).
      $tag       ?string, optional: heading tag, default 'h2'.
      $aside     ?string (HTML), optional: extra content placed between the title and the link (e.g. a countdown).
--}}
@php
    $headingTag = in_array($tag ?? 'h2', ['h1', 'h2', 'h3'], true) ? ($tag ?? 'h2') : 'h2';
@endphp
<div class="mb-5 flex flex-wrap items-center justify-between gap-x-6 gap-y-3 lg:mb-8" data-mh-section-heading>
    <div class="flex min-w-0 flex-wrap items-center gap-x-6 gap-y-3">
        <{{ $headingTag }} class="mh-section-title" @if ($id ?? null) id="{{ $id }}" @endif>{{ $title }}</{{ $headingTag }}>
        @if (filled($aside ?? null))
            {!! $aside !!}
        @endif
    </div>
    @if ($url ?? null)
        <a class="mh-view-all" href="{{ $url }}">
            {{ $urlLabel ?? __('View all') }}
            <svg class="h-4 w-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25"><path stroke-linecap="round" stroke-linejoin="round" d="m9 6 6 6-6 6"/></svg>
        </a>
    @endif
</div>
