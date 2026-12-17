{{--
    Market Hub home: "Popular searches" (DESIGN.md §3 item 8): grey pill chips, one per category, each opening the
    store-scoped category page. Nothing is drawn without categories.
    Variables: $categories (Collection of App\Models\Category), $previewSlug (?string).
    Marker: [data-mh-popular-searches].
--}}
@php
    $searchCategories = collect($categories ?? [])->values();
@endphp

@if ($searchCategories->isNotEmpty())
    <section class="mh-section" aria-labelledby="mh-popular-searches-title" data-mh-popular-searches>
        <div class="mh-container">
            <h2 class="mh-section-title mb-5 lg:mb-10" id="mh-popular-searches-title">{{ __('Popular searches') }}</h2>
            <ul class="mh-home-chips">
                @foreach ($searchCategories as $searchCategory)
                    <li>
                        <a class="mh-chip mh-chip-soft" href="{{ \App\Support\StorefrontUrl::route('categories.show', [$searchCategory->slug], $previewSlug ?? null) }}">{{ $searchCategory->name }}</a>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
