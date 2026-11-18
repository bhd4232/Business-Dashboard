<x-filament-panels::page>
    @if ($this->accounts()->isEmpty())
        <x-filament::section icon="heroicon-o-exclamation-triangle" icon-color="warning">
            <p class="text-sm">
                {{ __('No Meta Ads accounts configured yet. Add one on') }}
                <a href="{{ \App\Filament\Resources\MetaAdAccounts\MetaAdAccountResource::getUrl() }}" class="underline font-medium">
                    {{ __('Ads') }} &rarr; {{ __('Ad Accounts') }}
                </a>
                {{ __('first.') }}
            </p>
        </x-filament::section>
    @else
        <div class="zz-mac-form">
            @if ($this->proposal())
                <div class="zz-mac-ai-note">
                    <x-filament::icon icon="heroicon-o-sparkles" class="zz-mac-ai-icon" />
                    <div>
                        <b>{{ __('Prefilled from an AI recommendation') }}</b>
                        <span>{{ __('Review everything below before creating the campaign.') }}</span>
                    </div>
                </div>
            @endif

            {{ $this->form }}

            <div class="zz-mac-footer">
                <a href="{{ \App\Filament\Pages\MetaAdsDashboard::getUrl() }}" class="zz-mac-cancel">{{ __('Cancel') }}</a>
                <x-filament::button
                    wire:click="submit"
                    wire:loading.attr="disabled"
                    wire:target="submit"
                    icon="heroicon-o-plus-circle"
                    class="zz-mac-save"
                >
                    {{ __('Create Campaign (Paused)') }}
                </x-filament::button>
            </div>
        </div>
    @endif
</x-filament-panels::page>
