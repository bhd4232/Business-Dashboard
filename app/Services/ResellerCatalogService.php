<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Support\MoneyFormatter;
use App\Support\ResellerBuyingRate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * What a reseller can pick for their own store, and the prices they set on it.
 * Shared by the reseller portal's Products page and the reseller panel API, so
 * both follow the same rules (never a price below what the reseller pays).
 */
class ResellerCatalogService
{
    /** The company's active, available products that are in stock (or open for pre-order). */
    public function query(): Builder
    {
        return Product::query()
            ->where('is_active', true)
            ->where('status', Product::STATUS_AVAILABLE)
            ->availableToBuy();
    }

    /** This reseller's own row for $product, or null when it is not in their store. */
    public function pick(Customer $reseller, Product $product): ?ResellerProduct
    {
        return ResellerProduct::query()
            ->where('customer_id', $reseller->getKey())
            ->where('product_id', $product->getKey())
            ->first();
    }

    public function setInStore(Customer $reseller, Product $product, bool $inStore): void
    {
        $existing = $this->pick($reseller, $product);

        if ($inStore && ! $existing) {
            ResellerProduct::query()->create([
                'customer_id' => $reseller->getKey(),
                'product_id' => $product->getKey(),
                'is_active' => true,
            ]);
        } elseif (! $inStore && $existing) {
            $existing->delete();
        }
    }

    /** The reseller's price for a product without variations; null goes back to the suggested price. */
    public function setPrice(Customer $reseller, Product $product, ?float $price): void
    {
        $pick = $this->requirePick($reseller, $product);
        $base = ResellerPricing::basePrice($product, ResellerBuyingRate::for($reseller));

        if ($base !== null && $price !== null && $price < $base) {
            throw ValidationException::withMessages(['price' => __('Your price must be at least :amount.', ['amount' => MoneyFormatter::screenNumber($base)])]);
        }

        $pick->update(['price' => $price === null ? null : round($price, 2)]);
    }

    /**
     * The reseller's customer price for each variation (variation id => price). A blank one goes back to the
     * suggested price. Nothing is saved when one of them is below what the reseller pays.
     *
     * @param  array<int|string, mixed>  $prices
     */
    public function setVariantPrices(Customer $reseller, Product $product, array $prices): void
    {
        $pick = $this->requirePick($reseller, $product);
        $rate = ResellerBuyingRate::for($reseller);
        $save = [];

        foreach ($product->variants->where('is_active', true) as $variant) {
            $cost = $variant->resellerCost($rate);
            $raw = $prices[$variant->getKey()] ?? null;

            if ($cost === null || $raw === null || $raw === '') {
                continue;
            }

            $price = round((float) $raw, 2);

            if ($price < $cost) {
                throw ValidationException::withMessages(['option_prices.'.$variant->getKey() => __('Your price for :variation must be at least :amount.', [
                    'variation' => $variant->label(),
                    'amount' => MoneyFormatter::screenNumber($cost),
                ])]);
            }

            $save[$variant->getKey()] = $price;
        }

        $pick->update(['variant_prices' => $save === [] ? null : $save]);
    }

    /**
     * Sets the reseller's price to the suggested price + $percent, never below what they pay (each priced variation
     * of a variable product). False when the product is not in their store or has nothing to price from: the
     * portal's "Set price = suggested + %" and the StorX panel's many-at-once.
     */
    public function setFromSuggested(Customer $reseller, Product $product, float $percent): bool
    {
        $pick = $this->pick($reseller, $product);

        if (! $pick?->is_active) {
            return false;
        }

        $rate = ResellerBuyingRate::for($reseller);

        if ($product->has_variants) {
            $prices = [];

            foreach ($product->variants->where('is_active', true) as $variant) {
                $cost = $variant->resellerCost($rate);
                $suggested = $variant->resellerSuggestedPrice();

                // A variation with no suggested price has nothing to add the percent to.
                if ($cost !== null && $suggested !== null) {
                    $prices[$variant->getKey()] = max(round($suggested * (1 + $percent / 100), 2), $cost);
                }
            }

            if ($prices === []) {
                return false;
            }

            $pick->update(['variant_prices' => $prices]);

            return true;
        }

        $base = ResellerPricing::basePrice($product, $rate);

        if ($base === null) {
            return false;
        }

        $pick->update(['price' => max(round($product->resellerSuggestedPrice() * (1 + $percent / 100), 2), $base)]);

        return true;
    }

    protected function requirePick(Customer $reseller, Product $product): ResellerProduct
    {
        return $this->pick($reseller, $product)
            ?? throw ValidationException::withMessages(['product' => __('Add this product to your store first.')]);
    }
}
