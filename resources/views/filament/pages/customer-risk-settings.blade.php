<x-filament-panels::page>
    <form wire:submit.prevent="save" class="zz-pv zz-rs-page">
        <x-filament::section
            icon="heroicon-o-adjustments-horizontal"
            icon-color="warning"
            :heading="\App\Support\InfoTip::heading('Rule thresholds and deductions', __('Adjust the explainable rule engine without changing code. Higher deductions lower the customer risk score faster.'))"
        >
            <div class="zz-rs-grid">
                @foreach ($this->labels() as $key => $label)
                    @php($errorKey = "settings.{$key}")

                    <div class="zz-rs-field">
                        <label for="risk-setting-{{ $key }}" class="zz-rs-label">
                            {{ $label }}
                        </label>

                        <x-filament::input.wrapper :valid="! $errors->has($errorKey)">
                            <x-filament::input
                                id="risk-setting-{{ $key }}"
                                type="number"
                                min="0"
                                wire:model.defer="settings.{{ $key }}"
                            />
                        </x-filament::input.wrapper>

                        @error($errorKey)
                            <p class="zz-rs-error">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
            </div>

            <x-slot name="footer">
                <div class="zz-rs-actions">
                    <x-filament::button type="submit" icon="heroicon-m-check">
                        {{ __('Save risk settings') }}
                    </x-filament::button>
                </div>
            </x-slot>
        </x-filament::section>
    </form>

</x-filament-panels::page>
