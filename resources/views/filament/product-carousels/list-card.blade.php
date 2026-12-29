@php
    $carousel = $record;
@endphp

<div class="zz-carousel-card">
    <div class="zz-carousel-card-top">
        <div class="zz-carousel-card-media">
            <x-filament::icon icon="heroicon-o-rectangle-group" class="h-5 w-5" />
        </div>
        <div class="zz-carousel-card-identity">
            <b>{{ $carousel->title }}</b>
            @if ($carousel->subtitle)
                <span>{{ $carousel->subtitle }}</span>
            @endif
            @if ($carousel->company && app(\App\Services\CompanyContext::class)->isAllCompanies())
                <span>{{ $carousel->company->name }}</span>
            @endif
        </div>
        <span class="zz-carousel-card-status {{ $carousel->is_active ? 'is-ok' : 'is-plain' }}">{{ $carousel->is_active ? __('Active') : __('Inactive') }}</span>
    </div>

    <div class="zz-carousel-card-meta">
        <span>{{ __('Products') }} <b>{{ \App\Support\BanglaDigits::numberFormat($carousel->products_count) }}</b></span>
        <span>{{ __('Sort order') }} <b>{{ \App\Support\BanglaDigits::numberFormat($carousel->sort_order) }}</b></span>
    </div>

    @if ($carousel->trashed())
        <div class="zz-carousel-card-trash">{{ __('Moved to trash at') }} {{ $carousel->deleted_at?->localFormat(\App\Support\LocalTime::dateTimeFormat()) }}</div>
    @endif
</div>
