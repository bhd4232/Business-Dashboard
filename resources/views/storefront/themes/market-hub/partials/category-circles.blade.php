{{--
    Market Hub "Popular categories" row (DESIGN.md §3 item 4): grey circles with the category image (else its icon,
    else its first letter) and the name below; scrolls sideways when the row is wider than the screen.
    Variables:
      $categories   Collection of App\Models\Category (required). Nothing is drawn when it is empty.
      $company      App\Models\Company (required, for image URLs).
      $previewSlug  ?string, optional.
      $title        ?string, optional heading (default __('Popular categories')); pass false for no heading.
      $viewAllUrl   ?string, optional "View all" link (e.g. the catalog URL).
    Links go to the store-scoped category page (StorefrontUrl, so a reseller store stays in the store).
--}}
@php
    $circleCategories = collect($categories ?? [])->values();
    $circleTitle = ($title ?? null) === false ? null : (($title ?? null) ?: __('Popular categories'));
@endphp
@if ($circleCategories->isNotEmpty())
    <section class="mh-section" aria-labelledby="mh-categories-title" data-mh-categories>
        <div class="mh-container">
            @if ($circleTitle)
                @include('storefront.themes.market-hub.partials.section-heading', ['title' => $circleTitle, 'url' => $viewAllUrl ?? null, 'urlLabel' => null, 'id' => 'mh-categories-title', 'tag' => 'h2', 'aside' => null])
            @else
                <h2 class="sr-only" id="mh-categories-title">{{ __('Categories') }}</h2>
            @endif
            <div class="mh-scroll-x -mx-[var(--mh-gutter)] px-[var(--mh-gutter)] pb-1">
                <ul class="mh-categories" data-count="{{ $circleCategories->count() }}" style="scroll-snap-type: x proximity;">
                    @foreach ($circleCategories as $circleCategory)
                        <li class="min-w-0">
                            <a class="mh-category" href="{{ \App\Support\StorefrontUrl::route('categories.show', [$circleCategory->slug], $previewSlug ?? null) }}">
                                <span class="mh-category-circle">
                                    @if ($circleCategory->image)
                                        <img src="{{ \App\Support\CompanyMedia::publicUrl($circleCategory->image, $company) }}" alt="" width="110" height="110" loading="lazy" decoding="async">
                                    @elseif ($circleCategory->icon)
                                        @include('storefront.partials.category-icon', ['icon' => $circleCategory->icon, 'iconClass' => 'h-8 w-8 lg:h-10 lg:w-10'])
                                    @else
                                        <span class="text-2xl font-semibold" aria-hidden="true">{{ mb_strtoupper(mb_substr($circleCategory->name, 0, 1)) }}</span>
                                    @endif
                                </span>
                                <span class="mh-category-name">{{ $circleCategory->name }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>
    </section>
@endif
