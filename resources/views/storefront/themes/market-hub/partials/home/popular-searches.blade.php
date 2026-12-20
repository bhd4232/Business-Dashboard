{{--
    Market Hub home: "Trending search" (DESIGN.md §0 decision 6): grey pill chips. The words are what visitors searched
    most on this site (App\Models\StorefrontSearchTerm, admin can hide a word under Site → Website content → Trending
    searches); until there are searches the chips are the categories. Nothing is drawn without either.
    Variables: $items (list of ['label' => string, 'url' => string]).
    Marker: [data-mh-popular-searches].
--}}
@php
    $searchItems = collect($items ?? [])->values();
@endphp
@if ($searchItems->isNotEmpty())
    <section class="mh-section" aria-labelledby="mh-popular-searches-title" data-mh-popular-searches>
        <div class="mh-container">
            <h2 class="mh-section-title mb-5 lg:mb-10" id="mh-popular-searches-title">{{ __('Trending search') }}</h2>
            <ul class="mh-home-chips">
                @foreach ($searchItems as $searchItem)
                    <li>
                        <a class="mh-chip mh-chip-soft" href="{{ $searchItem['url'] }}">{{ $searchItem['label'] }}</a>
                    </li>
                @endforeach
            </ul>
        </div>
    </section>
@endif
