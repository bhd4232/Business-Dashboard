{{-- Four figure cards, two across on a phone (owner-approved boards). $stats: list of [label, value, note?, color?]; $hero: tint the first card. --}}
<div class="rp-stat-grid" data-reseller-stats>
    @foreach ($stats as $index => $stat)
        <div @class(['rp-stat', 'is-hero' => ($hero ?? true) && $index === 0])>
            <div class="rp-stat-label">{{ $stat['label'] }}</div>
            <div @class(['rp-stat-value', 'text-success-700 dark:text-success-400' => ($stat['color'] ?? null) === 'success', 'text-danger-600 dark:text-danger-400' => ($stat['color'] ?? null) === 'danger'])>{{ $stat['value'] }}</div>
            @if (filled($stat['note'] ?? null))
                <div class="rp-stat-note">{{ $stat['note'] }}</div>
            @endif
        </div>
    @endforeach
</div>
