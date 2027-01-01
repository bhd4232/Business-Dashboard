<?php

namespace App\Http\Controllers\Api\V1\Store;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ResellerStorePage;
use App\Models\StorefrontPaymentMethod;
use App\Services\CompanyContext;
use App\Services\ResellerStoreCatalog;
use App\Services\StorefrontCheckoutService;
use App\Services\StorxBuyerService;
use App\Support\BanglishSearch;
use App\Support\ResellerHeroSlides;
use App\Support\ResellerOwnDomain;
use App\Support\ResellerPixels;
use App\Support\ResellerStorePages;
use App\Support\ResellerStoreSetup;
use App\Support\StorefrontApi\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** A reseller's public store on StorX: its look, products and pages. See docs/api/store-api.md. */
class StoreController extends Controller
{
    private const PER_PAGE = 24;

    public function __construct(
        protected CompanyContext $context,
        protected ResellerStoreCatalog $catalog,
        protected StorefrontCheckoutService $checkout,
        protected StorxBuyerService $buyers,
    ) {}

    public function show(Request $request): JsonResponse
    {
        [$company, $reseller] = $this->store($request);
        $details = ResellerStorePages::details($reseller);
        $categories = $this->catalog->categories($reseller, $company);

        return response()->json(['data' => [
            'label' => $reseller->storx_label,
            // The store's own verified domain while the company allows it: the store's main address then.
            'domain' => ResellerOwnDomain::liveFor($reseller),
            'name' => $details['store'],
            'tagline' => trim((string) $reseller->reseller_welcome_text) ?: null,
            'about' => trim((string) $reseller->reseller_about) ?: null,
            'brand' => ResellerStoreSetup::color($reseller->reseller_brand_color),
            'logo' => Media::url($reseller->reseller_logo ?: $reseller->reseller_logo_dark, $company),
            'banner' => Media::url($reseller->reseller_banner_image, $company),
            // The reseller's own pictures for the top of the store, in order: [{image, link}], link null (all products) or "category:<slug>".
            'slides' => ResellerHeroSlides::forStore($reseller, $company, array_column($categories, 'slug')),
            'phone' => $details['phone'] ?: null,
            'whatsapp' => self::whatsapp($details['whatsapp']),
            'email' => $details['email'] ?: null,
            'address' => $details['address'] ?: null,
            'facebook' => $details['facebook'] ?: null,
            // False: the store works, but search engines should not list it yet.
            'ready' => ResellerStoreSetup::ready($reseller),
            'cash_on_delivery' => $this->checkout->activePaymentMethods($company->storefrontSetting)
                ->contains(fn (StorefrontPaymentMethod $method): bool => $method->type === StorefrontPaymentMethod::TYPE_COD),
            // What a buyer of this store has to do (StorxBuyerService): prove their number to order, and may sign in.
            'buyer' => ['verification' => $this->buyers->required($company), 'accounts' => $this->buyers->accountsOn($company)],
            'categories' => $categories,
            // Only the ids, each checked against its own shape: StorX writes the script, never the reseller.
            'tracking' => [
                'ga' => ResellerPixels::valid(strtoupper((string) $reseller->reseller_ga_measurement_id), ResellerPixels::GA4),
                'meta' => ResellerPixels::valid($reseller->reseller_meta_pixel_id, ResellerPixels::META),
                // The company asks visitors first (Settings > Meta tracking): StorX waits for a yes.
                'consent_required' => (bool) $company->storefrontSetting?->meta_consent_required,
            ],
            // The reseller's own published pages, for the footer: plain text, shown at /pages/{slug}.
            'pages' => ResellerStorePage::query()->forReseller($reseller)->where('is_published', true)
                ->orderBy('sort_order')->orderBy('id')->limit(20)->get(['title', 'slug'])
                ->map(fn (ResellerStorePage $page): array => ['title' => $page->title, 'slug' => $page->slug])->all(),
        ]]);
    }

    public function products(Request $request): JsonResponse
    {
        [$company, $reseller] = $this->store($request);
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'string', 'max:191'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $query = $this->catalog->query($reseller)
            ->when($data['category'] ?? null, fn (Builder $q, string $slug) => $q->whereHas('category', fn (Builder $c) => $c->where('slug', $slug)->where('is_active', true)));

        if (filled($data['q'] ?? null)) {
            BanglishSearch::apply($query, $data['q']);
        }

        $page = $query->latest()->latest('id')->paginate(self::PER_PAGE, ['*'], 'page', $data['page'] ?? 1);

        return response()->json([
            'data' => $page->getCollection()->map(fn (Product $product): array => $this->catalog->card($product, $company))->all(),
            'total' => $page->total(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ]);
    }

    public function product(Request $request, string $label, string $slug): JsonResponse
    {
        [$company, $reseller] = $this->store($request);
        $product = $this->catalog->query($reseller)->with('specs')->where('slug', $slug)->first();

        return $product
            ? response()->json(['data' => $this->catalog->detail($product, $reseller, $company)])
            : response()->json(['ok' => false, 'error' => 'product_not_found'], 404);
    }

    /**
     * What may go in the store's sitemap: products in the reseller's own words (none yet: every store shows the
     * company's text, see `own_text`) and the reseller's own published pages.
     */
    public function sitemap(Request $request): JsonResponse
    {
        [, $reseller] = $this->store($request);

        return response()->json([
            'data' => [],
            'pages' => ResellerStorePage::query()->forReseller($reseller)->where('is_published', true)->orderBy('sort_order')->limit(200)->get(['slug', 'updated_at'])
                ->map(fn (ResellerStorePage $page): array => ['slug' => $page->slug, 'updated_at' => $page->updated_at?->toIso8601String()])->all(),
        ]);
    }

    /** About, privacy and contact, in the reseller's own name. */
    public function page(Request $request, string $label, string $page): JsonResponse
    {
        [$company, $reseller] = $this->store($request);
        $kind = ResellerStorePages::kindForSlug($page);

        if ($kind === null) {
            // One of the reseller's own pages: plain text paragraphs, no HTML is stored or sent.
            $own = ResellerStorePage::publishedFor($reseller, $page);

            return $own
                ? response()->json(['data' => ['title' => $own->title, 'paragraphs' => $own->paragraphs(), 'own' => true]])
                : response()->json(['ok' => false, 'error' => 'page_not_found'], 404);
        }

        return response()->json(['data' => [
            'title' => ResellerStorePages::title($kind),
            'paragraphs' => $kind === ResellerStorePages::CONTACT ? [] : ResellerStorePages::paragraphs($kind, $reseller, $company->storefrontSetting),
        ]]);
    }

    /** @return array{0: Company, 1: Customer} */
    protected function store(Request $request): array
    {
        return [$this->context->company(), $request->attributes->get('store_reseller')];
    }

    /** The number as wa.me wants it, with the country code. */
    protected static function whatsapp(string $digits): ?string
    {
        return $digits === '' ? null : (preg_match('/^01\d{9}$/', $digits) ? '88'.$digits : $digits);
    }
}
