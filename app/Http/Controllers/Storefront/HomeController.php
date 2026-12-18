<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Reseller\ResellerGuideController;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductCarousel;
use App\Models\StorefrontSlide;
use App\Services\CompanyContext;
use App\Support\CompanyMedia;
use App\Support\ResellerReturningVisitor;
use App\Support\StorefrontListingCache;
use App\Support\StorefrontSchema;
use App\Support\StorefrontSeo;
use App\Support\StorefrontThemeRegistry;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class HomeController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        $company = $request->attributes->get('storefront_company');

        if (! $company instanceof Company) {
            // reseller.<domain> itself is the reseller program's landing page, for visitors who are new
            // to it; a signed-in reseller goes to the dashboard and a returning one to the sign-in page.
            $portal = $request->attributes->get('reseller_portal_company');

            if ($portal instanceof Company) {
                app(CompanyContext::class)->set($portal);

                return ResellerReturningVisitor::redirectFor($request) ?? app(ResellerGuideController::class)($request);
            }

            // The app's own domain (e.g. app.zamzamint.com — the Filament admin
            // panel and the Android app both load this host) has no storefront
            // company; send it straight into /admin instead of the generic
            // marketing page. Any other unmatched host keeps the marketing page.
            if ($this->isAppOwnDomain($request)) {
                return redirect('/admin');
            }

            return view('marketing.home');
        }

        $setting = $company->storefrontSetting;

        abort_unless($setting?->is_published, 404);

        // Home page listings are identical for every visitor of this company
        // and change only when an admin edits a product/category/setting (all
        // of which bump this cache — see StorefrontListingCache), so caching
        // them keeps a busy storefront from re-running the same query on
        // every single page load.
        $listing = StorefrontListingCache::home($company->getKey(), fn (): array => [
            'categories' => Category::query()
                ->where('is_active', true)
                ->whereHas('products', fn ($query) => $query->where('is_active', true)->where('status', Product::STATUS_AVAILABLE)->availableToBuy())
                ->orderBy('name')
                ->take(8)
                ->get(),
            'products' => Product::query()
                ->with('category')
                ->where('is_active', true)
                ->where('status', Product::STATUS_AVAILABLE)
                ->availableToBuy()
                ->latest()
                ->take(23)
                ->get(),
            // How many products a visitor can buy: the Market Hub home's "See all products (N)" button.
            'product_count' => Product::query()
                ->where('is_active', true)
                ->where('status', Product::STATUS_AVAILABLE)
                ->availableToBuy()
                ->count(),
        ]);

        $carousels = ProductCarousel::forHomepage();

        // The Market Hub product card shows stars only when the page loaded the approved-review average and count.
        if ($setting->storefrontTheme() === StorefrontThemeRegistry::MARKET_HUB) {
            $this->loadRatings($listing['products']->concat($carousels->flatMap->products));
        }

        $homeUrl = route('marketing.home');

        StorefrontSeo::current()->page(null)->index()->jsonLd(
            StorefrontSchema::organization($company, $setting, $homeUrl, CompanyMedia::publicUrl($setting->logo, $company)),
            StorefrontSchema::website($setting->meta_title ?: $company->name, $homeUrl, route('storefront.products.index')),
        );

        return view($setting->homepageView(), [
            'company' => $company,
            'setting' => $setting,
            'categories' => $listing['categories'],
            'products' => $listing['products'],
            'productCount' => $listing['product_count'] ?? null,
            'carousels' => $carousels,
            'slides' => StorefrontSlide::forCompanyTheme($company->getKey(), $setting->storefrontTheme(), $setting->homepageTemplate(), $setting),
        ]);
    }

    /**
     * Sets reviews_avg_rating / reviews_count (approved reviews only) on the given products with one query. The same
     * product may appear several times (the newest list and the carousels); every copy gets the values.
     *
     * @param  Collection<int, Product>  $products
     */
    protected function loadRatings(Collection $products): void
    {
        $ids = $products->map(fn (Product $product): int => (int) $product->getKey())->unique()->values();

        if ($ids->isEmpty()) {
            return;
        }

        $ratings = Product::query()
            ->whereKey($ids->all())
            ->select('products.id')
            ->withAvg(['reviews as reviews_avg_rating' => fn ($query) => $query->approved()], 'rating')
            ->withCount(['reviews as reviews_count' => fn ($query) => $query->approved()])
            ->get()
            ->keyBy('id');

        $products->each(function (Product $product) use ($ratings): void {
            $rating = $ratings->get($product->getKey());

            $product->setAttribute('reviews_avg_rating', $rating?->getAttribute('reviews_avg_rating'));
            $product->setAttribute('reviews_count', (int) ($rating?->getAttribute('reviews_count') ?? 0));
            $product->syncOriginalAttributes(['reviews_avg_rating', 'reviews_count']);
        });
    }

    protected function isAppOwnDomain(Request $request): bool
    {
        $appHost = config('app.admin_host');

        return is_string($appHost) && $appHost !== '' && strcasecmp($request->getHost(), $appHost) === 0;
    }
}
