@php
    use App\Support\StorefrontCategoryIcons;

    $category = $getLivewire()->getRecord();
    $iconLabel = StorefrontCategoryIcons::label($category->icon) ?: __('Category initial');
@endphp

<div class="zz-pv">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-tag" class="zz-pd-hi" />
            {{ __('Category details') }}
        </h3>
        <dl class="zz-pd-kv">
            <div><dt>{{ __('Slug') }}</dt><dd>{{ $category->slug }}</dd></div>
            <div><dt>{{ __('Icon fallback') }}</dt><dd>{{ $iconLabel }}</dd></div>
            <div><dt>{{ __('Tagline') }}</dt><dd>{{ $category->tagline ?: '—' }}</dd></div>
        </dl>
        <h3 class="zz-pd-h zz-category-note-heading">
            <x-filament::icon icon="heroicon-o-document-text" class="zz-pd-hi" />
            {{ __('Description') }}
        </h3>
        @if ($category->description)
            <p class="zz-pv-notetext">{{ $category->description }}</p>
        @else
            <p class="zz-pd-empty">{{ __('No description.') }}</p>
        @endif
    </section>
</div>
