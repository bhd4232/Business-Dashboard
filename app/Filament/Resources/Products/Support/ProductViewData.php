<?php

namespace App\Filament\Resources\Products\Support;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\CompanyMedia;
use App\Support\MoneyFormatter;

/**
 * Read-only figures and labels for the product page (ViewProduct).
 *
 * The page keeps the product's own values and existing pricing rules; it only
 * shapes them for the card layout. No stock, price or reseller rule is changed
 * here.
 */
class ProductViewData
{
    /**
     * @return array<string, mixed>
     */
    public static function for(Product $product): array
    {
        $product->loadMissing(['category', 'supplier', 'variants']);

        $image = CompanyMedia::filamentPublicUrl($product->image, $product);
        $gallery = collect($product->gallery_images ?? [])
            ->map(fn (string $path): ?string => CompanyMedia::filamentPublicUrl($path, $product))
            ->filter()
            ->values()
            ->all();

        $variants = $product->variants
            ->map(fn (ProductVariant $variant): array => [
                'label' => $variant->label() ?: ($variant->sku ?: __('Variant')),
                'sku' => $variant->sku ?: '—',
                'price' => MoneyFormatter::screenCurrency($variant->effectiveSalePrice(), 'BDT'),
                'stock' => (int) $variant->stock,
                // The weight that goes on the invoice and to the courier: the variation's own, else the product's.
                'weight' => self::kg($variant->effectiveWeightKg()),
                'ownWeight' => $variant->weight_kg !== null,
                'active' => (bool) $variant->is_active,
            ])
            ->all();

        $tiers = collect($product->tier_prices ?? [])
            ->filter(fn ($tier): bool => is_array($tier)
                && (int) ($tier['min_qty'] ?? 0) > 0
                && is_numeric($tier['price'] ?? null))
            ->map(fn (array $tier): array => [
                'min_qty' => (int) $tier['min_qty'],
                'price' => (float) $tier['price'],
            ])
            ->sortBy('min_qty')
            ->values()
            ->all();

        $status = $product->status ?: Product::STATUS_AVAILABLE;

        return [
            'name' => $product->name,
            'sku' => $product->sku ?: '—',
            'barcode' => $product->barcode,
            'category' => $product->category?->name,
            'brand' => $product->brand,
            'unit' => $product->unit ?: '—',
            'supplier' => $product->supplier?->name,
            'hsCode' => $product->hs_code,
            'pcsPerCarton' => $product->pcs_per_carton,
            'weight' => self::kg($product->weight_kg),
            // A variable product whose weight is set on its variations only: say so instead of a bare dash.
            'variantWeights' => $product->weight_kg === null && $product->variants->contains(fn (ProductVariant $variant): bool => $variant->weight_kg !== null),
            'vatRate' => MoneyFormatter::screenNumber((float) $product->vat_rate, 2).'%',
            'status' => __(Product::STATUSES[$status] ?? $status),
            'statusTone' => $status === Product::STATUS_COMING_SOON ? 'warn' : 'ok',
            'isActive' => (bool) $product->is_active,
            'isLowStock' => $product->isLowStock(),
            'hasVariants' => (bool) $product->has_variants,
            'variants' => $variants,
            'imageUrl' => $image,
            'gallery' => $gallery,
            'canSeeCost' => \App\Models\User::currentCanSeeCostPrice(),
            'costPrice' => MoneyFormatter::screenCurrency((float) $product->cost_price, 'BDT'),
            'salePrice' => MoneyFormatter::screenCurrency((float) $product->selling_price, 'BDT'),
            'stock' => (int) $product->stock,
            'reorderLevel' => (int) $product->reorder_level,
            'stockValue' => MoneyFormatter::screenCurrency((float) $product->cost_price * (int) $product->stock, 'BDT'),
            'moq' => (int) $product->effectiveMoq(),
            'isPreorder' => (bool) $product->is_preorder,
            'preorderAdvance' => $product->preorderAdvancePercent(),
            'resellerWholesale' => $product->has_variants || $product->resellerWholesaleRate() === null
                ? null
                : MoneyFormatter::screenCurrency($product->resellerWholesaleRate(), 'BDT'),
            'resellerSuggested' => MoneyFormatter::screenCurrency($product->resellerSuggestedPrice(), 'BDT'),
            'tiers' => $tiers,
            'tierCount' => count($tiers),
            'description' => trim((string) $product->description),
            'videoCount' => $product->videos()->count(),
        ];
    }

    /** "0.5" for 0.500 kg; null when no weight is set. */
    public static function kg(mixed $weight): ?string
    {
        if ($weight === null || $weight === '') {
            return null;
        }

        return rtrim(rtrim(number_format((float) $weight, 3, '.', ''), '0'), '.');
    }
}
