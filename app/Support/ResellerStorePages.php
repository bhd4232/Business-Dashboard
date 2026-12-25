<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Customer;
use App\Models\ResellerStorePage;
use App\Models\StorefrontSetting;
use Illuminate\Contracts\View\View;

/**
 * The About, Privacy policy and Contact pages of a reseller's own store (owner request 2026-12-10). They carry the
 * reseller's own company details and never the company's: the company's About and Privacy pages belong to the
 * company's own store. The wording of About and Privacy is written once by the company in Reseller Settings (a
 * built-in text is used while it is empty); the details come from each reseller's My Store page.
 */
final class ResellerStorePages
{
    public const ABOUT = 'about';

    public const PRIVACY = 'privacy';

    public const CONTACT = 'contact';

    /** The address each page is published at ("/pages/about-us" ...). */
    private const SLUGS = [
        self::ABOUT => 'about-us',
        self::PRIVACY => 'privacy-policy',
        self::CONTACT => 'contact-us',
    ];

    /** Other slugs that open the same page. */
    private const ALIASES = [
        'about' => self::ABOUT,
        'about-us' => self::ABOUT,
        'privacy' => self::PRIVACY,
        'privacy-policy' => self::PRIVACY,
        'contact' => self::CONTACT,
        'contact-us' => self::CONTACT,
    ];

    /** The words a company-written text may contain. */
    public const PLACEHOLDERS = [':company', ':store', ':address', ':phone', ':email', ':license'];

    public static function kindForSlug(string $slug): ?string
    {
        return self::ALIASES[strtolower(trim($slug))] ?? null;
    }

    public static function slugFor(string $kind): string
    {
        return self::SLUGS[$kind];
    }

    public static function title(string $kind): string
    {
        return match ($kind) {
            self::ABOUT => __('About us'),
            self::PRIVACY => __('Privacy policy'),
            default => __('Contact us'),
        };
    }

    /**
     * The reseller's company details, only the ones that are filled in.
     *
     * @return array{company: string, store: string, address: string, phone: string, email: string, license: string, whatsapp: string, facebook: string}
     */
    public static function details(Customer $reseller): array
    {
        $clean = fn (?string $value): string => trim((string) $value);

        return [
            'company' => $clean($reseller->reseller_company_name) ?: $clean($reseller->business_name) ?: $clean($reseller->name),
            'store' => $reseller->resellerStoreName(),
            'address' => $clean($reseller->reseller_company_address),
            'phone' => $clean($reseller->reseller_phone),
            'email' => $clean($reseller->reseller_company_email),
            'license' => $clean($reseller->reseller_company_license),
            'whatsapp' => preg_replace('/\D+/', '', (string) $reseller->reseller_whatsapp) ?: '',
            'facebook' => $clean($reseller->reseller_facebook),
        ];
    }

    /** The built-in text of a page: what is shown while the company wrote nothing, and what Reseller Settings starts from. */
    public static function suggestedWording(string $kind, ?string $language = null): string
    {
        return match ($kind) {
            self::ABOUT => __(':store is run by :company. We sell quality products and deliver them to your door. If you have a question about an order, please contact us using the details below.', [], $language),
            self::PRIVACY => implode("\n\n", [
                __(':company (":store") respects your privacy. This page explains what we collect when you order from this store and how we use it.', [], $language),
                __('What we collect: your name, phone number, delivery address, your email address if you give one, and the items you order.', [], $language),
                __('How we use it: to confirm and deliver your order, to contact you about it, and to deal with returns and complaints. We do not sell your information.', [], $language),
                __('Who sees it: the courier who delivers your parcel, the online payment service if you pay online, and the supplier who prepares the order. Each receives only what it needs to do its part.', [], $language),
                __('Your choices: contact us at any time to ask what we hold about you, to correct it, or to ask us to stop sending you messages.', [], $language),
            ]),
            default => '',
        };
    }

    /** The wording the company wrote for About or Privacy; empty means the built-in text is used. */
    public static function wording(?StorefrontSetting $setting, string $kind): string
    {
        $column = match ($kind) {
            self::ABOUT => 'reseller_page_about',
            self::PRIVACY => 'reseller_page_privacy',
            default => null,
        };

        return $column === null ? '' : trim((string) $setting?->{$column});
    }

    /**
     * The paragraphs of a page: the company's wording (or the built-in text) with this reseller's details put in,
     * and, on the About page, the reseller's own "about" text first.
     *
     * @return list<string>
     */
    public static function paragraphs(string $kind, Customer $reseller, ?StorefrontSetting $setting): array
    {
        $details = self::details($reseller);
        $text = self::wording($setting, $kind) ?: self::suggestedWording($kind);
        $text = strtr($text, [
            ':company' => $details['company'],
            ':store' => $details['store'],
            ':address' => $details['address'],
            ':phone' => $details['phone'],
            ':email' => $details['email'],
            ':license' => $details['license'],
        ]);

        $paragraphs = [];

        if ($kind === self::ABOUT && trim((string) $reseller->reseller_about) !== '') {
            $paragraphs[] = trim((string) $reseller->reseller_about);
        }

        foreach (preg_split("/\r\n\r\n|\n\n|\r\r/", trim($text)) ?: [] as $paragraph) {
            if (trim($paragraph) !== '') {
                $paragraphs[] = trim($paragraph);
            }
        }

        return $paragraphs;
    }

    /** A page the reseller wrote themselves (Phase 3 CMS), in the same store layout. */
    public static function customView(Company $company, StorefrontSetting $setting, Customer $reseller, ResellerStorePage $page): View
    {
        StorefrontSeo::current()->page($page->title)->index();

        return StorefrontThemeRegistry::page('pages.reseller', [
            'company' => $company,
            'setting' => $setting,
            'previewSlug' => null,
            'reseller' => $reseller,
            'kind' => 'custom',
            'pageTitle' => $page->title,
            'paragraphs' => $page->paragraphs(),
            'details' => self::details($reseller),
        ]);
    }

    /** The page itself, drawn inside the store's own layout. */
    public static function view(Company $company, StorefrontSetting $setting, Customer $reseller, string $kind): View
    {
        StorefrontSeo::current()->page(self::title($kind))->index();

        return StorefrontThemeRegistry::page('pages.reseller', [
            'company' => $company,
            'setting' => $setting,
            'previewSlug' => null,
            'reseller' => $reseller,
            'kind' => $kind,
            'pageTitle' => self::title($kind),
            'paragraphs' => self::paragraphs($kind, $reseller, $setting),
            'details' => self::details($reseller),
        ]);
    }
}
