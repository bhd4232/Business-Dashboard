<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Support\StorefrontSeo;
use App\Support\StorefrontThemeRegistry;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\View\View;

/**
 * The Market Hub wishlist and "Recently viewed" (owner decision 2026-12-20, design items 1 and 5;
 * docs/storefront-redesign/DESIGN.md §0). Both lists are kept in the visitor's browser (localStorage, per store), so a
 * guest has them too and nothing is stored about the visitor. The page and the card endpoint only draw the products
 * the browser asks for, limited to what this store sells: the company's products, or a reseller's own catalog inside
 * a reseller store.
 */
class WishlistController extends Controller
{
    /** The most products one request draws. */
    public const MAX_IDS = 40;

    public function show(Request $request): View
    {
        [$company, $setting] = $this->store($request);

        StorefrontSeo::current()->page(__('Wishlist'))->noindexFollow();

        return StorefrontThemeRegistry::page('wishlist.show', [
            'company' => $company,
            'setting' => $setting,
        ]);
    }

    /** `GET /product-cards?ids=3,1,2[&view=compact]`: the cards of those products, in the order asked. */
    public function cards(Request $request): Response
    {
        [$company, $setting] = $this->store($request);

        $ids = collect(explode(',', (string) $request->query('ids')))
            ->map(fn (string $id): int => (int) trim($id))
            ->filter(fn (int $id): bool => $id > 0)
            ->unique()
            ->take(self::MAX_IDS)
            ->values();

        $products = $ids->isEmpty() ? collect() : $this->products($request, $ids);

        $view = $request->query('view') === 'compact'
            ? 'storefront.themes.market-hub.partials.product-list-compact'
            : 'storefront.themes.market-hub.partials.product-cards';

        return response()
            ->view($view, ['products' => $products, 'company' => $company, 'setting' => $setting])
            ->header('Cache-Control', 'private, no-store')
            ->header('X-Robots-Tag', 'noindex');
    }

    /** @return array{0: Company, 1: \App\Models\StorefrontSetting} */
    protected function store(Request $request): array
    {
        $company = $request->attributes->get('storefront_company');

        abort_unless($company instanceof Company && $company->storefrontSetting?->is_published, 404);
        // Only the Market Hub theme has a wishlist.
        abort_unless($company->storefrontSetting->storefrontTheme() === StorefrontThemeRegistry::MARKET_HUB, 404);

        return [$company, $company->storefrontSetting];
    }

    /**
     * @param  Collection<int, int>  $ids
     * @return Collection<int, Product>
     */
    protected function products(Request $request, Collection $ids): Collection
    {
        $reseller = $request->attributes->get('storefront_reseller');

        $found = Product::query()
            ->with('category')
            ->whereIn('id', $ids)
            ->where('is_active', true)
            ->where('status', Product::STATUS_AVAILABLE)
            ->availableToBuy()
            ->when(
                $reseller instanceof Customer,
                fn ($query) => $query->whereIn('id', ResellerProduct::query()
                    ->where('customer_id', $reseller->getKey())
                    ->where('is_active', true)
                    ->select('product_id')),
            )
            ->withAvg(['reviews as reviews_avg_rating' => fn ($reviews) => $reviews->approved()], 'rating')
            ->withCount(['reviews as reviews_count' => fn ($reviews) => $reviews->approved()])
            ->get()
            ->keyBy('id');

        return $ids->map(fn (int $id): ?Product => $found->get($id))->filter()->values();
    }
}
