@php
    $d = \App\Filament\Resources\Products\Support\ProductViewData::for($getLivewire()->getRecord());
@endphp

<details class="zz-pv zz-pd-fold" @if ($d['description'] !== '') open @endif>
    <summary>
        <span class="zz-pd-h">
            <x-filament::icon icon="heroicon-o-document-text" class="zz-pd-hi" />
            {{ __('Description') }}
        </span>
        <x-filament::icon icon="heroicon-o-chevron-down" class="zz-pd-fold-chevron" />
    </summary>
    <div class="zz-pd-fold-body">
        @if ($d['description'] !== '')
            <div class="zz-pd-description">{{ $d['description'] }}</div>
        @else
            <p class="zz-pd-empty">{{ __('No description.') }}</p>
        @endif
    </div>
</details>
