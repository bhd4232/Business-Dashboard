{{-- A customer's labels (ChatLabelService::chips()). `limit` shortens the list in narrow places. --}}
@props(['chips' => [], 'limit' => null, 'size' => 'sm'])

@if ($chips !== [])
    @php
        $shown = $limit ? array_slice($chips, 0, $limit) : $chips;
        $more = count($chips) - count($shown);
    @endphp
    <span {{ $attributes->class(['flex flex-wrap items-center gap-1']) }}>
        @foreach ($shown as $chip)
            <x-filament::badge
                :color="\App\Models\ChatLabel::palette($chip['color'])"
                :size="$size"
                :icon="match ($chip['source']) { 'phone' => 'heroicon-m-device-phone-mobile', 'auto' => 'heroicon-m-sparkles', default => null }"
                :tooltip="match ($chip['source']) { 'phone' => __('From the phone (WhatsApp Business)'), 'auto' => __('Automatic label'), default => null }"
            >
                {{ $chip['name'] }}
            </x-filament::badge>
        @endforeach
        @if ($more > 0)
            <x-filament::badge color="gray" :size="$size">+{{ \App\Support\BanglaDigits::number($more) }}</x-filament::badge>
        @endif
    </span>
@endif
