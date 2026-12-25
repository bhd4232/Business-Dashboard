<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\StorefrontSetting;

/**
 * What one reseller adds to the company's wholesale price when they buy: the company's reseller cost per unit and,
 * for a member of a leader's team, the leader's share in percent (21_RESELLER_TEAM_REFERRAL_PLAN.md).
 *
 * It is the only way to a reseller's price: ResellerPricing and ProductVariant::resellerCost() take this object, never
 * a bare number, so no screen can show or charge the company's price to a member by leaving the leader's share out.
 *
 * Money is counted in whole paisa. The team price is rounded half up once, per piece, so for any quantity
 * what the member pays = what the company gets + the leader's share, exactly.
 */
final class ResellerBuyingRate
{
    /** @param  float  $teamPercent  the leader's share, 0 for a reseller with no leader */
    public function __construct(
        public readonly float $costPerUnit = 0.0,
        public readonly float $teamPercent = 0.0,
    ) {}

    /** The rate of one reseller at this moment, from the company's settings and their place in a team. */
    public static function for(?Customer $reseller, ?StorefrontSetting $setting = null): self
    {
        $setting ??= $reseller?->company?->storefrontSetting;

        return new self(
            (float) ($setting?->reseller_cost_per_unit ?? 0),
            $reseller && $setting ? self::percentFor($reseller, $setting) : 0.0,
        );
    }

    /** The company's own price only: staff screens and a leader's figures. */
    public static function company(?StorefrontSetting $setting): self
    {
        return new self((float) ($setting?->reseller_cost_per_unit ?? 0));
    }

    /**
     * The leader's share this reseller pays: none without a leader; the team rate for a member; for a member who
     * became a leader too, what the company set for a leader's own purchases (a blocked leader's rate stays).
     */
    public static function percentFor(Customer $reseller, StorefrontSetting $setting): float
    {
        if (! $setting->reseller_team_enabled || ! $reseller->referred_by_customer_id) {
            return 0.0;
        }

        $rate = max(0.0, (float) $setting->reseller_team_rate);

        return $reseller->hasLeaderRate()
            ? min($rate, max(0.0, (float) ($setting->reseller_team_leader_own_premium ?? $rate)))
            : $rate;
    }

    /** What the reseller pays for one unit the company sells at $companyPrice. */
    public function price(float $companyPrice): float
    {
        return (self::paisa($companyPrice) + $this->shareInPaisa($companyPrice)) / 100;
    }

    /** The leader's part of price(). */
    public function share(float $companyPrice): float
    {
        return $this->shareInPaisa($companyPrice) / 100;
    }

    private function shareInPaisa(float $companyPrice): int
    {
        $company = self::paisa($companyPrice);

        // Percent in hundredths, so 7.5% is exact; + 5000 rounds half up.
        return intdiv($company * (10000 + (int) round($this->teamPercent * 100)) + 5000, 10000) - $company;
    }

    private static function paisa(float $amount): int
    {
        return (int) round(max(0.0, $amount) * 100);
    }
}
