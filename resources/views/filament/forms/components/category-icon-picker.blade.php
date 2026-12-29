@php
    $fieldWrapperView = $getFieldWrapperView();
    $id = $getId();
    $isDisabled = $isDisabled();
    $statePath = $getStatePath();
    $modalId = $id . '-browser';
    $selectedIcon = \App\Support\StorefrontCategoryIcons::normalize($getState());
    $selectedLabel = \App\Support\StorefrontCategoryIcons::label($selectedIcon);
    // A Next.js website icon (sf-wind …): the ERP has no picture for it, only its name (2026-12-18).
    $websiteIcon = $selectedIcon ? null : \App\Support\StorefrontCategoryIcons::websiteIcon($getState());
@endphp

<x-dynamic-component
    :component="$fieldWrapperView"
    :field="$field"
>
    <div
        x-data="{
            state: $wire.{{ $applyStateBindingModifiers("\$entangle('{$statePath}')") }},
            pendingIcon: null,
            websiteIcon: '',
            websiteIconInvalid: false,
            useWebsiteIcon() {
                const name = (this.websiteIcon || '').trim().toLowerCase()

                if (! /^sf-[a-z0-9][a-z0-9.-]{0,58}$/.test(name)) {
                    this.websiteIconInvalid = true

                    return
                }

                this.websiteIconInvalid = false
                this.state = name
                this.$dispatch('close-modal', { id: @js($modalId) })
            },
            openPicker() {
                this.pendingIcon = this.state
                this.$dispatch('zz-reset-category-icon-search', { id: @js($modalId) })
            },
            choose(value) {
                this.pendingIcon = value
            },
            addIcon() {
                if (! this.pendingIcon) {
                    return
                }

                this.state = this.pendingIcon
                this.$dispatch('close-modal', { id: @js($modalId) })
            },
            clear() {
                this.pendingIcon = null
                this.state = null
                this.$dispatch('close-modal', { id: @js($modalId) })
            },
            cancel() {
                this.pendingIcon = this.state
                this.$dispatch('close-modal', { id: @js($modalId) })
            },
        }"
        class="space-y-3"
    >
        <div class="flex flex-wrap items-center gap-2">
            <x-filament::modal
                :id="$modalId"
                width="7xl"
                sticky-header
                sticky-footer
                heading="{{ __('Choose a category icon') }}"
                description="{{ __('Search and select an icon, then click Add Icon to apply it to this category.') }}"
            >
                <x-slot name="trigger">
                    <x-filament::button
                        type="button"
                        color="gray"
                        outlined
                        icon="heroicon-o-squares-2x2"
                        :disabled="$isDisabled"
                        x-on:click="openPicker()"
                        data-zz-category-icon-open
                    >
                        <span x-text="state ? @js(__('Change icon')) : @js(__('Choose icon'))"></span>
                    </x-filament::button>
                </x-slot>

                <div
                    class="space-y-4"
                    data-zz-category-icon-browser
                >
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center">
                        <x-filament::input.wrapper
                            prefix-icon="heroicon-o-magnifying-glass"
                            class="flex-1"
                        >
                            <x-filament::input
                                type="search"
                                placeholder="{{ __('Search icons by name or style...') }}"
                                autocomplete="off"
                                spellcheck="false"
                                data-zz-category-icon-search-input
                            />
                        </x-filament::input.wrapper>

                        <x-filament::button
                            type="button"
                            color="gray"
                            outlined
                            icon="heroicon-o-x-mark"
                            x-on:click="clear()"
                            data-zz-category-icon-reset
                        >
                            {{ __('Use category initial') }}
                        </x-filament::button>
                    </div>

                    <div class="flex flex-col gap-2 sm:flex-row sm:items-center" data-zz-category-website-icon>
                        <x-filament::input.wrapper
                            prefix-icon="heroicon-o-globe-alt"
                            class="flex-1"
                            x-bind:class="websiteIconInvalid ? 'ring-2 ring-danger-500' : ''"
                        >
                            <x-filament::input
                                type="text"
                                x-model="websiteIcon"
                                x-on:keydown.enter.prevent="useWebsiteIcon()"
                                placeholder="{{ __('Or type a website icon name, for example sf-wind') }}"
                                autocomplete="off"
                                spellcheck="false"
                                data-zz-category-website-icon-input
                            />
                        </x-filament::input.wrapper>

                        <x-filament::button
                            type="button"
                            color="gray"
                            outlined
                            icon="heroicon-o-check"
                            x-on:click="useWebsiteIcon()"
                            data-zz-category-website-icon-use
                        >
                            {{ __('Use this website icon') }}
                        </x-filament::button>
                    </div>

                    {{-- info-tip:keep (validation error shown only after a wrong name) --}}
                    <p x-show="websiteIconInvalid" x-cloak class="text-sm text-danger-600" data-zz-category-website-icon-error>
                        {{ __('A website icon name starts with sf- and uses lower-case English letters, numbers, dots and hyphens.') }}
                    </p>

                    <div
                        class="grid max-h-[60vh] grid-cols-2 gap-2 overflow-y-auto p-1 sm:grid-cols-4 md:grid-cols-6 lg:grid-cols-8"
                        role="listbox"
                        aria-label="{{ __('Filament category icons') }}"
                    >
                        @foreach ($getIcons() as $icon)
                            <x-filament::button
                                type="button"
                                color="gray"
                                outlined
                                size="sm"
                                :icon="$icon['value']"
                                :tooltip="$icon['label']"
                                x-on:click="choose($el.dataset.zzCategoryIconValue)"
                                x-bind:aria-selected="pendingIcon === $el.dataset.zzCategoryIconValue"
                                x-bind:class="pendingIcon === $el.dataset.zzCategoryIconValue ? 'ring-2 ring-primary-500' : ''"
                                :data-zz-category-icon-value="$icon['value']"
                                :data-zz-category-icon-search="$icon['search']"
                                data-zz-category-icon-option
                                class="min-h-20 flex-col justify-center gap-2 text-center"
                                role="option"
                            >
                                <span class="line-clamp-2 text-xs">{{ $icon['label'] }}</span>
                            </x-filament::button>
                        @endforeach
                    </div>

                    <div data-zz-category-icon-empty hidden>
                        <x-filament::empty-state
                            heading="{{ __('No matching icons') }}"
                            description="{{ __('Try a broader icon name, such as home, cart, phone, or box.') }}"
                            icon="heroicon-o-magnifying-glass"
                        />
                    </div>
                </div>

                <x-slot name="footerActions">
                    <x-filament::button
                        type="button"
                        icon="heroicon-m-check"
                        x-on:click="addIcon()"
                        x-bind:disabled="! pendingIcon"
                        data-zz-category-icon-add
                    >
                        {{ __('Add Icon') }}
                    </x-filament::button>

                    <x-filament::button
                        type="button"
                        color="gray"
                        outlined
                        x-on:click="cancel()"
                        data-zz-category-icon-cancel
                    >
                        {{ __('Cancel') }}
                    </x-filament::button>
                </x-slot>
            </x-filament::modal>

            @if ($selectedIcon)
                <x-filament::badge
                    color="primary"
                    :icon="$selectedIcon"
                >
                    {{ $selectedLabel }}
                </x-filament::badge>
            @elseif ($websiteIcon)
                <x-filament::badge color="info" icon="heroicon-o-globe-alt" data-zz-category-website-icon-selected>
                    {{ __('Website icon: :name', ['name' => $websiteIcon]) }}
                </x-filament::badge>
            @else
                <x-filament::badge color="gray" icon="heroicon-o-tag">
                    {{ __('Category initial') }}
                </x-filament::badge>
            @endif
        </div>
    </div>
</x-dynamic-component>
