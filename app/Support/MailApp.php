<?php

namespace App\Support;

use App\Filament\Pages\AmazonSes;
use App\Filament\Pages\EmailDelivery;
use App\Filament\Pages\EmailInbox;
use App\Filament\Pages\EmailInboxSettings;
use App\Filament\Pages\EmailTemplates;
use Filament\Navigation\NavigationBuilder;
use Filament\Navigation\NavigationItem;
use Filament\Pages\Page;
use Illuminate\Http\Request;

/**
 * "Mail app mode" of the admin panel (docs/mail-android-app-plan.md).
 *
 * ZamZam Mail is the second Android app built from the same shell (the `mail`
 * Gradle flavor, `com.zamzamint.mail`). It loads this same admin panel, but
 * adds `ZamZamMail/1.0` to its User-Agent. A request that carries it gets only
 * the email pages: the sidebar lists them alone and every other `/admin/*` page
 * sends the user back to the inbox (RestrictMailAppToEmailPages).
 *
 * This is a convenience for staff, not a security boundary: a User-Agent can be
 * faked. What a user may see is still decided by each page's own `canAccess()`.
 */
class MailApp
{
    /** The token the `mail` flavor appends to the WebView User-Agent (android/app/src/mail/assets/capacitor.config.json). */
    public const USER_AGENT_TOKEN = 'ZamZamMail';

    /**
     * The email pages, in menu order.
     *
     * @var list<class-string<Page>>
     */
    public const PAGES = [
        EmailInbox::class,
        EmailInboxSettings::class,
        EmailDelivery::class,
        EmailTemplates::class,
        AmazonSes::class,
    ];

    /**
     * Other `/admin/*` addresses the mail app still needs: sign-in and sign-out, the profile, the language switch,
     * the company switch, opening a notification, registering the phone for push, the app-update check and
     * attachment downloads. Each is matched as the whole path or as a path prefix.
     *
     * @var list<string>
     */
    protected const OPEN_PATHS = [
        'admin/login',
        'admin/logout',
        'admin/password-reset',
        'admin/profile',
        'admin/language',
        'admin/company/switch',
        'admin/notifications/open',
        'admin/push-devices',
        'admin/app-updates',
        'admin/email-attachments',
        // Old inbox address, redirects to the inbox page.
        'admin/email',
    ];

    public static function isRequest(?Request $request = null): bool
    {
        $request ??= request();

        return str_contains((string) $request->userAgent(), self::USER_AGENT_TOKEN);
    }

    /**
     * Does the email page link to the ERP's own pages (customer, order, lead, chat) and offer Create order, Create
     * lead and Link to order? Always outside the mail app. Inside it they are off, because those pages are not part
     * of that app; `MAIL_APP_ERP_LINKS=true` turns them back on once the app is meant to open them.
     */
    public static function showsErpLinks(?Request $request = null): bool
    {
        return ! self::isRequest($request) || (bool) config('mail_app.erp_links', false);
    }

    /**
     * May the mail app open this path (as `$request->path()` gives it, no leading slash)?
     */
    public static function allowsPath(string $path): bool
    {
        $path = trim($path, '/');

        foreach ([...self::OPEN_PATHS, ...self::pagePaths()] as $open) {
            if ($path === $open || str_starts_with($path, $open.'/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * Where the mail app lands: the inbox.
     */
    public static function homeUrl(): string
    {
        return EmailInbox::getUrl(panel: 'admin');
    }

    /**
     * The sidebar in mail app mode: the email pages this user may open, nothing else.
     */
    public static function navigation(NavigationBuilder $builder): NavigationBuilder
    {
        $items = [];

        foreach (self::PAGES as $page) {
            if (! $page::canAccess()) {
                continue;
            }

            foreach ($page::getNavigationItems() as $item) {
                /** @var NavigationItem $item */
                $items[] = $item->group(null)->parentItem(null);
            }
        }

        return $builder->items($items);
    }

    /**
     * @return list<string>
     */
    protected static function pagePaths(): array
    {
        return array_map(
            fn (string $page): string => trim((string) parse_url($page::getUrl(panel: 'admin'), PHP_URL_PATH), '/'),
            self::PAGES,
        );
    }
}
