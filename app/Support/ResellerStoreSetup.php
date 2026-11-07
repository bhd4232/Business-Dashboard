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
            'look' => self::state([filled($reseller->reseller_banner_image), filled($reseller->reseller_welcome_text), filled($reseller->reseller_brand_color)]),
        ];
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
