@php
    $cards = \App\Support\ModuleGuard::run(
        'Purchases list cards',
        fn () => \App\Filament\Resources\Purchases\Support\PurchaseListData::cards(),
        [],
    );
@endphp

@if ($cards !== [])
    <div class="zz-pv zz-ol-cards">
        @foreach ($cards as $card)
            <div class="zz-ol-card zz-ol-card-{{ $card['tone'] }}">
                <span class="zz-ol-card-label">{{ $card['label'] }}</span>
                <span class="zz-ol-card-value">{{ $card['value'] }}</span>
                <span class="zz-ol-card-note">{{ $card['note'] }}</span>
            </div>
        @endforeach
    </div>
@endif
