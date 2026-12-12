<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductDocument;
use App\Models\ProductSpec;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\MobileAppStaffAccess;
use App\Support\CompanyMedia;
use App\Support\Lang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * The website part of a product on the IMS app (website-admin move; owner 2026-12-12: "product upload / product
 * control" from the app). The same fields as the web form's website sections (ProductWebsiteSections) and the
 * gallery of ProductForm: brand, model number, availability label, short description, lead time, minimum order
 * text (each text with its Bangla), show price, pre-order, the specification table, the gallery pictures and the
 * SEO texts. Name, prices, stock, the main picture and the description stay on OfficeProductsController.
 *
 * Permissions are the product ones the app already uses: `inventory.view` to read, `inventory.update` to change.
 * The download files (datasheets, manuals) are shown, but added and removed on the web.
 */
class OfficeWebsiteProductController extends Controller
{
    /** As the web form's gallery (ProductForm: maxFiles 10). */
    public const MAX_GALLERY = 10;

    public const MAX_SPECS = 60;

    public const PICTURE_MAX_KB = 5120;

    /** Field => max length (as the migrations and the web form); each also takes `<field>_bn`. */
    private const TEXTS = [
        'short_description' => 500,
        'lead_time' => 191,
        'moq_text' => 191,
        'meta_title' => 191,
        'meta_description' => 320,
    ];

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
    ) {}

    public function show(Request $request, int $company, int $product): JsonResponse
    {
        return $this->inCompany($request, $company, 'inventory.view', function (Company $company, User $user) use ($product): JsonResponse {
            return response()->json(['ok' => true, ...$this->payload($company, $user, Product::query()->findOrFail($product))]);
        });
    }

    public function update(Request $request, int $company, int $product): JsonResponse
    {
        return $this->inCompany($request, $company, 'inventory.update', function (Company $company, User $user) use ($request, $product): JsonResponse {
            $rules = [
                'brand' => ['sometimes', 'nullable', 'string', 'max:255'],
                'model_number' => ['sometimes', 'nullable', 'string', 'max:120'],
                'availability_mode' => ['sometimes', 'required', 'string', Rule::in(array_keys(Product::AVAILABILITY_MODES))],
                'show_price' => ['sometimes', 'boolean'],
                'is_preorder' => ['sometimes', 'boolean'],
                'specs' => ['sometimes', 'array', 'max:'.self::MAX_SPECS],
                'specs.*.label' => ['required', 'string', 'max:191'],
                'specs.*.label_bn' => ['nullable', 'string', 'max:191'],
                'specs.*.value' => ['required', 'string', 'max:2000'],
                'specs.*.value_bn' => ['nullable', 'string', 'max:2000'],
            ];

            foreach (self::TEXTS as $field => $max) {
                $rules[$field] = ['sometimes', 'nullable', 'string', 'max:'.$max];
                $rules[$field.'_bn'] = ['sometimes', 'nullable', 'string', 'max:'.$max];
            }

            $data = $request->validate($rules);
            $record = Product::query()->findOrFail($product);

            DB::transaction(function () use ($record, $data): void {
                foreach (['brand', 'model_number'] as $field) {
                    if (array_key_exists($field, $data)) {
                        $record->setAttribute($field, $this->clean($data[$field]));
                    }
                }

                foreach (['availability_mode', 'show_price', 'is_preorder'] as $field) {
                    if (array_key_exists($field, $data)) {
                        $record->setAttribute($field, $data[$field]);
                    }
                }

                foreach (array_keys(self::TEXTS) as $field) {
                    if (array_key_exists($field, $data)) {
                        $record->setAttribute($field, $this->clean($data[$field]));
                    }

                    if (array_key_exists($field.'_bn', $data)) {
                        $record->setTranslation($field, 'bn', $this->clean($data[$field.'_bn']));
                    }
                }

                $record->save();

                if (array_key_exists('specs', $data)) {
                    $this->replaceSpecs($record, $data['specs']);
                }
            });

            return response()->json(['ok' => true, 'message' => __('Saved.'), ...$this->payload($company, $user, $record->refresh())]);
        });
    }

    /** Adds one picture to the gallery, or removes one (`remove` = its path). */
    public function gallery(Request $request, int $company, int $product): JsonResponse
    {
        return $this->inCompany($request, $company, 'inventory.update', function (Company $company, User $user) use ($request, $product): JsonResponse {
            $data = $request->validate([
                'remove' => ['sometimes', 'nullable', 'string', 'max:500'],
                'picture' => ['required_without:remove', 'nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:'.self::PICTURE_MAX_KB],
            ]);

            $record = Product::query()->findOrFail($product);
            $gallery = array_values(array_filter((array) ($record->gallery_images ?? []), fn ($path): bool => is_string($path) && $path !== ''));

            if (filled($data['remove'] ?? null)) {
                // The file itself stays, as on the web: the Media Hub or another product may still use it.
                $record->gallery_images = array_values(array_filter($gallery, fn (string $path): bool => $path !== $data['remove']));
                $record->save();

                return response()->json(['ok' => true, 'message' => __('Picture removed.'), ...$this->payload($company, $user, $record->refresh())]);
            }

            if (count($gallery) >= self::MAX_GALLERY) {
                return $this->refused(__('A product can have at most :count gallery pictures. Remove one first.', ['count' => self::MAX_GALLERY]));
            }

            $path = $request->file('picture')->store(CompanyMedia::publicDirectory('products/gallery', $company), CompanyMedia::publicDiskName());

            if (! is_string($path) || $path === '') {
                return $this->refused(__('The picture could not be saved. Please try again.'));
            }

            $gallery[] = $path;
            $record->gallery_images = $gallery;
            $record->save();

            return response()->json(['ok' => true, 'message' => __('Picture saved.'), ...$this->payload($company, $user, $record->refresh())]);
        });
    }

    /** @param  list<array<string, mixed>>  $rows */
    protected function replaceSpecs(Product $product, array $rows): void
    {
        $product->specs()->get()->each->delete();

        foreach (array_values($rows) as $index => $row) {
            $spec = new ProductSpec([
                'label' => trim((string) $row['label']),
                'value' => trim((string) $row['value']),
                'sort_order' => $index + 1,
            ]);
            $spec->product()->associate($product);
            $spec->setTranslation('label', 'bn', $this->clean($row['label_bn'] ?? null));
            $spec->setTranslation('value', 'bn', $this->clean($row['value_bn'] ?? null));
            $spec->save();
        }
    }

    /** @return array<string, mixed> */
    protected function payload(Company $company, User $user, Product $product): array
    {
        $product->loadMissing(['specs', 'documents']);
        $texts = [];

        foreach (array_keys(self::TEXTS) as $field) {
            $texts[$field] = $product->getAttribute($field);
            $texts[$field.'_bn'] = $product->translationFor($field, 'bn');
        }

        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'id' => (int) $product->getKey(),
            'name' => (string) $product->name,
            'slug' => $product->slug,
            'brand' => $product->brand,
            'model_number' => $product->model_number,
            'availability_mode' => (string) ($product->availability_mode ?: Product::AVAILABILITY_AUTO),
            'availability_options' => collect(Lang::map(Product::AVAILABILITY_MODES))
                ->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values()->all(),
            'show_price' => $product->showsPriceOnWebsite(),
            'is_preorder' => (bool) $product->is_preorder,
            ...$texts,
            'specs' => $product->specs->map(fn (ProductSpec $spec): array => [
                'label' => (string) $spec->label,
                'label_bn' => $spec->translationFor('label', 'bn'),
                'value' => (string) $spec->value,
                'value_bn' => $spec->translationFor('value', 'bn'),
            ])->values()->all(),
            'gallery' => collect((array) ($product->gallery_images ?? []))
                ->filter(fn ($path): bool => is_string($path) && $path !== '')
                ->map(fn (string $path): array => ['path' => $path, 'url' => $this->url($path, $company)])
                ->values()->all(),
            'max_gallery' => self::MAX_GALLERY,
            'documents' => $product->documents->map(fn (ProductDocument $document): array => [
                'title' => (string) ($document->translated('title') ?: $document->kind),
                'kind' => (string) $document->kind,
            ])->values()->all(),
            'can_update' => $user->hasPermission('inventory.update'),
        ];
    }

    protected function url(string $path, Company $company): ?string
    {
        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return CompanyMedia::filamentPublicUrl($path, $company) ?? Storage::disk(CompanyMedia::publicDiskName())->url($path);
    }

    protected function clean(mixed $value): ?string
    {
        $text = trim((string) $value);

        return $text === '' ? null : $text;
    }

    /** @param  callable(Company, User): JsonResponse  $read */
    protected function inCompany(Request $request, int $companyId, string $permission, callable $read): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission($permission)) {
            return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
        }

        $company = $this->staffAccess->companiesFor($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        return $this->context->within($company, fn (): JsonResponse => $read($company, $user));
    }

    protected function refused(string $message): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'refused', 'message' => $message], 422);
    }
}
