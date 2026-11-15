{{--
    Phone profile menu additions: persistent app errors, notifications, and the
    two-option language switch. The bell itself leaves the top bar on phones.
--}}
@php
    use App\Filament\Resources\DeploymentErrors\DeploymentErrorResource;
    use App\Models\DeploymentError;

    $user = auth()->user();
    $isSuperAdmin = (bool) $user?->isSuperAdmin();
    $errorCount = $isSuperAdmin ? DeploymentError::query()->count() : 0;
    $locale = app()->getLocale();
@endphp

@if ($isSuperAdmin && $errorCount > 0)
    <x-filament::dropdown.list.item
        tag="a"
        :href="DeploymentErrorResource::getUrl('index')"
        icon="heroicon-o-exclamation-triangle"
        color="danger"
        :badge="$errorCount"
        badge-color="danger"
        :aria-label="__('App errors (:count open)', ['count' => $errorCount])"
        data-zz-app-errors-item
    >
        {{ __('App errors') }}
    </x-filament::dropdown.list.item>
@endif

@if (filament()->hasDatabaseNotifications())
    <livewire:mobile-database-notifications-menu-item />
@endif

<div class="zz-language-switch" x-data="{ pending: null }" role="group" aria-label="{{ __('Language') }}">
    <span class="zz-language-switch-label">
        <x-filament::icon icon="heroicon-o-globe-alt" class="h-4 w-4" />
        {{ __('Language') }}
    </span>

    <div class="zz-language-options">
        <a
            href="{{ route('filament.admin.language', ['locale' => 'en']) }}"
            @class(['zz-language-option', 'is-active' => $locale === 'en'])
            @if ($locale === 'en') aria-current="true" @endif
            x-on:click="pending = 'en'"
        >
            <span>{{ __('English') }}</span>
            <span class="zz-language-pending" x-show="pending === 'en'" aria-hidden="true"></span>
            @if ($locale === 'en')
                <x-filament::icon icon="heroicon-o-check" class="h-4 w-4" />
            @endif
        </a>

        <a
            href="{{ route('filament.admin.language', ['locale' => 'bn']) }}"
            @class(['zz-language-option', 'is-active' => $locale === 'bn'])
            @if ($locale === 'bn') aria-current="true" @endif
            x-on:click="pending = 'bn'"
        >
            <span>{{ __('Bangla') }}</span>
            <span class="zz-language-pending" x-show="pending === 'bn'" aria-hidden="true"></span>
            @if ($locale === 'bn')
                <x-filament::icon icon="heroicon-o-check" class="h-4 w-4" />
            @endif
        </a>
    </div>
</div>
