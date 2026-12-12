@props([
    'icon' => 'heroicon-o-adjustments-horizontal',
    'eyebrow' => __('Settings'),
    'title',
    'description' => null,
    'chips' => [],
])

<section {{ $attributes->class(['zz-set-hero']) }}>
    <div class="zz-set-hero-id">
        <span class="zz-set-hero-icon" aria-hidden="true">
            <x-filament::icon :icon="$icon" />
        </span>

        <div class="zz-set-hero-copy">
            <span class="zz-set-kicker">{{ $eyebrow }}</span>
            <h2>{{ $title }}</h2>

            @if (filled($description))
                <p>{{ $description }}</p>
            @endif

            @if ($chips !== [])
                <div class="zz-set-chips">
                    @foreach ($chips as $chip)
                        <span class="zz-set-chip is-{{ $chip['tone'] ?? 'neutral' }}">{{ $chip['label'] }}</span>
                    @endforeach
                </div>
            @endif
        </div>
    </div>

    @if (! $slot->isEmpty())
        <div class="zz-set-hero-side">
            {{ $slot }}
        </div>
    @endif
</section>
