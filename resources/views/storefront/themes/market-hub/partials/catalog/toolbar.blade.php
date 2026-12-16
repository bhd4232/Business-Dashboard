{{--
    Market Hub catalog toolbar: the product count and the sort form. The form is the default catalog's GET form:
    field "sort" (select#sort, submits on change), the search term kept as hidden "q", plus any active stock / price
    filter so sorting never drops it.
    Variables: $products (paginator), $search, $sort, $filters (StorefrontListingFilters), $sortOptions,
    $sortAction (?string: form action, null = the current URL).
--}}
@php
    $priceValue = fn (?float $price) => $price === null ? '' : rtrim(rtrim(number_format($price, 2, '.', ''), '0'), '.');
    $keptFields = array_filter([
        'q' => $search,
        'in_stock' => $filters->inStock ? '1' : null,
        'min_price' => $priceValue($filters->minPrice),
        'max_price' => $priceValue($filters->maxPrice),
    ], fn ($value) => $value !== null && $value !== '');
@endphp
<div class="mh-toolbar" data-mh-toolbar>
    <p class="mh-toolbar-count" aria-live="polite">{{ trans_choice(':count product|:count products', $products->total(), ['count' => $products->total()]) }}</p>
    <form class="mh-sort" method="GET" @if ($sortAction ?? null) action="{{ $sortAction }}" @endif>
        @foreach ($keptFields as $name => $value)
            <input type="hidden" name="{{ $name }}" value="{{ $value }}">
        @endforeach
        <label class="mh-sort-label" for="sort">{{ __('Sort by') }}</label>
        <span class="mh-select-wrap">
            <select id="sort" name="sort" class="mh-select" onchange="this.form.submit()">
                @foreach ($sortOptions as $value => $label)
                    <option value="{{ $value }}" @selected($sort === $value)>{{ $label }}</option>
                @endforeach
            </select>
            <svg class="mh-select-caret" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg>
        </span>
        <noscript><button class="mh-btn mh-btn-outline" type="submit">{{ __('Sort') }}</button></noscript>
    </form>
</div>
