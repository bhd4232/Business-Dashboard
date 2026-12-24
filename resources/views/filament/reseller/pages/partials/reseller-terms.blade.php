{{-- The pop-up behind "terms and conditions" on the application form: the rules the company writes in Reseller Settings. --}}
<x-filament::modal id="reseller-terms" width="2xl" :heading="__('Reseller terms and conditions')">
    <ol class="list-decimal space-y-3 ps-5 text-sm leading-6 text-gray-800 dark:text-gray-200" data-reseller-terms>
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
        <x-filament::button color="gray" x-on:click="$dispatch('close-modal', { id: 'reseller-terms' })">{{ __('Close') }}</x-filament::button>
    </x-slot>
</x-filament::modal>
