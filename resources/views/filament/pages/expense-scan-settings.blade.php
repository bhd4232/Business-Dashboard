<x-filament-panels::page>
    @php($setCompany = app(\App\Services\CompanyContext::class)->company())

    <div class="zz-set-shell">
        <x-settings.hero
            icon="heroicon-o-document-magnifying-glass"
            :title="__('Smart Scan')"
            :description="__('The vision model and key that read photos of handwritten or printed expense notes, and pasted text, into draft expenses. Drafts are never published until someone reviews them.')"
            :chips="[[
                'label' => $setCompany?->name ?? __('No company selected'),
                'tone' => $setCompany ? 'info' : 'warn',
            ]]"
        />

        @if (! $this->hasSelectedCompany())
            <div class="zz-set-empty">
                {{ __('Select a single company from the switcher above to configure Smart Scan.') }}
            </div>
        @else
            <form wire:submit="save" id="expense-scan-settings-form" class="zz-set-form">
                {{ $this->form }}
            </form>
        @endif
    </div>
</x-filament-panels::page>
