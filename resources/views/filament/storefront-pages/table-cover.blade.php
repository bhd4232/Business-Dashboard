@php
    use App\Support\CompanyMedia;

    $page = $record;
    $imageUrl = CompanyMedia::publicUrl($page->cover_image, $page);
@endphp

<div class="zz-page-cover {{ $imageUrl ? '' : 'is-empty' }}">
    @if ($imageUrl)
        <img src="{{ $imageUrl }}" alt="{{ $page->title }}" loading="lazy" decoding="async">
    @else
        <x-filament::icon icon="heroicon-o-document-text" class="h-4 w-4" />
    @endif
</div>
