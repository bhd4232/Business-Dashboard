<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\StorefrontSetting;
use App\Services\StorefrontMetaTrackingService;
use Illuminate\Http\Request;

/**
 * A reseller's own advertising pixels, fired only inside their own store (Meta, Google Analytics 4, TikTok). The
 * ids go into a script, so each is checked against its own shape both when saved and when used. Where the company
 * asks visitors for tracking consent, these wait for it too.
 */
final class ResellerPixels
{
    public const META = '/^\d{5,20}$/';

    public const GA4 = '/^G-[A-Z0-9]{4,20}$/';

    public const TIKTOK = '/^[A-Z0-9]{10,40}$/';

    /** @return array{meta: ?string, ga4: ?string, tiktok: ?string} all null outside a reseller's store */
    public static function forRequest(StorefrontSetting $setting, Request $request): array
    {
        $reseller = $request->attributes->get('storefront_reseller');

        if (! $reseller instanceof Customer || ! app(StorefrontMetaTrackingService::class)->consentGranted($setting, $request)) {
            return ['meta' => null, 'ga4' => null, 'tiktok' => null];
        }

        return [
            'meta' => self::valid($reseller->reseller_meta_pixel_id, self::META),
            'ga4' => self::valid($reseller->reseller_ga4_id, self::GA4),
            'tiktok' => self::valid($reseller->reseller_tiktok_pixel_id, self::TIKTOK),
        ];
    }

    private static function valid(?string $id, string $shape): ?string
    {
        return $id !== null && preg_match($shape, $id) === 1 ? $id : null;
    }
}
