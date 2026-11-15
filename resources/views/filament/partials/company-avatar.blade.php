{{-- The company favicon in a circle; the initial is only a fallback when no favicon is set. --}}
<span {{ $attributes->class(['zz-company-avatar', 'is-all' => $all ?? false]) }}>
    @if ($all ?? false)
        <x-filament::icon icon="heroicon-o-squares-2x2" class="h-5 w-5" />
    @elseif (filled($favicon ?? null))
        <img src="{{ $favicon }}" alt="" loading="lazy">
    @else
        {{ $initial ?? '?' }}
    @endif
</span>
