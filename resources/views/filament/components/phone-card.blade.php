{{-- One row as a card on a phone; the fields are described in App\Filament\Support\PhoneCardColumn. --}}
@php
    $meta = array_values(array_filter($card['meta'] ?? [], fn ($value): bool => filled($value)));
    $badge = $card['badge'] ?? null;
    $aside = $card['aside'] ?? null;
@endphp

<x-record-card :title="$card['title'] ?? null" :phone="$card['phone'] ?? null" :sub="$card['sub'] ?? null" :image="$card['image'] ?? null" :in-link="true">
    @if (filled($badge) || filled($aside))
        <x-slot:aside>
            @if (filled($badge))
                <x-filament::badge :color="$card['badgeColor'] ?? 'gray'">{{ $badge }}</x-filament::badge>
            @endif
            @if (filled($aside))
                <span>{{ $aside }}</span>
            @endif
        </x-slot:aside>
    @endif

    @if (filled($card['body'] ?? null))
        <div class="zz-rcard-body">{{ $card['body'] }}</div>
    @endif

    @if ($meta !== [])
        <div class="zz-rcard-meta">
            @foreach ($meta as $value)
                <span>{{ $value }}</span>
            @endforeach
        </div>
    @endif

    @if (filled($card['note'] ?? null))
        <div class="zz-rcard-note">{{ $card['note'] }}</div>
    @endif
</x-record-card>
