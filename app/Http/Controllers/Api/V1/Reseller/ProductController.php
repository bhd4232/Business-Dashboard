<?php

namespace App\Http\Controllers\Api\V1\Reseller;

use App\Http\Controllers\Reseller\ResellerProductPhotosController;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\ResellerProduct;
use App\Services\CompanyContext;
use App\Services\ResellerCatalogService;
use App\Services\ResellerPricing;
use App\Support\BanglishSearch;
use App\Support\ResellerBuyingRate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The company's products as this reseller sees them: what they pay, the
 * suggested price and their own price. The company's purchase cost and
 * wholesale tiers are never sent.
 */
class ProductController extends ResellerApiController
{
    private const PER_PAGE = 24;

    public function __construct(protected ResellerCatalogService $catalog) {}

    public function index(Request $request): JsonResponse
    {
        $data = $request->validate([
            'q' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'show' => ['nullable', 'in:all,mine,not_mine'],
            'page' => ['nullable', 'integer', 'min:1', 'max:10000'],
        ]);
        $mine = ResellerProduct::query()->where('customer_id', $this->reseller($request)->getKey())->where('is_active', true)->select('product_id');

        $matching = function () use ($data): Builder {
            $query = $this->catalog->query();

            if (filled($data['q'] ?? null)) {
                BanglishSearch::apply($query, $data['q']);
            }

            return $query->when($data['category'] ?? null, fn (Builder $q, $id): Builder => $q->where('category_id', $id));
        };

        $all = $matching()->count();
        $inStore = $matching()->whereIn('products.id', $mine)->count();
        $page = $matching()
            ->when(($data['show'] ?? null) === 'mine', fn (Builder $q): Builder => $q->whereIn('products.id', $mine))
            ->when(($data['show'] ?? null) === 'not_mine', fn (Builder $q): Builder => $q->whereNotIn('products.id', $mine))
            ->with(['category:id,name', 'variants'])
            ->orderBy('name')->orderBy('id')
            ->paginate(self::PER_PAGE, ['*'], 'page', $data['page'] ?? 1);

        $picks = ResellerProduct::query()
            ->where('customer_id', $this->reseller($request)->getKey())
            ->whereIn('product_id', $page->pluck('id'))
            ->get()->keyBy('product_id');

        return response()->json([
            'data' => $page->getCollection()->map(fn (Product $product): array => $this->row($request, $product, $picks->get($product->getKey())))->all(),
            'counts' => ['all' => $all, 'mine' => $inStore, 'not_mine' => $all - $inStore],
            'categories' => $this->catalog->query()->whereNotNull('category_id')->with('category:id,name')->select(['id', 'category_id'])->get()
                ->pluck('category.name', 'category_id')->filter()->sort()
                ->map(fn (string $name, int $id): array => ['id' => $id, 'name' => $name])->values()->all(),
            'page' => $page->currentPage(),
            'pages' => $page->lastPage(),
        ]);
    }

    /** Puts the product in or out of the reseller's store and sets their price ("price", or "option_prices" by variation). */
    public function update(Request $request, int $product): JsonResponse
    {
        $data = $request->validate([
            'in_store' => ['required', 'boolean'],
            'price' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
            'option_prices' => ['nullable', 'array', 'max:200'],
            'option_prices.*' => ['nullable', 'numeric', 'min:0', 'max:999999999'],
        ]);
        $reseller = $this->reseller($request);
        $record = $this->catalog->query()->with(['category:id,name', 'variants'])->findOrFail($product);

        // A price that is refused leaves the store as it was.
        DB::transaction(function () use ($data, $reseller, $record): void {
            $this->catalog->setInStore($reseller, $record, (bool) $data['in_store']);

            if (! $data['in_store']) {
                return;
            }

            if ($record->has_variants && array_key_exists('option_prices', $data)) {
                $this->catalog->setVariantPrices($reseller, $record, $data['option_prices'] ?? []);
            } elseif (! $record->has_variants && array_key_exists('price', $data)) {
                $this->catalog->setPrice($reseller, $record, $data['price'] === null ? null : (float) $data['price']);
            }
        });

        return response()->json(['data' => $this->row($request, $record, $this->catalog->pick($reseller, $record))]);
    }

    /**
     * Many products at once: the suggested price + `percent`, never below what the reseller pays, as the portal's
     * "Set price = suggested + %". Products not in their store, or with nothing to price from, are skipped and counted.
     */
    public function prices(Request $request): JsonResponse
    {
        $data = $request->validate([
            'products' => ['required', 'array', 'min:1', 'max:200'],
            'products.*' => ['integer'],
            'percent' => ['required', 'numeric', 'min:-100', 'max:1000'],
        ]);
        $reseller = $this->reseller($request);
        $records = $this->catalog->query()->with('variants')->whereIn('id', array_unique(array_map('intval', $data['products'])))->get();
        $updated = $records->filter(fn (Product $product): bool => $this->catalog->setFromSuggested($reseller, $product, (float) $data['percent']))->count();

        return response()->json(['data' => ['updated' => $updated, 'skipped' => count(array_unique($data['products'])) - $updated]]);
    }

    /** The product's own photos as a zip, for posting on Facebook or WhatsApp; only what the reseller's list offers. */
    public function photos(Request $request, int $product, CompanyContext $context): Response
    {
        $record = $this->catalog->query()->findOrFail($product);
        $zip = ResellerProductPhotosController::zip($record, $context->company());
        abort_if($zip === null, 404);
        $contents = (string) file_get_contents($zip);
        @unlink($zip);

        return response($contents, 200, [
            'Content-Type' => 'application/zip',
            'Content-Disposition' => 'attachment; filename="'.(Str::slug($record->name ?: $record->sku) ?: 'product').'-photos.zip"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** @return array<string, mixed> */
    protected function row(Request $request, Product $product, ?ResellerProduct $pick): array
    {
        $rate = ResellerBuyingRate::for($this->reseller($request));
        $inStore = (bool) $pick?->is_active;
        $saved = $inStore && is_array($pick?->variant_prices) ? $pick->variant_prices : [];
        $suggested = round((float) $product->resellerSuggestedPrice(), 2);
        $cost = $product->has_variants ? null : ResellerPricing::basePrice($product, $rate);

        return [
            'id' => (int) $product->getKey(),
            'name' => $product->name,
            'sku' => $product->sku,
            // The address of its page on the reseller's StorX store (/product/{slug}), for sharing.
            'slug' => $product->slug,
            'category' => $product->category?->name,
            'image' => $this->photo($product),
            'stock' => (int) $product->stock,
            'preorder' => (bool) $product->is_preorder,
            'in_store' => $inStore,
            // Null = no wholesale rate: it sells at the normal price and the reseller cannot set one.
            'cost' => $cost,
            'suggested' => $product->has_variants ? null : $suggested,
            // What the reseller's customer pays: never below the cost, as on their store.
            'price' => $inStore && ! $product->has_variants ? round(max($cost === null ? $suggested : (float) ($pick->price ?? $suggested), $cost ?? 0), 2) : null,
            'options' => $product->has_variants
                ? $product->variants->where('is_active', true)->map(fn (ProductVariant $variant): array => [
                    'id' => (int) $variant->getKey(),
                    'name' => $variant->label() ?: ($variant->sku ?: '#'.$variant->getKey()),
                    'stock' => (int) $variant->stock,
                    'cost' => $variant->resellerCost($rate),
                    'suggested' => $variant->resellerSuggestedPrice(),
                    'price' => $inStore ? ResellerPricing::variantPrice($variant, isset($saved[$variant->getKey()]) ? (float) $saved[$variant->getKey()] : null, $rate) : null,
                ])->values()->all()
                : [],
        ];
    }
}
