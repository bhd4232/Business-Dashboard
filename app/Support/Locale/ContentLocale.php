<?php

namespace App\Support\Locale;

/**
 * The language a storefront API request asked for. The storefront API middleware (SetStorefrontApiLocale) sets the
 * application locale from the `X-Locale` header or `?lang=`; the Next.js site sends the visitor's language that way.
 * Admin-entered text is picked in this language, with the fallbacks in App\Models\Concerns\HasTranslations.
 */
final class ContentLocale
{
    public const BANGLA = 'bn';

    public const ENGLISH = 'en';

    public static function current(): string
    {
        return app()->getLocale() === self::BANGLA ? self::BANGLA : self::ENGLISH;
    }
}
