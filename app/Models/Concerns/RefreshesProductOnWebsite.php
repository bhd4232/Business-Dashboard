<?php

namespace App\Models\Concerns;

use App\Models\Product;
use App\Services\WebsiteWebhookDispatcher;
use App\Support\StorefrontListingCache;

/**
 * For rows that belong to a product page (specification rows, downloadable files): saving or removing one clears the
 * company's storefront listing cache and tells the connected website, with the same `product.updated` event a price
 * change sends, to refresh that product. A product in Trash is not announced.
 */
trait RefreshesProductOnWebsite
{
    protected static function bootRefreshesProductOnWebsite(): void
    {
        $refresh = function ($row): void {
            StorefrontListingCache::forgetCompany($row->company_id);

            $product = Product::query()->withoutTrashed()->find($row->product_id);

            if ($product) {
                app(WebsiteWebhookDispatcher::class)->dispatchProductUpdated($product);
            }
        };

        static::saved($refresh);
        static::deleted($refresh);
    }
}
