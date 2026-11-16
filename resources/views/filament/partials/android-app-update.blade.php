{{--
    The Android app updates itself from the ERP (owner request 2026-11-16). On every admin page this hands the script the
    texts and links it needs; the script does nothing outside the Android app (no bridge) and at most one check per six
    hours. See resources/js/android-app-update.js.
--}}
<div
    id="zz-android-app-update-config"
    data-info-url="{{ route('admin.android-app.latest') }}"
    data-page-url="{{ \App\Filament\Pages\AndroidAppUpdate::getUrl() }}"
    data-title="{{ __('A new app version is available') }}"
    data-body="{{ __('Update the ZamZam app to get the latest improvements.') }}"
    data-action="{{ __('Update') }}"
    hidden
    aria-hidden="true"
></div>

@vite('resources/js/android-app-update.js')
