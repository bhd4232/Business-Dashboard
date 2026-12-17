{{--
    A row of colour swatches bound to a form field (My Store → Store colour). $swatches is [value => ['label', 'hex']];
    every hex is checked again here so nothing but a #RRGGBB colour reaches the style attribute.
--}}
@php
    $statePath = $getStatePath();
    $isDisabled = $isDisabled();
    $swatches = collect($swatches ?? [])
        ->map(fn (array $swatch): ?array => ($hex = \App\Support\LogoPalette::normalise($swatch['hex'] ?? null)) ? ['label' => (string) ($swatch['label'] ?? $hex), 'hex' => $hex] : null)
        ->filter();
@endphp

<x-dynamic-component :component="$getFieldWrapperView()" :field="$field">
    @if ($swatches->isEmpty())
        {{-- info-tip:keep (live state: the logo has given no colours yet) --}}
        <div class="text-sm text-gray-500 dark:text-gray-400" data-colour-swatches-empty>{{ $emptyText ?? '' }}</div>
    @else
        <div
            x-data="{ state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$statePath}')") }} }"
            role="radiogroup"
            aria-label="{{ $getLabel() }}"
            class="flex flex-wrap gap-3"
            data-colour-swatches
        >
            @foreach ($swatches as $value => $swatch)
                <button
                    type="button"
                    role="radio"
                    @disabled($isDisabled)
                    x-on:click="state = @js((string) $value)"
                    x-bind:aria-checked="state === @js((string) $value) ? 'true' : 'false'"
                    x-bind:class="state === @js((string) $value) ? 'ring-2 ring-primary-600 dark:ring-primary-500' : 'ring-1 ring-gray-950/10 dark:ring-white/20'"
                    class="fi-btn fi-size-md flex items-center gap-2 rounded-lg bg-white px-3 py-2 text-sm font-medium text-gray-950 shadow-xs ring-1 ring-gray-950/10 dark:bg-white/5 dark:text-white dark:ring-white/20"
                    data-colour-swatch="{{ $value }}"
                >
                    <span class="h-5 w-5 shrink-0 rounded-full ring-1 ring-gray-950/10" style="background-color: {{ $swatch['hex'] }}" aria-hidden="true"></span>
                    <span>{{ $swatch['label'] }}</span>
                    <x-filament::icon
                        icon="heroicon-m-check"
                        class="h-4 w-4 text-primary-600 dark:text-primary-400"
                        x-show="state === {{ \Illuminate\Support\Js::from((string) $value) }}"
                        x-cloak
                    />
                </button>
            @endforeach
        </div>
    @endif
</x-dynamic-component>
