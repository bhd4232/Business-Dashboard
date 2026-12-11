<?php

namespace App\Services;

use App\Models\Product;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Stock in the Trade Portal (StockItemResource and the app's Manager portal):
 * adding an item with its opening stock, changing its details and correcting a
 * count after checking the shelf. Stock moves only through the ERP's stock
 * ledger (Product::setStockFromProductForm()).
 */
class TradeStockService
{
    /** The item fields the page writes (StockItemResource::form()). */
    public const ITEM_FIELDS = ['name', 'unit', 'sale_price', 'cost_price', 'reorder_level', 'description'];

    /**
     * The item form's checks, for a caller without that form (the app).
     *
     * @return array<string, mixed>
     */
    public function itemRules(bool $creating): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'unit' => ['required', 'string', 'max:30'],
            'sale_price' => ['required', 'numeric', 'min:0'],
            'cost_price' => ['nullable', 'numeric', 'min:0'],
            'reorder_level' => ['nullable', 'integer', 'min:0'],
            'description' => ['nullable', 'string'],
            ...($creating ? ['opening_stock' => ['nullable', 'integer', 'min:0']] : []),
        ];
    }

    /** The "Correct count" window's checks. @return array<string, mixed> */
    public function correctRules(): array
    {
        return [
            'stock' => ['required', 'integer', 'min:0'],
            'reason' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * The item, then its opening stock as an "opening" movement in the stock ledger.
     *
     * @param  array<string, mixed>  $data  the item fields (self::ITEM_FIELDS)
     */
    public function createItem(array $data, int $opening): Product
    {
        return DB::transaction(function () use ($data, $opening): Product {
            $product = Product::query()->create([
                ...$data,
                'sku' => $this->skuFor((string) $data['name']),
                'price' => $data['sale_price'] ?? 0,
                'is_active' => true,
                'status' => Product::STATUS_AVAILABLE,
            ]);

            if ($opening > 0) {
                $product->setStockFromProductForm($opening, reason: 'Opening stock', note: __('Opening stock entered in the Trade Portal'));
            }

            return $product->refresh();
        });
    }

    /**
     * Saves the item's details as the web edit page does (only the form's fields;
     * the count is changed with correctCount()).
     *
     * @param  array<string, mixed>  $data
     */
    public function updateItem(Product $product, array $data): Product
    {
        $product->fill(collect($data)->only(self::ITEM_FIELDS)->all())->save();

        return $product->refresh();
    }

    /** Sets the count after checking the shelf; the difference goes into the stock ledger with the reason. */
    public function correctCount(Product $product, int $stock, string $reason): Product
    {
        if ($product->has_variants) {
            throw ValidationException::withMessages(['stock' => __('Items with variations cannot be corrected here.')]);
        }

        $product->setStockFromProductForm($stock, reason: $reason, note: __('Stock count corrected in the Trade Portal'));

        return $product->refresh();
    }

    /** A SKU for an item added in the portal: from its name, made unique. */
    public function skuFor(string $name): string
    {
        $base = 'TRD-'.(Str::upper(Str::limit(Str::slug($name), 40, '')) ?: 'ITEM');
        $sku = $base;
        $suffix = 2;

        while (Product::query()->withoutGlobalScopes()->where('sku', $sku)->exists()) {
            $sku = "{$base}-{$suffix}";
            $suffix++;
        }

        return $sku;
    }
}
