{{--
    Orders list, the four cards above the table (owner request 2026-11-06, design approved): what is waiting for a
    courier, what is on the road, what is still to collect and what came back this month. The numbers come from
    OrderListData::cards(). CSS: theme.css (.zz-ol-*, with the colour tokens of .zz-pv).
--}}
@php
    $cards = \App\Support\ModuleGuard::run('Orders list cards', fn () => \App\Filament\Resources\Orders\Support\OrderListData::cards(), []);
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
