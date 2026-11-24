<div
    x-data="{
        show: false,
        init() {
            try {
                const installed = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true
                this.show = ! installed && localStorage.getItem('zz-pwa-banner-dismissed') !== '1'
            } catch (e) {
                this.show = false
            }
        },
        dismiss() {
            this.show = false
            try { localStorage.setItem('zz-pwa-banner-dismissed', '1') } catch (e) {}
        },
    }"
    x-show="show"
    x-cloak
    data-pwa-install-banner
    class="mb-4 rounded-lg bg-gray-50 px-4 py-3 text-sm text-gray-600 dark:bg-white/5 dark:text-gray-300"
>
    <p class="font-semibold">{{ __('Install this app on your phone') }}</p>
    <p class="mt-1">{{ __('iPhone: open this page in Safari, tap the Share button, then choose "Add to Home Screen".') }}</p>
    <p class="mt-1">{{ __('Android: open the browser menu and choose "Install app" or "Add to Home screen".') }}</p>
    <button type="button" x-on:click="dismiss()" class="mt-2 font-semibold text-primary-600 underline dark:text-primary-400">{{ __('Dismiss') }}</button>
</div>
