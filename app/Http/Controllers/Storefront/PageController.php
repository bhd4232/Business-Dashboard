<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ResellerStorePage;
use App\Models\StorefrontPage;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Support\CompanyMedia;
use App\Support\ResellerStorePages;
use App\Support\StorefrontSeo;
use App\Support\StorefrontThemeRegistry;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PageController extends Controller
{
    public function __construct(protected CompanyContext $context) {}

    public function show(Request $request): View
    {
        [$company, $setting, $previewSlug] = $this->domainStorefront($request);

        // Read by name: under /store/{resellerSlug}/pages/{slug} the first positional argument is the reseller's.
        return $this->pageView($company, $setting, (string) $request->route('slug'), $previewSlug);
    }

    public function showPreview(Company $company, string $slug): View
    {
        $setting = $this->previewStorefront($company);

        return $this->pageView($company, $setting, $slug, $company->slug);
    }

    protected function pageView(
        Company $company,
        StorefrontSetting $setting,
        string $slug,
        ?string $previewSlug = null,
    ): View {
        // A reseller's store shows the reseller's own About / Privacy pages, never the company's pages
        // (owner request 2026-12-10); any other address there is not found.
        $reseller = request()->attributes->get('storefront_reseller');

        if ($reseller instanceof Customer) {
            $kind = ResellerStorePages::kindForSlug($slug);

            if ($kind !== null) {
                return ResellerStorePages::view($company, $setting, $reseller, $kind);
            }

            // Phase 3 CMS: a page this reseller wrote and published for
            // their own store. Another reseller's page, a draft, or a
            // company page at this address is not found here.
            $page = ResellerStorePage::publishedFor($reseller, $slug);

            abort_if($page === null, 404);

            return ResellerStorePages::customView($company, $setting, $reseller, $page);
        }

        $page = StorefrontPage::query()
            ->where('company_id', $company->getKey())
            ->forSite($setting)
            ->where('slug', StorefrontPage::normalizeSlug($slug))
            ->published()
            ->firstOrFail();

        StorefrontSeo::current()
            ->page(
                $page->meta_title ?: $page->title,
                $page->meta_description ?: ($page->excerpt ?: StorefrontSeo::excerpt($page->content)),
                CompanyMedia::publicUrl($page->cover_image, $company),
            )
            ->index();

        return StorefrontThemeRegistry::page('pages.show', [
            'company' => $company,
            'setting' => $setting,
            'previewSlug' => $previewSlug,
            'page' => $page,
        ]);
    }

    protected function domainStorefront(Request $request): array
    {
        $company = $request->attributes->get('storefront_company');

        if (! $company instanceof Company && app()->environment(['local', 'testing'])) {
            // No company is chosen on this guest route, so look across all of them on purpose (audit SEC-18).
            $company = StorefrontSetting::withoutGlobalScopes()
                ->blade()
                ->where('is_published', true)
                ->whereHas('company', fn ($query) => $query->where('is_active', true))
                ->with('company')
                ->orderBy('company_id')
                ->first()
                ?->company;
        }

        abort_unless($company instanceof Company && $company->storefrontSetting?->is_published, 404);

        $this->context->set($company);

        return [
            $company,
            $company->storefrontSetting,
            $request->attributes->has('storefront_company') ? null : $company->slug,
        ];
    }

    protected function previewStorefront(Company $company): StorefrontSetting
    {
        abort_unless(app()->environment(['local', 'testing']) || auth()->check(), 404);

        // Same gate as PreviewController::previewCompany(): a signed-in staff
        // member may only preview their own company/companies, never another
        // company's by slug (set() below would otherwise switch the scope).
        if (auth()->check()) {
            abort_unless(auth()->user()->canAccessCompany($company->getKey()), 404);
        }

        $this->context->set($company);

        return $company->storefrontSetting ?: new StorefrontSetting([
            'company_id' => $company->getKey(),
            'theme_color' => '#F59E0B',
            'meta_title' => $company->name,
            'is_published' => true,
        ]);
    }
}
