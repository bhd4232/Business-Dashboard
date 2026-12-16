{{--
    Market Hub pagination (Laravel pagination view): pill page numbers with previous / next arrows.
    Used as $products->links('storefront.themes.market-hub.partials.catalog.pagination').
--}}
@if ($paginator->hasPages())
    <nav class="mh-pagination" role="navigation" aria-label="{{ __('Pagination') }}" data-mh-pagination>
        @if ($paginator->onFirstPage())
            <span class="mh-page-link is-disabled" aria-disabled="true" aria-label="{{ __('Previous page') }}">
                <svg class="h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg>
            </span>
        @else
            <a class="mh-page-link" href="{{ $paginator->previousPageUrl() }}" rel="prev" aria-label="{{ __('Previous page') }}">
                <svg class="h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg>
            </a>
        @endif

        <ul class="mh-pagination-pages">
            @foreach ($elements as $element)
                @if (is_string($element))
                    <li><span class="mh-page-link is-gap" aria-hidden="true">{{ $element }}</span></li>
                @endif

                @if (is_array($element))
                    @foreach ($element as $page => $url)
                        <li class="{{ $page === $paginator->currentPage() || abs($page - $paginator->currentPage()) <= 1 || $page === 1 || $page === $paginator->lastPage() ? '' : 'max-sm:hidden' }}">
                            @if ($page === $paginator->currentPage())
                                <span class="mh-page-link is-current" aria-current="page">{{ $page }}</span>
                            @else
                                <a class="mh-page-link" href="{{ $url }}" aria-label="{{ __('Go to page :page', ['page' => $page]) }}">{{ $page }}</a>
                            @endif
                        </li>
                    @endforeach
                @endif
            @endforeach
        </ul>

        @if ($paginator->hasMorePages())
            <a class="mh-page-link" href="{{ $paginator->nextPageUrl() }}" rel="next" aria-label="{{ __('Next page') }}">
                <svg class="h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg>
            </a>
        @else
            <span class="mh-page-link is-disabled" aria-disabled="true" aria-label="{{ __('Next page') }}">
                <svg class="h-5 w-5" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg>
            </span>
        @endif
    </nav>
@endif
