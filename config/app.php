<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Business Dashboard'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    // App\Support\ModuleGuard: when true, a failing navigation badge, render
    // hook or widget shows its fallback and is reported instead of breaking
    // the whole page. Unset = on everywhere except local and testing.
    'isolate_module_errors' => env('ISOLATE_MODULE_ERRORS') === null ? null : (bool) env('ISOLATE_MODULE_ERRORS'),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    'asset_url' => env('ASSET_URL'),

    /*
    |--------------------------------------------------------------------------
    | Admin App Host
    |--------------------------------------------------------------------------
    |
    | The host the Filament admin panel and the Android app shell load (e.g.
    | app.zamzamint.com). Visiting "/" on this host redirects straight into
    | /admin (login page if signed out, dashboard if signed in) instead of
    | the generic marketing homepage. Left null in local/testing.
    |
    */

    'admin_host' => env('ADMIN_APP_HOST'),

    /*
    |--------------------------------------------------------------------------
    | Seeder Admin Password
    |--------------------------------------------------------------------------
    |
    | Password used by the database seeder to provision the initial super
    | admin. Read through config (not env() directly) so it keeps working
    | under `config:cache`. Must be a strong password (see AdminPassword).
    |
    */

    'seed_admin_password' => env('ADMIN_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    // One timezone for the whole app (owner rule 2026-12-17): every time is stored, worked out and shown in it, never
    // UTC on one screen and local time on another. Bangladesh time by default; another install (e.g. for the China
    // office) sets APP_TIMEZONE. It must be a zone without summer time (the database session uses its fixed offset,
    // config/database.php). Changing it on a running install needs the stored times moved (see the 2026-12-17
    // migration move_stored_times_to_the_app_timezone), never only this value.
    'timezone' => env('APP_TIMEZONE', 'Asia/Dhaka'),

    // How dates and times are shown everywhere (local style, day first; never the US "Dec 17, 2026" or ISO
    // "2026-12-17" on a screen). PHP date() letters. App\Support\LocalTime and Filament's defaults read these.
    'date_format' => env('APP_DATE_FORMAT', 'd M Y'),
    'time_format' => env('APP_TIME_FORMAT', 'h:i A'),

    // Optional: when set, /install needs ?token=<this value> (audit SEC-13).
    'install_token' => env('INSTALL_TOKEN'),

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
