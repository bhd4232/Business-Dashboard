@php
    use App\Support\CompanyMedia;

    $slide = $record;
    $imageUrl = CompanyMedia::publicUrl($slide->image, $slide);
@endphp

<div class="zz-slide-cover {{ $imageUrl ? '' : 'is-empty' }}">
    @if ($imageUrl)
        <img src="{{ $imageUrl }}" alt="{{ $slide->heading ?: __('Hero slide') }}" loading="lazy" decoding="async">
    @else
        <x-filament::icon icon="heroicon-o-photo" class="h-4 w-4" />
    @endif
</div>
