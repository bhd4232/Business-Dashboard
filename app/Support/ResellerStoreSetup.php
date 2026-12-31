<?php

namespace App\Support;

use App\Models\Customer;

/**
 * How far a reseller got with decorating their own store (owner request 2026-11-07): the header (name + logo), the
 * footer (about text + a way to reach them) and the look (banner, welcome text, brand colour). Each part is
 * `done` (green), `partial` (yellow, started) or `none` (red, not touched). The dashboard lists them with those
 * colours, and keeps reminding until all are done; "later" only hides the reminder for a day.
 */
class ResellerStoreSetup
{
    public const DONE = 'done';

    public const PARTIAL = 'partial';

    public const NONE = 'none';

    public const SNOOZE_HOURS = 24;

    /** @return array{header: string, footer: string, look: string} */
    public static function states(Customer $reseller): array
    {
        return [
            'header' => self::state([filled($reseller->reseller_store_name), filled($reseller->reseller_logo)]),
            'footer' => self::footer($reseller),
            'look' => self::state([filled($reseller->reseller_banner_image) || ResellerHeroSlides::of($reseller) !== [], filled($reseller->reseller_welcome_text), self::colourChosen($reseller)]),
        ];
    }

    /** A colour counts as chosen when one is set, or when the reseller picked "Theme colour" on purpose (2026-12-16). */
    protected static function colourChosen(Customer $reseller): bool
    {
        return filled($reseller->reseller_brand_color) || $reseller->reseller_color_mode === Customer::RESELLER_COLOR_THEME;
    }

    /** Footer is done with an about text and a contact (WhatsApp or phone); any one filled = started. */
    protected static function footer(Customer $reseller): string
    {
        if (filled($reseller->reseller_about) && (filled($reseller->reseller_whatsapp) || filled($reseller->reseller_phone))) {
            return self::DONE;
        }

        return self::state([filled($reseller->reseller_about), filled($reseller->reseller_whatsapp), filled($reseller->reseller_phone), filled($reseller->reseller_facebook)], requireAll: false);
    }

    /** @param list<bool> $filled */
    protected static function state(array $filled, bool $requireAll = true): string
    {
        $count = count(array_filter($filled));

        if ($count === 0) {
            return self::NONE;
        }

        return $count === count($filled) ? self::DONE : self::PARTIAL;
    }

    /**
     * The minimum a store must have before its link is opened or shared (owner request 2026-12-10): the name, a few
     * lines about the store, a way to reach the reseller, and the company address the About us / Privacy policy pages
     * show. The logo, banner, welcome text, colour, company e-mail and trade licence stay optional. It decides only
     * whether the portal lets the reseller open or share the link; visitors of a store that is already shared are
     * not stopped.
     *
     * @return array<string, array{label: string, done: bool}>
     */
    public static function mandatory(Customer $reseller): array
    {
        return [
            'name' => ['label' => __('Store name'), 'done' => filled($reseller->reseller_store_name)],
            'about' => ['label' => __('A few lines about your store'), 'done' => filled($reseller->reseller_about)],
            'contact' => ['label' => __('A phone or WhatsApp number'), 'done' => filled($reseller->reseller_phone) || filled($reseller->reseller_whatsapp)],
            'address' => ['label' => __('Company address'), 'done' => filled($reseller->reseller_company_address)],
        ];
    }

    /** @return list<string> The labels of the mandatory parts that are still empty. */
    public static function missing(Customer $reseller): array
    {
        return collect(self::mandatory($reseller))->reject(fn (array $part): bool => $part['done'])->pluck('label')->values()->all();
    }

    public static function ready(Customer $reseller): bool
    {
        return self::missing($reseller) === [];
    }

    public static function allDone(Customer $reseller): bool
    {
        return collect(self::states($reseller))->every(fn (string $state): bool => $state === self::DONE);
    }

    /** The reminder shows while something is not done and the reseller did not press "later" in the last day. */
    public static function reminderDue(Customer $reseller): bool
    {
        return ! self::allDone($reseller)
            && ($reseller->reseller_setup_snoozed_until === null || $reseller->reseller_setup_snoozed_until->isPast());
    }

    public static function snooze(Customer $reseller): void
    {
        $reseller->forceFill(['reseller_setup_snoozed_until' => now()->addHours(self::SNOOZE_HOURS)])->save();
    }

    /** A valid #RRGGBB or null (the store then keeps the company's colour). */
    public static function color(?string $value): ?string
    {
        $value = strtoupper(trim((string) $value));

        return preg_match('/^#[0-9A-F]{6}$/', $value) ? $value : null;
    }

    /** Readable text colour on a brand colour. */
    public static function contrast(string $hex): string
    {
        [$r, $g, $b] = array_map(fn (int $i): float => hexdec(substr($hex, $i, 2)) / 255, [1, 3, 5]);
        $lin = fn (float $c): float => $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;

        return (0.2126 * $lin($r) + 0.7152 * $lin($g) + 0.0722 * $lin($b)) > 0.179 ? '#000000' : '#FFFFFF';
    }
}
