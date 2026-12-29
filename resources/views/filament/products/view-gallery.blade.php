@php
    $d = \App\Filament\Resources\Products\Support\ProductViewData::for($getLivewire()->getRecord());
@endphp

@if ($d['gallery'] !== [])
    <div class="zz-pv zz-pd-card">
        <h3 class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-photo" class="zz-pd-hi" />
            {{ __('Product media') }}
            <span class="zz-pd-count">{{ \App\Support\BanglaDigits::localize((string) count($d['gallery'])) }}</span>
        </h3>
        <div class="zz-pd-gallery">
            @foreach ($d['gallery'] as $image)
                <a href="{{ $image }}" target="_blank" rel="noopener" class="zz-pd-shot">
                    <img src="{{ $image }}" alt="{{ __('Product photo') }} {{ $loop->iteration }}" loading="lazy">
                </a>
            @endforeach
        </div>
    </div>
@endif
