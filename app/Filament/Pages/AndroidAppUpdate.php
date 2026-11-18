<?php

namespace App\Filament\Pages;

use App\Models\AndroidRelease;
use App\Support\InfoTip;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Schema;

/**
 * "App update": where a signed-in person sees the newest Android app version and installs it (owner request 2026-11-16).
 * Inside the app the Update button downloads the APK and hands it to Android's installer; in a phone browser it is an
 * ordinary download, which is also how the app is installed the first time. All the moving parts are in
 * resources/js/android-app-update.js and android/.../AppUpdateBridge.java; this page only shows the state.
 */
class AndroidAppUpdate extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDevicePhoneMobile;

    /** Reached from the "App update" notice, the push notification and the profile menu, not from the sidebar. */
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'android-app';

    protected string $view = 'filament.pages.android-app-update';

    public static function canAccess(): bool
    {
        return Schema::hasTable('android_releases');
    }

    public static function getNavigationLabel(): string
    {
        return __('App update');
    }

    public function getTitle(): string
    {
        return __('App update');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('App update'),
            __('Install the newest version of the ZamZam app. Inside the app, Update downloads it and opens Android\'s installer; confirm there. The first time, Android asks you to allow installing from this app. Your orders and data are not touched.'),
        );
    }

    public function latest(): ?AndroidRelease
    {
        $latest = AndroidRelease::latestPublished();

        return $latest && $latest->fileExists() ? $latest : null;
    }

    /** What the page's script needs (the texts it shows are translated here, in the language of the person). */
    public function scriptConfig(): array
    {
        return [
            'infoUrl' => route('admin.android-app.latest'),
            'pageUrl' => static::getUrl(),
            'errors' => [
                'check' => __('Could not check for a new version. Check the internet connection and try again.'),
                'missing' => __('No update is available.'),
                'generic' => __('The update could not be installed. Try again.'),
                'busy' => __('Another update is already running.'),
                'bad-url' => __('The update link is not accepted. Reload the page and try again.'),
                'bad-version' => __('This is not a newer version.'),
                'download-failed' => __('The download failed. Check the internet connection and try again.'),
                'size-mismatch' => __('The downloaded file has the wrong size. Try again.'),
                'hash-mismatch' => __('The downloaded file is damaged or not the published one. It was not installed. Try again.'),
                'not-our-app' => __('The downloaded file is not the ZamZam app. It was not installed.'),
                'install-failed' => __('Android could not install the update. Try again.'),
                'install-cancelled' => __('The installation was cancelled.'),
            ],
        ];
    }
}
