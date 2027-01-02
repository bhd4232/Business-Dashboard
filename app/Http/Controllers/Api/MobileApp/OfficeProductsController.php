<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\MobileAppStaffAccess;
use App\Support\CompanyMedia;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * ERP Products management on the mobile app (docs/mobile-app/PRODUCTS-API-PLAN.md).
 *
 * Uses Product, Category, CompanyMedia and Product::setStockFromProductForm()
 * (StockMovement ledger) directly — zero invented business rules.
 */
class OfficeProductsController extends Controller
{
    public const LIST_LIMIT = 80;

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
    ) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('inventory.view')) {
            return $this->forbidden();
        }

        $search = trim((string) $request->query('q', ''));
        $status = trim((string) $request->query('status', ''));
        $lowOnly = filter_var($request->query('low_stock', false), FILTER_VALIDATE_BOOLEAN);
        $only = (int) $request->query('company', 0);
        $category = (int) $request->query('category', 0);
        $canCreate = $user->hasPermission('inventory.create');
        $canUpdate = $user->hasPermission('inventory.update');
        $canSeeCost = $user->canSeeCostPrice();

        $items = [];

        // ?company= and ?category= (the app's website picker and category chips, 2026-12-13).
        foreach ($this->staffAccess->companiesFor($user)->when($only > 0, fn ($c) => $c->where('id', $only)) as $company) {
            $this->context->within($company, function () use ($company, $search, $status, $lowOnly, $category, $canSeeCost, &$items): void {
                $rows = Product::query()
                    ->with('category:id,name')
                    ->when($category > 0, fn (Builder $q) => $q->where('category_id', $category))
                    ->when($status !== '' && $status !== 'all', fn (Builder $q) => $q->where('status', $status))
                    ->when($lowOnly, fn (Builder $q) => $q->whereColumn('stock', '<=', 'reorder_level'))
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('name', 'like', '%'.$search.'%')
                        ->orWhere('sku', 'like', '%'.$search.'%')
                        ->orWhere('barcode', 'like', '%'.$search.'%')))
                    ->orderBy('name')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $product) {
                    $stock = (int) ($product->stock ?? 0);
                    $reorder = (int) ($product->reorder_level ?? 0);

                    $items[] = [
                        ...$this->companyKeys($company),
                        'id' => (int) $product->getKey(),
                        'name' => (string) $product->name,
                        'sku' => $product->sku,
                        'category_id' => $product->category_id ? (int) $product->category_id : null,
                        'category_name' => $product->category?->name,
                        // The buying price only for someone allowed to see it, as on the web (inventory.view_cost_price).
                        'cost_price' => $canSeeCost ? $this->decimal($product->cost_price ?? 0) : null,
                        'sale_price' => $this->decimal($product->sale_price ?: $product->price ?: 0),
                        'stock' => $stock,
                        'reorder_level' => $reorder,
                        'is_low_stock' => $stock <= $reorder,
                        'status' => (string) ($product->status ?? Product::STATUS_AVAILABLE),
                        'is_active' => (bool) $product->is_active,
                        'image_url' => $product->image ? CompanyMedia::filamentPublicUrl($product->image, $company) : null,
                    ];
                }
            });
        }

        usort($items, fn (array $a, array $b): int => strcasecmp($a['name'], $b['name']));

        return response()->json([
            'ok' => true,
            'can_create' => $canCreate,
            'can_update' => $canUpdate,
            'can_see_cost_price' => $canSeeCost,
            'items' => array_slice($items, 0, self::LIST_LIMIT),
        ]);
    }

    public function categories(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('inventory.view')) {
            return $this->forbidden();
        }

        $companies = $this->staffAccess->companiesFor($user);
        $categories = [];

        foreach ($companies as $company) {
            $this->context->within($company, function () use ($company, &$categories): void {
                foreach (Category::query()->orderBy('name')->get(['id', 'name']) as $cat) {
                    $categories[] = [
                        'company_id' => (int) $company->getKey(),
                        'id' => (int) $cat->getKey(),
                        'name' => (string) $cat->name,
                    ];
                }
            });
        }

        return response()->json([
            'ok' => true,
            'companies' => $companies->map(fn (Company $c): array => [
                'id' => (int) $c->getKey(),
                'name' => (string) $c->name,
                'currency' => strtoupper((string) ($c->currency ?: 'BDT')),
            ])->values()->all(),
            'categories' => $categories,
            // The new-product form asks for the buying price only from someone allowed to see it.
            'can_see_cost_price' => $user->canSeeCostPrice(),
            'statuses' => array_values(array_map(fn (string $label, string $key): array => [
                'key' => $key,
                'label' => __($label),
            ], Product::STATUSES, array_keys(Product::STATUSES))),
        ]);
    }

    public function show(Request $request, int $company, int $product): JsonResponse
    {
        return $this->inCompany($request, $company, 'inventory.view', function (Company $company, User $user) use ($product): JsonResponse {
            $record = Product::query()->with(['category:id,name', 'variants' => fn ($q) => $q->orderBy('id')])->findOrFail($product);

            return response()->json(['ok' => true, ...$this->productDetailPayload($company, $user, $record)]);
        });
    }

    public function store(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, 'inventory.create', function (Company $company, User $user) use ($request): JsonResponse {
            $data = $request->validate([
                'name' => ['required', 'string', 'max:200'],
                'name_bn' => ['nullable', 'string', 'max:200'],
                'sku' => ['nullable', 'string', 'max:100'],
                'category_id' => ['nullable', 'integer'],
                // The web form shows the buying price only to someone allowed to see it; the others leave it out.
                'cost_price' => [$user->canSeeCostPrice() ? 'required' : 'nullable', 'numeric', 'min:0'],
                'sale_price' => ['required', 'numeric', 'min:0'],
                'unit' => ['nullable', 'string', 'max:30'],
                'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:100000'],
                'opening_stock' => ['nullable', 'integer', 'min:0'],
                'reorder_level' => ['nullable', 'integer', 'min:0'],
                'status' => ['nullable', 'string', Rule::in(array_keys(Product::STATUSES))],
                'description' => ['nullable', 'string', 'max:2000'],
                'image' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            ]);

            $categoryId = null;
            if (! empty($data['category_id'])) {
                $category = Category::query()->find((int) $data['category_id']);
                if (! $category) {
                    return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Not found.')], 422);
                }
                $categoryId = (int) $category->getKey();
            }

            $imagePath = null;
            if ($request->hasFile('image')) {
                $imagePath = $this->storeImage($request->file('image'), $company);
            }

            $salePrice = round((float) $data['sale_price'], 2);
            $costPrice = $user->canSeeCostPrice() ? round((float) $data['cost_price'], 2) : 0.0;

            $product = DB::transaction(function () use ($company, $data, $categoryId, $imagePath, $salePrice, $costPrice): Product {
                $translations = [];
                if (filled($data['name_bn'] ?? null)) {
                    $translations['name'] = ['bn' => trim((string) $data['name_bn'])];
                }

                $sku = filled($data['sku'] ?? null)
                    ? trim((string) $data['sku'])
                    : 'PRD-'.strtoupper(substr(uniqid(), -6));

                $created = Product::query()->create([
                    'company_id' => $company->getKey(),
                    'name' => trim((string) $data['name']),
                    'sku' => $sku,
                    'category_id' => $categoryId,
                    'cost_price' => $costPrice,
                    'price' => $salePrice,
                    'sale_price' => $salePrice,
                    'stock' => 0,
                    'unit' => filled($data['unit'] ?? null) ? trim((string) $data['unit']) : 'pcs',
                    'weight_kg' => filled($data['weight_kg'] ?? null) ? round((float) $data['weight_kg'], 3) : null,
                    'reorder_level' => (int) ($data['reorder_level'] ?? 5),
                    'vat_rate' => 0,
                    'status' => (string) ($data['status'] ?? Product::STATUS_AVAILABLE),
                    'is_active' => true,
                    'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                    'image' => $imagePath,
                    'translations' => $translations !== [] ? $translations : null,
                ]);

                $opening = (int) ($data['opening_stock'] ?? 0);
                if ($opening > 0) {
                    $created->setStockFromProductForm($opening);
                }

                return $created->fresh();
            });

            $product->load(['category:id,name', 'variants']);

            return response()->json(['ok' => true, ...$this->productDetailPayload($company, $user, $product)], 201);
        });
    }

    public function update(Request $request, int $company, int $product): JsonResponse
    {
        return $this->inCompany($request, $company, 'inventory.update', function (Company $company, User $user) use ($request, $product): JsonResponse {
            $data = $request->validate([
                'name' => ['sometimes', 'required', 'string', 'max:200'],
                'name_bn' => ['nullable', 'string', 'max:200'],
                'sku' => ['nullable', 'string', 'max:100'],
                'cost_price' => ['sometimes', 'required', 'numeric', 'min:0'],
                'sale_price' => ['sometimes', 'required', 'numeric', 'min:0'],
                'reorder_level' => ['sometimes', 'required', 'integer', 'min:0'],
                'weight_kg' => ['nullable', 'numeric', 'min:0', 'max:100000'],
                'status' => ['sometimes', 'required', 'string', Rule::in(array_keys(Product::STATUSES))],
                'is_active' => ['sometimes', 'boolean'],
                'description' => ['nullable', 'string', 'max:2000'],
            ]);

            $record = Product::query()->findOrFail($product);

            if (array_key_exists('name', $data)) {
                $record->name = trim((string) $data['name']);
            }
            if (array_key_exists('name_bn', $data)) {
                $translations = is_array($record->translations) ? $record->translations : [];
                $bn = trim((string) ($data['name_bn'] ?? ''));
                if ($bn !== '') {
                    $translations['name']['bn'] = $bn;
                } else {
                    unset($translations['name']['bn']);
                }
                $record->translations = $translations;
            }
            if (array_key_exists('sku', $data) && filled($data['sku'])) {
                $record->sku = trim((string) $data['sku']);
            }
            // Someone who may not see the buying price may not change it either (the web hides the field).
            if (array_key_exists('cost_price', $data) && $user->canSeeCostPrice()) {
                $record->cost_price = round((float) $data['cost_price'], 2);
            }
            if (array_key_exists('sale_price', $data)) {
                $sale = round((float) $data['sale_price'], 2);
                $record->sale_price = $sale;
                $record->price = $sale;
            }
            if (array_key_exists('reorder_level', $data)) {
                $record->reorder_level = (int) $data['reorder_level'];
            }
            if (array_key_exists('weight_kg', $data)) {
                $record->weight_kg = filled($data['weight_kg']) ? round((float) $data['weight_kg'], 3) : null;
            }
            if (array_key_exists('status', $data)) {
                $record->status = (string) $data['status'];
            }
            if (array_key_exists('is_active', $data)) {
                $record->is_active = (bool) $data['is_active'];
            }
            if (array_key_exists('description', $data)) {
                $record->description = filled($data['description']) ? trim((string) $data['description']) : null;
            }

            $record->save();
            $record->load(['category:id,name', 'variants' => fn ($q) => $q->orderBy('id')]);

            return response()->json(['ok' => true, ...$this->productDetailPayload($company, $user, $record)]);
        });
    }

    public function uploadImage(Request $request, int $company, int $product): JsonResponse
    {
        return $this->inCompany($request, $company, 'inventory.update', function (Company $company, User $user) use ($request, $product): JsonResponse {
            $request->validate([
                'image' => ['required', 'file', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            ]);

            $record = Product::query()->findOrFail($product);
            $record->image = $this->storeImage($request->file('image'), $company);
            $record->save();
            $record->load(['category:id,name', 'variants' => fn ($q) => $q->orderBy('id')]);

            return response()->json(['ok' => true, ...$this->productDetailPayload($company, $user, $record)]);
        });
    }

    protected function storeImage(UploadedFile $file, Company $company): string
    {
        $directory = CompanyMedia::publicDirectory('products', $company);
        $disk = CompanyMedia::publicDiskName();

        return (string) $file->store($directory, $disk);
    }

    /** @return array<string, mixed> */
    protected function productDetailPayload(Company $company, User $user, Product $product): array
    {
        $translations = is_array($product->translations) ? $product->translations : [];
        $nameBn = isset($translations['name']['bn']) ? (string) $translations['name']['bn'] : null;

        return [
            ...$this->companyKeys($company),
            'id' => (int) $product->getKey(),
            'name' => (string) $product->name,
            'name_bn' => $nameBn,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'unit' => (string) ($product->unit ?: 'pcs'),
            'weight_kg' => $product->weight_kg !== null ? (float) $product->weight_kg : null,
            'category_id' => $product->category_id ? (int) $product->category_id : null,
            'category_name' => $product->category?->name,
            // The buying price only for someone allowed to see it, as on the web (inventory.view_cost_price).
            'cost_price' => $user->canSeeCostPrice() ? $this->decimal($product->cost_price ?? 0) : null,
            'can_see_cost_price' => $user->canSeeCostPrice(),
            'sale_price' => $this->decimal($product->sale_price ?: $product->price ?: 0),
            'stock' => (int) ($product->stock ?? 0),
            'reorder_level' => (int) ($product->reorder_level ?? 0),
            'status' => (string) ($product->status ?? Product::STATUS_AVAILABLE),
            'status_label' => __(Product::STATUSES[$product->status] ?? ucfirst((string) $product->status)),
            'is_active' => (bool) $product->is_active,
            'description' => $product->description,
            'image_url' => $product->image ? CompanyMedia::filamentPublicUrl($product->image, $company) : null,
            'can_update' => $user->hasPermission('inventory.update'),
            'variants' => $product->variants->map(fn (ProductVariant $v): array => [
                'id' => (int) $v->getKey(),
                'name' => (string) ($v->name ?: $v->sku ?: '#'.$v->getKey()),
                'sku' => $v->sku,
                'price' => $this->decimal($v->sale_price ?: $v->price ?: $product->sale_price ?: $product->price ?: 0),
                'stock' => (int) ($v->stock ?? 0),
            ])->values()->all(),
        ];
    }

    /** @param  callable(Company, User): JsonResponse  $read */
    protected function inCompany(Request $request, int $companyId, string $permission, callable $read): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission($permission)) {
            return $this->forbidden();
        }

        $company = $this->staffAccess->companiesFor($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        return $this->context->within($company, fn (): JsonResponse => $read($company, $user));
    }

    /** @return array{company_id: int, company_name: string, currency: string} */
    protected function companyKeys(Company $company): array
    {
        return [
            'company_id' => (int) $company->getKey(),
            'company_name' => (string) $company->name,
            'currency' => strtoupper((string) ($company->currency ?: 'BDT')),
        ];
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }

    protected function decimal(float|int|string $value): string
    {
        return number_format((float) $value, 2, '.', '');
    }
}
