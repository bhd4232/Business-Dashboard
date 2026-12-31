<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Models\Company;
use App\Models\Customer;
use App\Models\ResellerStorePage;
use App\Models\StorefrontPage;
use App\Services\CompanyStorageService;
use App\Services\ImageOptimizerService;
use App\Services\ResellerDomainDnsChecker;
use App\Support\CompanyMedia;
use App\Support\ResellerHeroSlides;
use App\Support\ResellerOwnDomain;
use App\Support\ResellerPixels;
use App\Support\ResellerStoreSetup;
use App\Support\StorefrontApi\Media;
use App\Support\StorxStoreAddress;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Setting up the reseller's store. The same fields as the portal's My Store page, so both show the same; new here is
 * the StorX address, which is chosen together with the store name, once. See docs/api/reseller-api.md.
 */
class StoreController extends ResellerApiController
{
    /** API field => customers column. */
    private const FIELDS = [
        'tagline' => 'reseller_welcome_text', 'about' => 'reseller_about', 'phone' => 'reseller_phone', 'whatsapp' => 'reseller_whatsapp',
        'facebook' => 'reseller_facebook', 'email' => 'reseller_company_email', 'address' => 'reseller_company_address',
        'ga' => 'reseller_ga_measurement_id', 'meta_pixel' => 'reseller_meta_pixel_id',
    ];

    public function show(Request $request): JsonResponse
    {
        return response()->json(['data' => $this->payload($this->reseller($request))]);
    }

    public function checkLabel(Request $request): JsonResponse
    {
        $data = $request->validate(['label' => ['required', 'string', 'max:100']]);
        $problem = StorxStoreAddress::problem($data['label'], $this->reseller($request));

        return response()->json(['data' => ['free' => $problem === null, 'message' => $problem === null ? null : StorxStoreAddress::message($problem)]]);
    }

    /** The store name and address: once. */
    public function name(Request $request): JsonResponse
    {
        $data = $request->validate(['name' => ['required', 'string', 'min:2', 'max:60'], 'label' => ['required', 'string', 'max:100']]);
        $reseller = $this->reseller($request);

        if ($problem = StorxStoreAddress::problem($data['label'], $reseller)) {
            throw ValidationException::withMessages(['label' => StorxStoreAddress::message($problem)]);
        }

        try {
            // Only while there is none yet, checked by the database: two tabs cannot both choose.
            $saved = Customer::query()->whereKey($reseller->getKey())->whereNull('storx_label')
                ->update(['storx_label' => $data['label'], 'reseller_store_name' => trim($data['name'])]);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['label' => StorxStoreAddress::message('taken')]);
        }

        return $saved
            ? response()->json(['data' => $this->payload($reseller->fresh())])
            : response()->json(['ok' => false, 'error' => 'name_already_set'], 409);
    }

    public function update(Request $request): JsonResponse
    {
        $data = $request->validate([
            'brand' => ['sometimes', 'nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'tagline' => ['sometimes', 'nullable', 'string', 'max:300'],
            'about' => ['sometimes', 'nullable', 'string', 'max:500'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:40'],
            'whatsapp' => ['sometimes', 'nullable', 'string', 'max:40'],
            'facebook' => ['sometimes', 'nullable', 'url:http,https', 'max:255'],
            'email' => ['sometimes', 'nullable', 'email', 'max:255'],
            'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            // Only ids of their own shape (as on the portal's My Store page): never code.
            'ga' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:'.ResellerPixels::GA4.'i'],
            'meta_pixel' => ['sometimes', 'nullable', 'string', 'max:20', 'regex:'.ResellerPixels::META],
        ]);
        if (filled($data['ga'] ?? null)) {
            $data['ga'] = strtoupper(trim($data['ga']));
        }
        $reseller = $this->reseller($request);
        $save = [];

        foreach (self::FIELDS as $field => $column) {
            if (array_key_exists($field, $data)) {
                $save[$column] = filled($data[$field]) ? trim((string) $data[$field]) : null;
            }
        }

        if (array_key_exists('brand', $data)) {
            $brand = ResellerStoreSetup::color($data['brand']);
            // Left alone when it is the colour already in use, so the way it was chosen in the portal is kept.
            if ($brand !== ResellerStoreSetup::color($reseller->reseller_brand_color)) {
                $save += ['reseller_brand_color' => $brand, 'reseller_color_mode' => $brand ? Customer::RESELLER_COLOR_CUSTOM : Customer::RESELLER_COLOR_THEME];
            }
        }

        $reseller->update($save);

        return response()->json(['data' => $this->payload($reseller->fresh())]);
    }

    public function logo(Request $request, ImageOptimizerService $images, CompanyStorageService $storage): JsonResponse
    {
        // The saved palette belongs to the old logo.
        return $this->picture($request, $images, $storage, 'logo', fn (string $path): array => ['reseller_logo' => $path, 'reseller_logo_palette' => null]);
    }

    public function removeLogo(Request $request): JsonResponse
    {
        $reseller = $this->reseller($request);
        // Both: with only the dark one left, that would be shown instead.
        $reseller->update(['reseller_logo' => null, 'reseller_logo_dark' => null, 'reseller_logo_palette' => null]);

        return response()->json(['data' => $this->payload($reseller->fresh())]);
    }

    /** The wide picture above the products (as the portal's My Store banner). */
    public function banner(Request $request, ImageOptimizerService $images, CompanyStorageService $storage): JsonResponse
    {
        return $this->picture($request, $images, $storage, 'banner', fn (string $path): array => ['reseller_banner_image' => $path]);
    }

    public function removeBanner(Request $request): JsonResponse
    {
        $reseller = $this->reseller($request);
        $reseller->update(['reseller_banner_image' => null]);

        return response()->json(['data' => $this->payload($reseller->fresh())]);
    }

    /** @param  \Closure(string): array<string, mixed>  $columns */
    protected function picture(Request $request, ImageOptimizerService $images, CompanyStorageService $storage, string $field, \Closure $columns): JsonResponse
    {
        $reseller = $this->reseller($request);
        $reseller->update($columns($this->storePicture($request, $images, $storage, $reseller, $field)));

        return response()->json(['data' => $this->payload($reseller->fresh())]);
    }

    /** Checks the uploaded picture in `$field` and keeps a smaller copy. Returns its path. */
    protected function storePicture(Request $request, ImageOptimizerService $images, CompanyStorageService $storage, Customer $reseller, string $field): string
    {
        // A reseller is an outside account: no SVG (it can carry scripts) and no GIF.
        $request->validate([$field => ['required', 'file', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048', 'dimensions:max_width=4000,max_height=4000']]);
        $path = $images->optimizeAndStore(
            $request->file($field), $storage->publicDirectory($reseller->company, 'reseller-logos'), CompanyMedia::publicDiskName(),
            // The banner and the slides fill the top of the store on a wide screen; a logo never renders large.
            $field === 'logo' ? ImageOptimizerService::MAX_WIDTH_COMPACT : ImageOptimizerService::MAX_WIDTH_STANDARD, 85,
        );

        if ($path === null) {
            throw ValidationException::withMessages([$field => match ($field) {
                'logo' => __('The logo could not be saved. Please try again.'),
                'banner' => __('The banner could not be saved. Please try again.'),
                default => __('The picture could not be saved. Please try again.'),
            }]);
        }

        return $path;
    }

    /** A new picture at the end of the store's top slides (ResellerHeroSlides::MAX at most). */
    public function addSlide(Request $request, ImageOptimizerService $images, CompanyStorageService $storage): JsonResponse
    {
        $reseller = $this->reseller($request);
        $slides = ResellerHeroSlides::of($reseller);

        if (count($slides) >= ResellerHeroSlides::MAX) {
            throw ValidationException::withMessages(['image' => __('A store can have :count slides. Remove one first.', ['count' => ResellerHeroSlides::MAX])]);
        }

        $slides[] = ResellerHeroSlides::make($this->storePicture($request, $images, $storage, $reseller, 'image'));
        ResellerHeroSlides::save($reseller, $slides);

        return response()->json(['data' => $this->payload($reseller->fresh())]);
    }

    /** Where a tap on the slide goes: null (all products) or "category:<slug>". */
    public function linkSlide(Request $request, string $slide): JsonResponse
    {
        $reseller = $this->reseller($request);
        $data = $request->validate(['link' => ['nullable', 'string', 'max:200', 'regex:'.ResellerHeroSlides::LINK]]);
        $slides = ResellerHeroSlides::of($reseller);
        $at = collect($slides)->search(fn (array $one): bool => $one['id'] === $slide);
        abort_if($at === false, 404);

        $slides[$at]['link'] = ResellerHeroSlides::link($data['link'] ?? null);
        ResellerHeroSlides::save($reseller, $slides);

        return response()->json(['data' => $this->payload($reseller->fresh())]);
    }

    /** A new order: `ids`, every slide once. */
    public function orderSlides(Request $request): JsonResponse
    {
        $reseller = $this->reseller($request);
        $slides = collect(ResellerHeroSlides::of($reseller))->keyBy('id');
        $data = $request->validate(['ids' => ['required', 'array', 'max:'.ResellerHeroSlides::MAX], 'ids.*' => ['required', 'string', 'distinct']]);

        if (count($data['ids']) !== $slides->count() || collect($data['ids'])->diff($slides->keys())->isNotEmpty()) {
            throw ValidationException::withMessages(['ids' => __('The slides changed in the meantime. Please reload the page.')]);
        }

        ResellerHeroSlides::save($reseller, collect($data['ids'])->map(fn (string $id): array => $slides[$id])->all());

        return response()->json(['data' => $this->payload($reseller->fresh())]);
    }

    public function removeSlide(Request $request, string $slide): JsonResponse
    {
        $reseller = $this->reseller($request);
        $slides = ResellerHeroSlides::of($reseller);
        abort_unless(collect($slides)->contains('id', $slide), 404);

        ResellerHeroSlides::save($reseller, array_values(array_filter($slides, fn (array $one): bool => $one['id'] !== $slide)));

        return response()->json(['data' => $this->payload($reseller->fresh())]);
    }

    /** The reseller's own pages on their store, as the portal's Store pages: plain text only. */
    public function pages(Request $request): JsonResponse
    {
        return response()->json(['data' => ResellerStorePage::query()->forReseller($this->reseller($request))
            ->orderBy('sort_order')->orderBy('id')->get()->map(fn (ResellerStorePage $page): array => $this->page($page))->all()]);
    }

    public function savePage(Request $request, ?ResellerStorePage $page = null): JsonResponse
    {
        $reseller = $this->reseller($request);
        abort_if($page && (int) $page->reseller_customer_id !== (int) $reseller->getKey(), 404);
        $data = $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'slug' => ['nullable', 'string', 'max:120'],
            'content' => ['required', 'string', 'max:20000'],
            'published' => ['nullable', 'boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:9999'],
        ]);

        $address = filled($data['slug'] ?? null) ? (string) $data['slug'] : (string) $data['title'];

        if ($problem = ResellerStorePage::slugProblem($reseller, $address, $page?->getKey())) {
            throw ValidationException::withMessages([filled($data['slug'] ?? null) ? 'slug' : 'title' => ResellerStorePage::slugMessage($problem)]);
        }

        $values = [
            'title' => trim($data['title']),
            'slug' => StorefrontPage::normalizeSlug($address),
            // Kept as typed: it is shown as plain text, never as HTML.
            'content' => trim($data['content']),
            'is_published' => (bool) ($data['published'] ?? false),
            'sort_order' => (int) ($data['sort_order'] ?? 0),
        ];
        $page
            ? $page->update($values)
            : $page = ResellerStorePage::query()->create($values + ['company_id' => $reseller->company_id, 'reseller_customer_id' => $reseller->getKey()]);

        return response()->json(['data' => $this->page($page->fresh())], $page->wasRecentlyCreated ? 201 : 200);
    }

    public function deletePage(Request $request, ResellerStorePage $page): JsonResponse
    {
        abort_if((int) $page->reseller_customer_id !== (int) $this->reseller($request)->getKey(), 404);
        $page->delete();

        return response()->json(['ok' => true]);
    }

    /** @return array<string, mixed> */
    protected function page(ResellerStorePage $page): array
    {
        return ['id' => (int) $page->getKey(), 'title' => $page->title, 'slug' => $page->slug, 'content' => $page->content, 'published' => (bool) $page->is_published, 'sort_order' => (int) $page->sort_order, 'updated_at' => $page->updated_at?->toIso8601String()];
    }

    /** @return array<string, mixed> */
    /**
     * The store's own domain (owner setting "own domains", off by default): what is saved, whether it is verified and
     * the StorX address to point it at (a CNAME, or an A record with the same IP address).
     */
    public function domain(Request $request): JsonResponse
    {
        $reseller = $this->reseller($request);

        return response()->json(['data' => $this->domainState($reseller)]);
    }

    /** Saves the domain, or removes it (null). A changed domain must be checked again. */
    public function saveDomain(Request $request): JsonResponse
    {
        $reseller = $this->reseller($request);

        if (! $this->domainsOn($reseller)) {
            return $this->fail('domains_off', 404);
        }

        $data = $request->validate(['domain' => ['nullable', 'string', 'max:255']]);
        $domain = Company::normalizeDomain($data['domain'] ?? null);

        if ($domain !== null && ($problem = ResellerOwnDomain::problem($domain, $reseller)) !== null) {
            throw ValidationException::withMessages(['domain' => $problem]);
        }

        if ($domain !== $reseller->reseller_custom_domain) {
            try {
                $reseller->forceFill(['reseller_custom_domain' => $domain, 'reseller_custom_domain_verified_at' => null])->save();
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['domain' => __('This domain is already used by another store.')]);
            }
        }

        return response()->json(['data' => $this->domainState($reseller->fresh())]);
    }

    /** Looks the domain up now; when it points at the store's StorX address it goes live (as "Check DNS" on My Store). */
    public function checkDomain(Request $request, ResellerDomainDnsChecker $dns): JsonResponse
    {
        $reseller = $this->reseller($request)->fresh();

        if (! $this->domainsOn($reseller) || blank($reseller->reseller_custom_domain) || blank($reseller->storx_label)) {
            return $this->fail('domains_off', 404);
        }

        $points = $dns->pointsToHost($reseller->reseller_custom_domain, (string) ResellerOwnDomain::target($reseller));

        if ($points && $reseller->reseller_custom_domain_verified_at === null) {
            $reseller->forceFill(['reseller_custom_domain_verified_at' => now()])->save();
        }

        return response()->json(['data' => ['points' => $points] + $this->domainState($reseller->fresh())]);
    }

    protected function domainsOn(Customer $reseller): bool
    {
        return (bool) $reseller->company?->reseller_custom_domains_enabled;
    }

    /** @return array{enabled: bool, domain: ?string, verified: bool, live: bool, target: ?string} */
    protected function domainState(Customer $reseller): array
    {
        $on = $this->domainsOn($reseller);

        return [
            'enabled' => $on,
            'domain' => $on ? $reseller->reseller_custom_domain : null,
            'verified' => $on && $reseller->reseller_custom_domain_verified_at !== null,
            'live' => $on && ResellerOwnDomain::liveFor($reseller) !== null,
            // Point the domain here (STORX_DOMAIN_TARGET, else the StorX address). Null until the store has its StorX address.
            'target' => $on && filled($reseller->storx_label) ? ResellerOwnDomain::target($reseller) : null,
        ];
    }

    protected function payload(Customer $reseller): array
    {
        return [
            // Null until the name is chosen.
            'label' => $reseller->storx_label,
            'suggested_label' => $reseller->storx_label ? null : StorxStoreAddress::suggestion($reseller),
            'name' => $reseller->resellerStoreName(),
            'logo' => Media::url($reseller->reseller_logo ?: $reseller->reseller_logo_dark, $reseller->company),
            'banner' => Media::url($reseller->reseller_banner_image, $reseller->company),
            // The pictures at the top of the store, in order (ResellerHeroSlides).
            'slides' => ResellerHeroSlides::forPanel($reseller, $reseller->company),
            'brand' => ResellerStoreSetup::color($reseller->reseller_brand_color),
            ...array_map(fn (string $column): ?string => $reseller->{$column}, self::FIELDS),
            'missing' => collect(ResellerStoreSetup::mandatory($reseller))->reject(fn (array $part): bool => $part['done'])->keys()->all(),
        ];
    }
}
