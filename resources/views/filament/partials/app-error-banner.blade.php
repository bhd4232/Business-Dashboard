{{--
    Compact persistent banner below the header when deployment/app errors are
    open. Only super admins can see the error log; the banner can be dismissed
    in this browser session, while the profile avatar highlight stays until the
    errors are resolved.
--}}
@php
    use App\Filament\Resources\DeploymentErrors\DeploymentErrorResource;
    use App\Models\DeploymentError;
    use Illuminate\Support\Facades\Schema;
    use Illuminate\Support\Str;

    $user = auth()->user();
    $errorCount = $user?->isSuperAdmin() && Schema::hasTable('deployment_errors')
        ? DeploymentError::query()->count()
        : 0;
    $latestError = $errorCount > 0
        ? DeploymentError::query()->latest('occurred_at')->value('message')
        : null;
@endphp

@if ($errorCount > 0)
    <div
        class="zz-app-error-banner"
        data-zz-app-error-banner
        data-error-count="{{ $errorCount }}"
        role="alert"
    >
        <span class="zz-app-error-banner-icon" aria-hidden="true">
            <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-5 w-5" />
        </span>
        <span class="zz-app-error-banner-copy">
            <b>
                {{ __('App errors need attention') }}
                <span class="zz-app-error-banner-count">{{ $errorCount }}</span>
            </b>
            @if (filled($latestError))
                <span class="zz-app-error-banner-message" title="{{ $latestError }}">{{ Str::limit($latestError, 90) }}</span>
            @endif
        </span>
        <a class="zz-app-error-banner-link" href="{{ DeploymentErrorResource::getUrl('index') }}">
            {{ __('View errors') }}
            <x-filament::icon icon="heroicon-m-chevron-right" class="h-3.5 w-3.5" />
        </a>
        <button
            type="button"
            class="zz-app-error-banner-close"
            data-zz-app-error-banner-dismiss
            aria-label="{{ __('Dismiss') }}"
        >
            <x-filament::icon icon="heroicon-m-x-mark" class="h-4 w-4" />
        </button>
    </div>

    @once
        <script>
            (() => {
                const key = 'zz-app-error-banner-dismissed';
                const apply = () => {
                    const banner = document.querySelector('[data-zz-app-error-banner]');
                    if (! banner) return;
                    const count = Number(banner.dataset.errorCount || 0);
                    let dismissed = 0;
                    try { dismissed = Number(window.sessionStorage.getItem(key) || 0); } catch {}
                    if (dismissed >= count) {
                        banner.hidden = true;
                        return;
                    }
                    banner.hidden = false;
                };
                document.addEventListener('click', (event) => {
                    const button = event.target.closest('[data-zz-app-error-banner-dismiss]');
                    if (! button) return;
                    const banner = button.closest('[data-zz-app-error-banner]');
                    if (banner) {
                        try { window.sessionStorage.setItem(key, banner.dataset.errorCount || '1'); } catch {}
                        banner.hidden = true;
                    }
                });
                document.addEventListener('DOMContentLoaded', apply);
                document.addEventListener('livewire:navigated', apply);
                apply();
            })();
        </script>
    @endonce
@endif
