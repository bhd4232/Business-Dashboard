<x-filament-panels::page>
    @php($setCompany = $this->company())

    <div class="zz-set-shell">
        <x-settings.hero
            icon="heroicon-o-photo"
            :title="__('Order WhatsApp card')"
            :description="__('Send the customer a picture of the order summary on WhatsApp when the order is created and at every new stage. It uses an approved WhatsApp Cloud API template with an image header.')"
            :chips="[[
                'label' => $setCompany?->name ?? __('No company selected'),
                'tone' => $setCompany ? 'info' : 'warn',
            ]]"
        />

        @if (! $setCompany)
            <div class="zz-set-empty">
                {{ __('Choose a company first: the order WhatsApp card belongs to one company.') }}
            </div>
        @else
            <form wire:submit="save" id="order-whatsapp-card-form" class="zz-set-form">
                {{ $this->form }}

                <div class="zz-set-savebar">
                    <span class="zz-set-savebar-note">
                        <x-filament::icon icon="heroicon-o-chat-bubble-left-right" class="h-4 w-4" />
                        {{ __('Only active Cloud API or Coexistence channels are used; a QR-linked WhatsApp Web channel is never used for automatic messages.') }}
                    </span>
                    <div class="zz-set-savebar-actions">
                        <x-filament::button type="submit" icon="heroicon-m-check">
                            {{ __('Save changes') }}
                        </x-filament::button>
                    </div>
                </div>
            </form>
        @endif
    </div>
</x-filament-panels::page>
