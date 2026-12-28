@php
    use App\Models\DeploymentError;
    use App\Services\AppUpdateService;

    $user = auth()->user();
    $unread = (int) ($user?->unreadNotifications()->where('data->format', 'filament')->count() ?? 0);
    $update = (bool) ($user ? app(AppUpdateService::class)->isAvailable($user) : false);
    $errors = (bool) ($user?->isSuperAdmin()) ? DeploymentError::query()->count() : 0;
@endphp

<div
    hidden
    data-zz-profile-alerts
    data-unread="{{ $unread }}"
    data-unread-label="{{ \App\Support\BanglaDigits::localize($unread > 99 ? '99+' : (string) $unread) }}"
    data-update="{{ $update ? '1' : '0' }}"
    data-errors="{{ $errors }}"
    aria-hidden="true"
></div>

@once
    <script>
        (() => {
            const apply = () => {
                const state = document.querySelector('[data-zz-profile-alerts]');
                const trigger = document.querySelector('.fi-user-menu-trigger');

                if (! state || ! trigger) {
                    return;
                }

                const unread = Number(state.dataset.unread || 0);
                const update = state.dataset.update === '1';
                const errors = Number(state.dataset.errors || 0);

                trigger.classList.toggle('zz-profile-has-notifications', unread > 0);
                trigger.classList.toggle('zz-profile-has-update', update);
                trigger.classList.toggle('zz-profile-has-errors', errors > 0);
                trigger.dataset.zzNotificationCount = state.dataset.unreadLabel;
                trigger.dataset.zzErrorCount = String(errors);
            };

            document.addEventListener('DOMContentLoaded', apply);
            document.addEventListener('livewire:navigated', apply);
            document.addEventListener('databaseNotificationsSent', apply);
            document.addEventListener('markedNotificationAsRead', apply);
            document.addEventListener('markedNotificationAsUnread', apply);
            document.addEventListener('notificationClosed', apply);

            // The top bar may already be in the DOM when this BODY_END script
            // runs; apply once immediately as well.
            apply();
        })();
    </script>
@endonce
