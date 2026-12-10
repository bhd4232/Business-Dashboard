@php
    $category = $getLivewire()->getRecord();
@endphp

<div class="zz-pv">
    <section class="zz-pd-card">
        <h3 class="zz-pd-h">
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
