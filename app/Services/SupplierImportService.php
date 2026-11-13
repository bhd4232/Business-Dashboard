<?php

namespace App\Services;

use App\Jobs\ImportSupplierMediaJob;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Purchase;
use App\Models\PurchaseItem;
use App\Models\Supplier;
use App\Models\SupplierImport;
use App\Models\SupplierImportMedia;
use App\Models\Warehouse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Turns a reviewed extension capture into a draft purchase and an
 * Upcoming/pre-order product. Media (the extension's browser uploads or the
 * original CDN URLs) is copied by a queued job after the transaction, so a
 * slow CDN never blocks the admin screen.
 */
class SupplierImportService
{
    /** Only real product pages on a configured marketplace. */
    public function isAllowedPage(string $source, string $url): bool
    {
        $definition = config("supplier_import.sources.{$source}");

        if (! is_array($definition)) {
            return false;
        }

        $host = strtolower((string) parse_url($url, PHP_URL_HOST));
        $scheme = strtolower((string) parse_url($url, PHP_URL_SCHEME));

        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return false;
        }

        foreach ($definition['pages'] ?? [] as $domain) {
            if ($this->hostIs($host, $domain)) {
                return true;
            }
        }

        return false;
    }

    public function isAllowedMediaUrl(string $url): bool
    {
        $host = strtolower((string) parse_url($url, PHP_URL_HOST));

        if ($host === '') {
            return false;
        }

        foreach (config('supplier_import.sources', []) as $definition) {
            foreach ($definition['media'] ?? [] as $domain) {
                if ($this->hostIs($host, $domain)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array{product_name:string,cost_price:float|int|string,sale_price:float|int|string,preorder_advance_percent?:int,quantity:int,supplier_id:int,warehouse_id:int,use_variants?:bool}  $review
     */
    public function import(SupplierImport $import, array $review): Purchase
    {
        [$item, $salePrice] = $this->reviewItem($import, $review);

        $quantity = max(1, (int) $review['quantity']);
        $costPrice = max(0, (float) $review['cost_price']);
        $advance = max(1, min(100, (int) ($review['preorder_advance_percent'] ?? 100)));
        $variants = $this->variantRows($item, $review);

        if (! Supplier::query()->withoutGlobalScopes()->where('company_id', $import->company_id)->whereKey((int) $review['supplier_id'])->exists()) {
            throw ValidationException::withMessages([
                'supplier_id' => __('Please select a supplier of this company.'),
            ]);
        }

        $warehouseId = Warehouse::query()
            ->withoutGlobalScopes()
            ->where('company_id', $import->company_id)
            ->whereKey((int) $review['warehouse_id'])
            ->value('id')
            ?: Warehouse::defaultIdForCompany((int) $import->company_id);

        if (! $warehouseId) {
            throw ValidationException::withMessages([
                'warehouse_id' => __('Please select a warehouse.'),
            ]);
        }

        return DB::transaction(function () use ($import, $review, $item, $salePrice, $quantity, $costPrice, $advance, $variants, $warehouseId): Purchase {
            $product = $this->createImportedProduct($import, $item, $review, $salePrice, $costPrice, $advance, $variants, preorder: true, active: true);

            $purchase = Purchase::query()->create([
                'company_id' => $import->company_id,
                'warehouse_id' => $warehouseId,
                'supplier_id' => (int) $review['supplier_id'],
                'purchase_date' => now()->toDateString(),
                'status' => Purchase::STATUS_DRAFT,
                'note' => __('Imported from :source: :url', [
                    'source' => SupplierImport::SOURCES[$import->source] ?? $import->source,
                    'url' => $import->source_url,
                ]),
                'update_cost_price' => true,
            ]);

            PurchaseItem::query()->create([
                'company_id' => $import->company_id,
                'purchase_id' => $purchase->getKey(),
                'product_id' => $product->getKey(),
                'quantity' => $quantity,
                'unit_cost' => $costPrice,
            ]);

            $product->forceFill(['awaiting_purchase_id' => $purchase->getKey()])->saveQuietly();
            $this->finishImport($import, $product, $purchase);

            return $purchase;
        });
    }

    /**
     * Import only a catalog/research product: no purchase, supplier, quantity
     * or warehouse. It stays inactive until staff publish it.
     *
     * @param  array{product_name:string,cost_price:float|int|string,sale_price:float|int|string,use_variants?:bool}  $review
     */
    public function importCatalog(SupplierImport $import, array $review): Product
    {
        [$item, $salePrice] = $this->reviewItem($import, $review);
        $costPrice = max(0, (float) $review['cost_price']);
        $variants = $this->variantRows($item, $review);

        return DB::transaction(function () use ($import, $review, $item, $salePrice, $costPrice, $variants): Product {
            $product = $this->createImportedProduct($import, $item, $review, $salePrice, $costPrice, 100, $variants, preorder: false, active: false);
            $this->finishImport($import, $product);

            return $product;
        });
    }

    /**
     * @param  array<string, mixed>  $review
     * @return array{0: array<string, mixed>, 1: float}
     */
    protected function reviewItem(SupplierImport $import, array $review): array
    {
        if ($import->status !== SupplierImport::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'import' => __('This supplier capture has already been imported or discarded.'),
            ]);
        }

        $item = $import->payload['items'][0] ?? null;

        if (! is_array($item)) {
            throw ValidationException::withMessages([
                'import' => __('This supplier capture has no product data.'),
            ]);
        }

        $salePrice = (float) ($review['sale_price'] ?? 0);

        if ($salePrice <= 0) {
            throw ValidationException::withMessages([
                'sale_price' => __('Enter the selling price before importing.'),
            ]);
        }

        return [$item, $salePrice];
    }

    /** @return Collection<int, array<string, mixed>> */
    protected function variantRows(array $item, array $review)
    {
        return (bool) ($review['use_variants'] ?? true)
            ? collect($item['variants'] ?? [])->filter(fn ($variant): bool => is_array($variant))->values()
            : collect();
    }

    /** @param Collection<int, array<string, mixed>> $variants */
    protected function createImportedProduct(
        SupplierImport $import,
        array $item,
        array $review,
        float $salePrice,
        float $costPrice,
        int $advance,
        $variants,
        bool $preorder,
        bool $active,
    ): Product {
        $hasVariants = $variants->isNotEmpty();
        $supplierId = filled($review['supplier_id'] ?? null) ? (int) $review['supplier_id'] : null;

        $product = Product::query()->create([
            'company_id' => $import->company_id,
            'supplier_id' => $supplierId,
            'supplier_url' => $import->source_url,
            'name' => trim((string) $review['product_name']),
            'description' => $this->cleanDescription((string) ($item['description'] ?? '')),
            'sku' => $this->nextImportSku(),
            'unit' => 'pcs',
            'brand' => SupplierImport::SOURCES[$import->source] ?? null,
            'cost_price' => $costPrice,
            'sale_price' => $salePrice,
            'price' => $salePrice,
            'stock' => 0,
            'reorder_level' => 0,
            'vat_rate' => 0,
            'is_active' => $active,
            'status' => $preorder ? Product::STATUS_COMING_SOON : Product::STATUS_AVAILABLE,
            'is_preorder' => $preorder,
            'preorder_advance_percent' => $preorder ? $advance : null,
            'has_variants' => $hasVariants,
            'variant_attributes' => $hasVariants ? $this->variantAttributes($variants->all()) : null,
        ]);

        foreach ($variants as $index => $variant) {
            ProductVariant::query()->create([
                'company_id' => $import->company_id,
                'product_id' => $product->getKey(),
                'sku' => $this->nextImportSku('VAR'),
                'options' => $this->cleanOptions($variant['options'] ?? []),
                'cost_price' => (float) ($variant['price'] ?? $costPrice),
                'sale_price' => $salePrice,
                'stock' => 0,
                'is_active' => true,
                'sort_order' => $index,
            ]);
        }

        return $product;
    }

    protected function finishImport(SupplierImport $import, Product $product, ?Purchase $purchase = null): void
    {
        $import->forceFill([
            'status' => SupplierImport::STATUS_IMPORTED,
            'purchase_id' => $purchase?->getKey(),
            'title' => $product->name,
        ])->save();

        $item = $import->payload['items'][0] ?? [];

        if (! is_array($item)) {
            return;
        }

        ImportSupplierMediaJob::dispatch(
            (int) $product->getKey(),
            (int) $import->company_id,
            array_values(array_filter($item['images'] ?? [], 'is_string')),
            array_values(array_filter($item['videos'] ?? [], 'is_string')),
            array_map('intval', array_values(array_filter($item['uploaded_images'] ?? [], 'is_numeric'))),
            array_map('intval', array_values(array_filter($item['uploaded_videos'] ?? [], 'is_numeric'))),
        )->afterCommit();
    }

    /**
     * Discard a capture and remove the extension's private media uploads.
     */
    public function discard(SupplierImport $import): void
    {
        if ($import->status !== SupplierImport::STATUS_PENDING) {
            return;
        }

        DB::transaction(function () use ($import): void {
            $disk = app(CompanyStorageService::class)->privateDiskName();
            $media = SupplierImportMedia::query()
                ->where('supplier_import_id', $import->getKey())
                ->get();

            foreach ($media as $row) {
                try {
                    Storage::disk($disk)->delete($row->path);
                } catch (Throwable) {
                    // A media row that cannot be removed still goes; a
                    // leftover private file is better than a stuck capture.
                }

                $row->delete();
            }

            $import->forceFill(['status' => SupplierImport::STATUS_DISCARDED])->save();
        });
    }

    protected function nextImportSku(string $prefix = 'IMP'): string
    {
        do {
            $sku = $prefix.'-'.Str::upper(Str::random(10));
        } while (Product::query()->withoutGlobalScopes()->where('sku', $sku)->exists());

        return $sku;
    }

    /** @param list<array<string, mixed>> $variants */
    protected function variantAttributes(array $variants): array
    {
        $keys = [];

        foreach ($variants as $variant) {
            foreach (array_keys($this->cleanOptions($variant['options'] ?? [])) as $key) {
                $keys[$key] = true;
            }
        }

        return array_keys($keys);
    }

    /** @return array<string, string> */
    protected function cleanOptions(mixed $options): array
    {
        if (! is_array($options)) {
            return [];
        }

        $clean = [];

        foreach ($options as $key => $value) {
            $key = trim((string) $key);
            $value = trim((string) $value);

            if ($key !== '' && $value !== '') {
                $clean[mb_substr($key, 0, 80)] = mb_substr($value, 0, 120);
            }
        }

        return $clean;
    }

    protected function cleanDescription(string $description): string
    {
        $description = strip_tags($description, '<p><br><strong><b><em><ul><ol><li>');
        $description = preg_replace('/\s{3,}/', "\n\n", $description) ?? $description;

        return mb_substr(trim($description), 0, 20000);
    }

    protected function hostIs(string $host, string $domain): bool
    {
        return $host === $domain || str_ends_with($host, '.'.$domain);
    }
}
