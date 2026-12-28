<?php

namespace App\Services;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ResellerProduct;
use Illuminate\Database\Eloquent\Builder;

/**
 * The cart of a reseller's own store (StorX): only products that reseller sells, at their prices, with what they pay
 * recorded on each line so the order earns them their profit. The company's own offer prices, wholesale tiers and
 * "price hidden on the website" setting belong to the company's website and do not apply here. ResellerPricing must
 * be active (ResolveStorxStore).
 */
class ResellerStoreCartResolver extends StorefrontApiCartResolver
{
    public function __construct(StorefrontCatalogService $catalog, protected ResellerPricing $pricing)
    {
        parent::__construct($catalog);
    }

    protected function products(): Builder
    {
        return parent::products()->whereIn('products.id', ResellerProduct::query()
            ->where('customer_id', $this->pricing->reseller()?->getKey())
            ->where('is_active', true)
            ->select('product_id'));
    }

    protected function hasPublicPrice(Product $product): bool
    {
        return true;
    }

    protected function sellable(Product $product, ?ProductVariant $variant): bool
    {
        return ! ($variant && $this->pricing->variantBlocked($variant)) && $this->unitPrice($product, $variant, 1) > 0;
    }

    protected function unitPrice(Product $product, ?ProductVariant $variant, int $quantity): float
    {
        return $variant ? $variant->effectiveSalePrice() : $product->priceForQuantity($quantity);
    }

    protected function basePrice(Product $product, ?ProductVariant $variant): ?float
    {
        return $variant ? $this->pricing->variantBasePriceFor($variant) : $this->pricing->basePriceFor($product);
    }

    protected function teamShare(Product $product, ?ProductVariant $variant): ?float
    {
        return $this->pricing->teamShareFor($product, $variant);
    }
}
