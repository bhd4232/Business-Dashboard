{{-- The pop-up behind the terms words on the application form (ResellerTerms). --}}
<x-filament::modal :id="$id" width="2xl" :heading="$heading">
    <ol class="list-decimal space-y-3 ps-5 text-sm leading-6 text-gray-800 dark:text-gray-200" data-terms="{{ $id }}">
        @foreach ($rules as $rule)
            <li>
                <p class="break-words font-semibold">{{ $rule['title'] }}</p>
                @if (filled($rule['body'] ?? null))
                    <p class="whitespace-pre-line break-words">{{ $rule['body'] }}</p>
                @endif
            </li>
        @endforeach
    </ol>

    <x-slot name="footer">
        <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: '{{ $id }}' })">{{ __('Close') }}</x-filament::button>
    </x-slot>
</x-filament::modal>
