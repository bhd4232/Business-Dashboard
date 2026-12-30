<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderItem;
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
            'ga4' => self::valid(strtoupper((string) $reseller->reseller_ga_measurement_id), self::GA4),
            'tiktok' => self::valid($reseller->reseller_tiktok_pixel_id, self::TIKTOK),
        ];
    }

    /**
     * The sale as GA4 and TikTok want it. GA4 refuses a purchase without `items`, and wants its value to be the
     * products alone (delivery and VAT have their own fields); TikTok's event is `Purchase` (once `CompletePayment`).
     *
     * @return array{ga4: array<string, mixed>, tiktok: array<string, mixed>}
     */
    public static function purchase(Order $order): array
    {
        $order->loadMissing(['items.product', 'company']);
        $currency = $order->company?->currency ?: 'BDT';
        $products = round($order->items->sum(fn (OrderItem $item): float => (int) $item->quantity * (float) $item->unit_price), 2);

        return [
            'ga4' => [
                'transaction_id' => (string) $order->order_number,
                'value' => $products,
                'shipping' => round((float) $order->shipping_fee, 2),
                'tax' => round((float) $order->vat, 2),
                'currency' => $currency,
                'items' => $order->items->map(fn (OrderItem $item): array => array_filter([
                    'item_id' => (string) $item->product_id,
                    'item_name' => (string) $item->product?->name,
                    'item_variant' => $item->variant_label,
                    'price' => (float) $item->unit_price,
                    'quantity' => (int) $item->quantity,
                ], fn ($value): bool => $value !== null && $value !== ''))->values()->all(),
            ],
            'tiktok' => [
                'content_type' => 'product',
                'content_ids' => $order->items->map(fn (OrderItem $item): string => (string) $item->product_id)->unique()->values()->all(),
                'quantity' => (int) $order->items->sum('quantity'),
                'value' => round((float) $order->total_amount, 2),
                'currency' => $currency,
            ],
        ];
    }

    /** $id when it has the shape, else null. Also used by the StorX store API. */
    public static function valid(?string $id, string $shape): ?string
    {
        $id = trim((string) $id);

        return preg_match($shape, $id) === 1 ? $id : null;
    }
}
