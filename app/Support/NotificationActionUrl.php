<?php

namespace App\Support;

/**
 * Normalises notification action URLs.
 *
 * Filament's Resource/Page::getUrl() is absolute by default and uses the
 * host of the request that happened to create the notification. That broke
 * the Android app: its Capacitor WebView is pinned to app.zamzamint.com and
 * Capacitor opens every other host in the system browser. A notification
 * for an order placed on a storefront/reseller host therefore opened Chrome
 * (and that host's own /admin, or a 404) instead of the ERP.
 *
 * Everything that is stored in the notifications table or sent to the app
 * must therefore be a host-independent admin path. Web push is the one
 * exception: its service worker may live on any host, so it gets the
 * canonical admin origin prefixed.
 */
class NotificationActionUrl
{
    /**
     * Return only the /admin path (+ query) of an absolute URL, or the URL
     * unchanged when it is not an ERP admin URL (external links stay as-is).
     */
    public static function relative(?string $url): ?string
    {
        if (blank($url)) {
            return null;
        }

        if (str_starts_with($url, '/')) {
            return $url;
        }

        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['path'])) {
            return null;
        }

        $path = (string) $parts['path'];

        if (! str_starts_with($path, '/admin')) {
            return $url;
        }

        if (isset($parts['query']) && $parts['query'] !== '') {
            $path .= '?'.$parts['query'];
        }

        return $path;
    }

    /**
     * Absolute URL on the canonical admin host. Used for web push, whose
     * service worker can be registered on a storefront host.
     */
    public static function forWeb(?string $url): ?string
    {
        $path = self::relative($url);

        if ($path === null) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return self::adminOrigin().$path;
    }

    /**
     * The canonical admin origin: ADMIN_APP_HOST when set, otherwise APP_URL.
     */
    public static function adminOrigin(): string
    {
        $host = config('app.admin_host');

        if (is_string($host) && trim($host) !== '') {
            return 'https://'.trim($host, '/');
        }

        return rtrim((string) config('app.url'), '/');
    }
}
