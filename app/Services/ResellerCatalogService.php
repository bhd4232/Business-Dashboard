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
    public function setPrice(Customer $reseller, Product $product, ?float $price, ?ResellerBuyingRate $rate = null): void
    {
        $pick = $this->requirePick($reseller, $product);
        $base = ResellerPricing::basePrice($product, $rate ?? $this->rate($reseller));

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
    public function setVariantPrices(Customer $reseller, Product $product, array $prices, ?ResellerBuyingRate $rate = null): void
    {
        $pick = $this->requirePick($reseller, $product);
        $rate ??= $this->rate($reseller);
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
     * What this reseller pays on top of the company's wholesale rate: the company's cost per unit and, for a member of a
     * leader's team, the leader's share (ResellerBuyingRate). Never a bare number, so no caller can leave the share out.
     */
    public function rate(Customer $reseller): ResellerBuyingRate
    {
        return ResellerBuyingRate::for($reseller);
    }

    protected function requirePick(Customer $reseller, Product $product): ResellerProduct
    {
        return $this->pick($reseller, $product)
            ?? throw ValidationException::withMessages(['product' => __('Add this product to your store first.')]);
    }
}
