<?php

namespace App\Support;

use Illuminate\Contracts\View\View;

final class StorefrontThemeRegistry
{
    public const BUILT_IN = 'builtin';

    public const MARKETPLACE_PRO = 'marketplace_pro';

    public const NOOR_SOLAR = 'noor_solar';

    /** The "Market Hub" redesign of the Blade storefront and every reseller store (owner request 2026-12-16). */
    public const MARKET_HUB = 'market_hub';

    public const BUILT_IN_DEFAULT = 'default';

    public const MARKETPLACE_HERO = 'hero_driven';

    public const MARKETPLACE_CAMPAIGN = 'campaign_driven';

    public const MARKETPLACE_COMPACT = 'compact_dense';

    public const NOOR_SOLAR_ENGINEERED = 'solar_engineered';

    public const MARKET_HUB_HOME = 'market_hub_home';

    /**
     * Real banner/hero image dimensions per theme, sourced from the actual
     * homepage view markup (not guessed): Built-in and Marketplace Pro both
     * render slides through `storefront.partials.image-banner` (full-width
     * banner) — Built-in at 3:1, Marketplace Pro at a shorter 4:1 so the
     * category strip below the banner stays in view on desktop; Noor Solar
     * shows only the first slide as a 4:3 hero visual with no mobile variant
     * (see `themes/noor-solar/home.blade.php`).
     *
     * @var array<string, array{desktop: array{width: int, height: int, note: string}, mobile: array{width: int, height: int, note: string}|null}>
     */
    public const BANNER_SPECS = [
        self::BUILT_IN => [
            'desktop' => [
                'width' => 1920,
                'height' => 640,
                'note' => 'Ratio 3:1 — extra-wide banner, at least 1920×640px. Shown edge-to-edge across the desktop screen width, cropped to fit the ratio.',
            ],
            'mobile' => [
                'width' => 900,
                'height' => 320,
                'note' => 'Ratio 2.8:1 (optional) — wide mobile banner, at least 900×320px. Shown in full on phones without cropping ("fit to screen").',
            ],
        ],
        self::MARKETPLACE_PRO => [
            'desktop' => [
                'width' => 1920,
                'height' => 480,
                'note' => 'Ratio 4:1 — extra-wide, short banner, at least 1920×480px. Shown edge-to-edge across the desktop screen width, cropped to fit the ratio. Deliberately shorter than the Built-in theme so the "Shop by category" row stays visible on large screens. Every Marketplace Pro homepage template shares this banner slot.',
            ],
            'mobile' => [
                'width' => 900,
                'height' => 320,
                'note' => 'Ratio 2.8:1 (optional) — wide mobile banner, at least 900×320px. Shown in full on phones without cropping ("fit to screen").',
            ],
        ],
        self::NOOR_SOLAR => [
            'desktop' => [
                'width' => 1200,
                'height' => 900,
                'note' => 'Ratio 4:3 — hero visual, at least 1200×900px. Noor Solar shows only the first slide as a single hero image, not a carousel.',
            ],
            'mobile' => null,
        ],
        // Market Hub draws its slides as cards (themes/market-hub/partials/hero.blade.php, app/Support/MarketHubHome):
        // slide 1 the large hero card, 2 the side card, 3-5 the promo row, 6 the wide banner, 7-9 the brand cards,
        // 10+ extra hero slides. Every picture fills its card with the text on top (owner Figma, 2026-12-20).
        self::MARKET_HUB => [
            'desktop' => [
                'width' => 1600,
                'height' => 850,
                'note' => 'Ratio about 1.9:1, at least 1600×850px. Slide 1 is the large hero card, slide 2 the side card, slides 3–5 the promo row, slide 6 the wide banner, slides 7–9 the "Popular brands" cards and slides 10 and later more pictures in the hero slider. The picture always fills its card and the heading sits on top of it, so leave room for the text on the left and keep the important part in the centre. Slides 3 and 7 use dark text on a light picture; the others use white text on a dark picture.',
            ],
            'mobile' => [
                'width' => 900,
                'height' => 600,
                'note' => 'Ratio 3:2 (optional), at least 900×600px. Used on phones, where the cards stack one under the other.',
            ],
        ],
    ];

    public static function bannerSpec(?string $theme): array
    {
        return self::BANNER_SPECS[self::normalizeTheme($theme)] ?? self::BANNER_SPECS[self::BUILT_IN];
    }

    public static function themes(): array
    {
        return [
            self::BUILT_IN => [
                'label' => 'Built-in Theme',
                'description' => 'The current flexible storefront with slides, category scroller, offers, and configurable product carousels.',
                'templates' => [
                    self::BUILT_IN_DEFAULT => 'Default homepage',
                ],
                'default_template' => self::BUILT_IN_DEFAULT,
                'views' => [
                    self::BUILT_IN_DEFAULT => 'storefront.home',
                ],
                'layout' => 'storefront.layout',
                'directory' => null,
            ],
            self::MARKETPLACE_PRO => [
                'label' => 'Marketplace Pro',
                'description' => 'A modern B2B commerce theme from the ERP Frontend Design System with hero, campaign, and dense catalog homepages.',
                'templates' => [
                    self::MARKETPLACE_HERO => 'Hero-driven',
                    self::MARKETPLACE_CAMPAIGN => 'Campaign-driven',
                    self::MARKETPLACE_COMPACT => 'Compact & dense',
                ],
                'default_template' => self::MARKETPLACE_HERO,
                'views' => [
                    self::MARKETPLACE_HERO => 'storefront.themes.marketplace-pro.home',
                    self::MARKETPLACE_CAMPAIGN => 'storefront.themes.marketplace-pro.home',
                    self::MARKETPLACE_COMPACT => 'storefront.themes.marketplace-pro.home',
                ],
                // No distinct Marketplace Pro header/footer exists yet — this
                // theme currently shares the default layout's header/footer,
                // only its homepage content differs. Set this to a theme-
                // specific view (e.g. 'storefront.themes.marketplace-pro.layout')
                // once one is designed; every storefront page will pick it up
                // automatically via layoutView(), no other file needs to change.
                'layout' => 'storefront.layout',
                // Any page view placed under this folder (same relative
                // name as the default, e.g. products/show.blade.php)
                // replaces the default page for this theme — see view().
                'directory' => 'marketplace-pro',
            ],
            self::NOOR_SOLAR => [
                'label' => 'Noor Solar Energy',
                'description' => 'A premium solar commerce theme with application-led discovery, ERP stock signals, project quotation paths, and an interactive module lab.',
                'templates' => [
                    self::NOOR_SOLAR_ENGINEERED => 'Solar engineered',
                ],
                'default_template' => self::NOOR_SOLAR_ENGINEERED,
                'views' => [
                    self::NOOR_SOLAR_ENGINEERED => 'storefront.themes.noor-solar.home',
                ],
                'layout' => 'storefront.layout',
                'directory' => 'noor-solar',
            ],
            self::MARKET_HUB => [
                'label' => 'Market Hub',
                'description' => 'A bright marketplace theme with category circles, promo cards, deal panels and tabbed product rows. It is used by the Blade storefront and by every reseller store, and takes the store\'s own colour.',
                'templates' => [
                    self::MARKET_HUB_HOME => 'Market Hub homepage',
                ],
                'default_template' => self::MARKET_HUB_HOME,
                'views' => [
                    self::MARKET_HUB_HOME => 'storefront.themes.market-hub.home',
                ],
                // Its own header, footer and mobile navigation; every page extends this layout.
                'layout' => 'storefront.themes.market-hub.layout',
                'directory' => 'market-hub',
            ],
        ];
    }

    public static function themeOptions(): array
    {
        return collect(self::themes())
            ->mapWithKeys(fn (array $theme, string $key): array => [$key => __($theme['label'])])
            ->all();
    }

    public static function templateOptions(?string $theme): array
    {
        return \App\Support\Lang::map(self::themes()[self::normalizeTheme($theme)]['templates']);
    }

    public static function themeDescription(?string $theme): string
    {
        return __(self::themes()[self::normalizeTheme($theme)]['description']);
    }

    public static function normalizeTheme(?string $theme): string
    {
        return array_key_exists((string) $theme, self::themes())
            ? (string) $theme
            : self::BUILT_IN;
    }

    public static function normalizeTemplate(?string $theme, ?string $template): string
    {
        $theme = self::normalizeTheme($theme);
        $definition = self::themes()[$theme];

        return array_key_exists((string) $template, $definition['templates'])
            ? (string) $template
            : $definition['default_template'];
    }

    public static function homeView(?string $theme, ?string $template): string
    {
        $theme = self::normalizeTheme($theme);
        $template = self::normalizeTemplate($theme, $template);

        return self::themes()[$theme]['views'][$template];
    }

    /**
     * The Blade view every storefront page (home and otherwise) extends for
     * its header/footer. Falls back to the default 'storefront.layout' for
     * any theme that hasn't defined its own — so pointing a theme at a
     * custom layout is a one-line change here, not a per-view migration.
     */
    public static function layoutView(?string $theme): string
    {
        return self::themes()[self::normalizeTheme($theme)]['layout'] ?? 'storefront.layout';
    }

    /** @var array<string, bool> */
    private static array $viewExists = [];

    /**
     * Resolve a storefront page view for a theme: the theme's own
     * `storefront.themes.{directory}.{page}` when that file exists,
     * otherwise the shared default `storefront.{page}`. Themes only
     * override the pages they actually redesign; everything else keeps
     * working unchanged.
     */
    public static function view(?string $theme, string $page): string
    {
        $page = ltrim($page, '.');
        $default = 'storefront.'.$page;
        $directory = self::themes()[self::normalizeTheme($theme)]['directory'] ?? null;

        if (! $directory) {
            return $default;
        }

        $themed = 'storefront.themes.'.$directory.'.'.$page;

        return (self::$viewExists[$themed] ??= view()->exists($themed)) ? $themed : $default;
    }

    /**
     * Render a storefront page through the active theme (read from the
     * `setting` entry every storefront controller already passes).
     *
     * @param  array<string, mixed>  $data
     */
    public static function page(string $page, array $data = []): View
    {
        $setting = $data['setting'] ?? null;

        // Inside a reseller's store every way to reach "the store" -- the call and WhatsApp buttons, the helpline,
        // the contact e-mail -- is the reseller's, never the company's (owner request 2026-12-10).
        $reseller = request()?->attributes->get('storefront_reseller');

        if ($setting instanceof \App\Models\StorefrontSetting && $reseller instanceof \App\Models\Customer) {
            $data['setting'] = $setting->forResellerStore($reseller);
        }

        return view(self::view($setting?->storefrontTheme(), $page), $data);
    }

    /** Test helper: forget cached view-existence lookups. */
    public static function flushViewCache(): void
    {
        self::$viewExists = [];
    }
}
