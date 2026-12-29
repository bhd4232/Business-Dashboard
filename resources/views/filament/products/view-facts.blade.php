@php
    $d = \App\Filament\Resources\Products\Support\ProductViewData::for($getLivewire()->getRecord());
@endphp

<div class="zz-pv zz-pd-facts">
    <div class="zz-pd-fact">
        <span>{{ __('Sale price') }}</span>
        <b>{{ $d['salePrice'] }}</b>
        <small>{{ __('Customer price') }}</small>
    </div>
    @if ($d['canSeeCost'])
    <div class="zz-pd-fact">
        <span>{{ __('Cost price') }}</span>
        <b>{{ $d['costPrice'] }}</b>
        <small>{{ __('Purchase cost') }}</small>
    </div>
    @endif
    <div class="zz-pd-fact {{ $d['isLowStock'] ? 'is-low' : '' }}">
        <span>{{ __('Stock') }}</span>
        <b>{{ \App\Support\BanglaDigits::localize((string) $d['stock']) }}</b>
        <small>{{ __('Reorder at :count', ['count' => \App\Support\BanglaDigits::localize((string) $d['reorderLevel'])]) }}</small>
    </div>
    @if ($d['canSeeCost'])
    <div class="zz-pd-fact">
        <span>{{ __('Stock value') }}</span>
        <b>{{ $d['stockValue'] }}</b>
        <small>{{ __('Cost × stock') }}</small>
    </div>
    @endif
</div>
