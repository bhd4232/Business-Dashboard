<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * How many pieces of one product variation sit in one warehouse. The
 * variation's own `stock` stays the company-wide total for the storefront;
 * this table only splits that total by physical place.
 */
class ProductVariantWarehouseStock extends Model
{
    use BelongsToCompany;

    protected $fillable = [
        'company_id',
        'product_variant_id',
        'warehouse_id',
        'stock',
    ];

    protected $casts = [
        'stock' => 'integer',
    ];

    public function variant(): BelongsTo
    {
        return $this->belongsTo(ProductVariant::class, 'product_variant_id');
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * Apply a signed change to one variation's shelf in one warehouse.
     * Negative movements are clamped at zero here; the sale/purchase
     * validation already refuses a movement the shelf cannot cover.
     */
    public static function adjust(ProductVariant $variant, int $warehouseId, int $delta, bool $allowNegative = false): void
    {
        if ($delta === 0 || $warehouseId <= 0) {
            return;
        }

        $row = self::withoutGlobalScopes()->firstOrNew([
            'product_variant_id' => $variant->getKey(),
            'warehouse_id' => $warehouseId,
        ]);

        $row->company_id = $variant->company_id ?? $row->company_id;
        $row->stock = $allowNegative ? (int) $row->stock + $delta : max(0, (int) $row->stock + $delta);
        $row->save();
    }

    public static function stockFor(int $variantId, int $warehouseId): int
    {
        return (int) self::query()
            ->where('product_variant_id', $variantId)
            ->where('warehouse_id', $warehouseId)
            ->value('stock');
    }
}
