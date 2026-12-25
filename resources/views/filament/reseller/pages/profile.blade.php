@php
    $reseller = $this->reseller();
    $initials = \Illuminate\Support\Str::of($reseller->name)->trim()->explode(' ')->filter()->take(2)->map(fn (string $part): string => \Illuminate\Support\Str::of($part)->substr(0, 1)->upper())->implode('');
@endphp

<x-filament-panels::page>
    <form wire:submit="save" class="space-y-6">
        {{-- Who is signed in --}}
        <x-filament::section>
            <div class="flex items-center gap-4" data-profile-card>
                <span class="flex h-14 w-14 shrink-0 items-center justify-center rounded-full bg-gray-900 text-lg font-semibold text-white dark:bg-white dark:text-gray-900">{{ $initials }}</span>
                <div class="min-w-0">
                    <div class="truncate text-base font-semibold">{{ $reseller->name }}</div>
                    <div class="text-sm text-gray-500 dark:text-gray-400">{{ $reseller->phone }}</div>
                    @if ($reseller->resellerLevel)
                        <x-filament::badge color="info" size="sm" class="mt-1 w-fit" data-reseller-level>{{ $reseller->resellerLevel->name }}</x-filament::badge>
                    @endif
                </div>
            </div>
        </x-filament::section>

        {{-- What the reseller's level (or the company's own amounts) means for their money --}}
        @if ($reseller->resellerReturnCharge() > 0 || $reseller->resellerMinWithdrawal() > 0)
            <x-filament::section :heading="__('Your amounts')" data-profile-amounts>
                <dl class="space-y-2 text-sm">
                    @if ($reseller->resellerReturnCharge() > 0)
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-gray-500 dark:text-gray-400">{{ __('Return charge') }}</dt>
                            <dd class="font-semibold tabular-nums">{{ \App\Support\MoneyFormatter::screenCurrency($reseller->resellerReturnCharge(), $this->currency()) }}</dd>
                        </div>
                    @endif
                    @if ($reseller->resellerMinWithdrawal() > 0)
                        <div class="flex items-center justify-between gap-3">
                            <dt class="text-gray-500 dark:text-gray-400">{{ __('Minimum withdrawal') }}</dt>
                            <dd class="font-semibold tabular-nums">{{ \App\Support\MoneyFormatter::screenCurrency($reseller->resellerMinWithdrawal(), $this->currency()) }}</dd>
                        </div>
                    @endif
                </dl>
            </x-filament::section>
        @endif

        {{ $this->form }}

        {{-- Logout --}}
        <x-filament::section>
            <button
                type="submit"
                form="reseller-logout-form"
                class="flex w-full items-center gap-3 text-left font-semibold text-danger-700 dark:text-danger-400"
                data-profile-logout
            >
                <x-filament::icon icon="heroicon-o-arrow-left-start-on-rectangle" class="h-5 w-5" />
                {{ __('Log out') }}
            </button>
        </x-filament::section>

        <div class="rp-action-bar">
            <x-filament::button type="submit" size="lg">
                {{ __('Save changes') }}
            </x-filament::button>
        </div>
    </form>

    {{-- A form cannot sit inside the form above, so the logout button points at this one by its id --}}
    <form id="reseller-logout-form" action="{{ filament()->getLogoutUrl() }}" method="post" class="hidden">
        @csrf
    </form>
</x-filament-panels::page>
