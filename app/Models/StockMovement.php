<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Services\NuportHistoryStockService;
use App\Services\StockMovementService;
use App\Services\WebsiteWebhookDispatcher;
use App\Support\Lang;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

class StockMovement extends Model
{
    use BelongsToCompany;

    public const TYPES = [
        'opening' => 'Opening',
        'purchase' => 'Purchase',
        'sale' => 'Sale',
        'return' => 'Return',
        'damage' => 'Damage',
        'adjustment' => 'Adjustment',
        'transfer' => 'Internal Transfer (shared stock)',
    ];

    /**
     * 'transfer' is auto-generated only — see
     * StockMovementService::maybeCreatePoolTransfer() — never picked from a
     * manual entry form.
     *
     * @return array<string, string>
     */
    public static function userSelectableTypes(): array
    {
        return Lang::map(Arr::except(self::TYPES, ['transfer']));
    }

    public const DAMAGE_SOURCE_CUSTOMER_RETURN = 'customer_return';

    public const DAMAGE_SOURCE_SHIPMENT = 'shipment';

    public const DAMAGE_SOURCE_OTHER = 'other';

    /**
     * The reasons and notes the system writes itself. They are stored in English; a screen shows them in its own
     * language (textForScreen). What a person typed stays as typed.
     */
    public const SYSTEM_TEXTS = [
        'Opening stock setup',
        'Opening stock from product form',
        'Product form stock correction',
        'Stock adjustment from product form',
        'Shared stock pass-through',
        'Opening stock',
        'Sample',
        'Stock added from the order form',
        NuportHistoryStockService::MARKER,
    ];

    /**
     * The same, where the text carries a number: the pattern of the stored text and the key it is shown with. A number
     * is one word with a digit in it, so a note a person typed ("Purchase from the market") is never taken for one.
     */
    private const SYSTEM_PATTERNS = [
        '/^Invoice (\S*\d\S*)$/' => 'Invoice :number',
        '/^Purchase (\S*\d\S*)$/' => 'Purchase :number',
        '/^Sample for invoice (\S*\d\S*)$/' => 'Sample for invoice :number',
        '/^Extra shipment for invoice (\S*\d\S*)$/' => 'Extra shipment for invoice :number',
        '/^Returned goods checked: invoice (\S*\d\S*)$/' => 'Returned goods checked: invoice :number',
        '/^Returned goods checked \(damaged\): invoice (\S*\d\S*)$/' => 'Returned goods checked (damaged): invoice :number',
        '/^Customer returned it damaged: invoice (\S*\d\S*)$/' => 'Customer returned it damaged: invoice :number',
        '/^Customer return: invoice (\S*\d\S*)$/' => 'Customer return: invoice :number',
    ];

    public static function textForScreen(?string $text): ?string
    {
        if ($text === null || $text === '') {
            return $text;
        }

        if (in_array($text, self::SYSTEM_TEXTS, true)) {
            return __($text);
        }

        foreach (self::SYSTEM_PATTERNS as $pattern => $key) {
            if (preg_match($pattern, $text, $match) === 1) {
                return __($key, ['number' => $match[1]]);
            }
        }

        if (preg_match('/^Warehouse transfer: (.+) → (.+)$/u', $text, $match) === 1) {
            return __('Warehouse transfer: :from → :to', ['from' => $match[1], 'to' => $match[2]]);
        }

        if (preg_match('/^Auto-mirrors this product\'s own (\w+) movement #(\d+)\.$/', $text, $match) === 1) {
            return __('Auto-mirrors this product\'s own :type movement #:number.', [
                'type' => Lang::map(self::TYPES)[$match[1]] ?? $match[1],
                'number' => $match[2],
            ]);
        }

        if (preg_match('/^Auto-mirrors a (\w+) movement #(\d+) recorded against "(.+)" \((.*)\)\.$/', $text, $match) === 1) {
            return __('Auto-mirrors a :type movement #:number recorded against ":product" (:company).', [
                'type' => Lang::map(self::TYPES)[$match[1]] ?? $match[1],
                'number' => $match[2],
                'product' => $match[3],
                'company' => $match[4],
            ]);
        }

        return $text;
    }

    /**
     * Where damaged pieces came from (owner decision 2026-10-15): a customer
     * sent them back damaged, or they were found damaged when a shipment was
     * opened. "Warehouse damage" (the stored value stays 'other', owner decision
     * 2026-10-16) is for goods spoiled while stored or handled, so no entry is
     * forced into a wrong group. Only 'damage' movements carry one; older rows have none.
     *
     * @return array<string, string>
     */
    public static function damageSources(): array
    {
        return [
            self::DAMAGE_SOURCE_CUSTOMER_RETURN => __('Customer return damage'),
            self::DAMAGE_SOURCE_SHIPMENT => __('Shipment damage'),
            self::DAMAGE_SOURCE_OTHER => __('Warehouse damage'),
        ];
    }

    protected $fillable = [
        'company_id',
        'warehouse_id',
        'product_id',
        'product_variant_id',
        'type',
        'quantity',
        'reason',
        'damage_source',
        'reference_type',
        'reference_id',
        'transfer_group',
        'note',
        // Stock desk (Noor Solar move, step 1b part 2): price of one piece, the buyer, the lead, who recorded it.
        'unit_price',
        'customer_name',
        'customer_phone',
        'lead_id',
        'created_by',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'unit_price' => 'decimal:2',
    ];

    /**
     * Set by OrderWorkflowService::syncStockMovements() for a WooCommerce-
     * sourced order's 'sale' movements — that sale already happened on the
     * storefront regardless of what this ledger currently shows, so
     * StockMovementService::validate() must not block it the way it blocks
     * a manually-entered ERP sale. Deliberately not fillable/persisted.
     */
    public bool $allowNegativeStock = false;

    /**
     * Set by a one-off bulk job (NuportHistoryStockService) that sends the website one stock update per product
     * itself, instead of one `product.updated` webhook for every movement it saves. Not fillable, not persisted.
     */
    public bool $skipWebsiteWebhook = false;

    /**
     * Set by the same one-off job: a colour (variation) and its warehouse row may go below zero instead of stopping at 0.
     * A colour's stock is a live counter, so a sale it cannot cover would otherwise be partly forgotten (the counter
     * stops at 0 while the ledger says more) and could never be taken back exactly. Not fillable, not persisted.
     */
    public bool $allowNegativeVariantStock = false;

    protected static function booted(): void
    {
        static::creating(function (StockMovement $movement): void {
            $movement->company_id ??= $movement->product?->company_id;
            $movement->warehouse_id ??= Warehouse::defaultIdForCompany((int) $movement->company_id);
        });

        static::saving(function (StockMovement $movement): void {
            $movement->warehouse_id ??= Warehouse::defaultIdForCompany((int) ($movement->company_id ?? $movement->product?->company_id));

            app(StockMovementService::class)->prepareForSave($movement);
        });

        static::saved(function (StockMovement $movement): void {
            if ($movement->wasChanged('product_id')) {
                app(StockMovementService::class)->syncProductStock((int) $movement->getOriginal('product_id'));
            }

            $movement->applyVariantStockDelta();

            app(StockMovementService::class)->syncProductStock($movement->product_id);

            app(StockMovementService::class)->maybeCreatePoolTransfer($movement);

            // The website API's own stock-sync request is the one case that
            // must NOT echo a webhook straight back to the company that just
            // caused it — every other movement (admin edits, purchases,
            // sales, WooCommerce sync, ...) does need to reach the website.
            if ($movement->reference_type !== CompanyApiKey::class && ! $movement->skipWebsiteWebhook && $movement->product) {
                app(WebsiteWebhookDispatcher::class)->dispatchProductUpdated($movement->product);
            }
        });

        static::deleted(function (StockMovement $movement): void {
            $movement->restoreVariantStock();

            app(StockMovementService::class)->syncProductStock($movement->product_id);

            $movement->deleteAutoGeneratedTransfers();
        });

        static::deleting(function (StockMovement $movement): void {
            app(StockMovementService::class)->assertCanDelete($movement);
        });
    }

    /**
     * Save inside a transaction that holds a row lock on the affected
     * Product (and variant, if any) for the whole save — including the
     * `saving` hook's stock validation (a SUM over the movement ledger)
     * and the `saved` hook's stock sync. Without this lock, two concurrent
     * movements for the same product can both read the same "current
     * stock" before either commits, both pass the >= 0 check, and both
     * insert — overselling the product. Locking the Product row first
     * serializes concurrent movements for the same product so the second
     * one sees the first one's committed effect before it validates.
     */
    public function save(array $options = [])
    {
        return DB::transaction(function () use ($options) {
            $this->lockAffectedRows();

            return parent::save($options);
        });
    }

    public function delete()
    {
        return DB::transaction(function () {
            $this->lockAffectedRows();

            return parent::delete();
        });
    }

    /**
     * Locks the Product row (and variant row, if any) this movement
     * affects, always in the same order (product, then variant), so
     * concurrent movements never deadlock against each other.
     */
    protected function lockAffectedRows(): void
    {
        $productId = $this->product_id ?: $this->getOriginal('product_id');

        if ($productId) {
            Product::query()->withoutGlobalScopes()->whereKey($productId)->lockForUpdate()->first();
        }

        $variantId = $this->product_variant_id ?: $this->getOriginal('product_variant_id');

        if ($variantId) {
            ProductVariant::query()->withoutGlobalScopes()->whereKey($variantId)->lockForUpdate()->first();
        }
    }

    public function product()
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /** The lead (website quotation request) a desk sale belongs to; kept visible while that lead is in Trash. */
    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class)->withTrashed();
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function productVariant()
    {
        return $this->belongsTo(ProductVariant::class);
    }

    /**
     * The destination leg of a WarehouseTransferService pair. The out leg
     * (negative quantity) is the record the transfer history lists; this
     * relation reads its matching positive movement.
     */
    public function transferIn(): HasOne
    {
        return $this->hasOne(self::class, 'transfer_group', 'transfer_group')
            ->where('quantity', '>', 0);
    }

    /**
     * Variant stock is a live counter (not ledger-derived like product
     * stock), so movements tagged with a variant apply their signed
     * quantity as a delta when created or changed.
     */
    public function applyVariantStockDelta(): void
    {
        if (! $this->product_variant_id) {
            return;
        }

        $newSigned = static::signedQuantityFor($this->type, (int) $this->quantity);
        $oldSigned = $this->wasRecentlyCreated
            ? 0
            : static::signedQuantityFor(
                (string) $this->getOriginal('type', $this->type),
                (int) $this->getOriginal('quantity', 0),
            );
        $oldWarehouseId = (int) ($this->getOriginal('warehouse_id') ?: $this->warehouse_id);
        $newWarehouseId = (int) ($this->warehouse_id ?: $oldWarehouseId);

        $variant = ProductVariant::withoutGlobalScopes()->find($this->product_variant_id);

        if (! $variant) {
            return;
        }

        // Moving a recorded line to another warehouse reverses it from the
        // old shelf and books it on the new one; otherwise only the net
        // change goes to the movement's own warehouse.
        if (! $this->wasRecentlyCreated && $oldWarehouseId > 0 && $oldWarehouseId !== $newWarehouseId) {
            if ($oldSigned !== 0) {
                ProductVariantWarehouseStock::adjust($variant, $oldWarehouseId, -$oldSigned, $this->allowNegativeVariantStock);
            }

            if ($newSigned !== 0) {
                ProductVariantWarehouseStock::adjust($variant, $newWarehouseId, $newSigned, $this->allowNegativeVariantStock);
            }
        } else {
            $delta = $newSigned - $oldSigned;

            if ($delta !== 0 && $newWarehouseId > 0) {
                ProductVariantWarehouseStock::adjust($variant, $newWarehouseId, $delta, $this->allowNegativeVariantStock);
            }
        }

        $delta = $newSigned - $oldSigned;

        if ($delta === 0) {
            return;
        }

        $variant->skipWarehouseReconciliation = true;
        $variant->update(['stock' => $this->allowNegativeVariantStock ? (int) $variant->stock + $delta : max(0, (int) $variant->stock + $delta)]);
        $variant->skipWarehouseReconciliation = false;
    }

    public function restoreVariantStock(): void
    {
        if (! $this->product_variant_id) {
            return;
        }

        $signed = static::signedQuantityFor($this->type, (int) $this->quantity);

        if ($signed === 0) {
            return;
        }

        $variant = ProductVariant::withoutGlobalScopes()->find($this->product_variant_id);

        if (! $variant) {
            return;
        }

        $warehouseId = (int) ($this->warehouse_id ?: Warehouse::defaultIdForCompany((int) $this->company_id));

        if ($warehouseId > 0) {
            ProductVariantWarehouseStock::adjust($variant, $warehouseId, -$signed, $this->allowNegativeVariantStock);
        }

        $variant->skipWarehouseReconciliation = true;
        $variant->update(['stock' => $this->allowNegativeVariantStock ? (int) $variant->stock - $signed : max(0, (int) $variant->stock - $signed)]);
        $variant->skipWarehouseReconciliation = false;
    }

    /**
     * Cascade-deletes the auto-generated 'transfer' pair this movement
     * triggered (see StockMovementService::maybeCreatePoolTransfer()), so a
     * deleted/un-accounted order never leaves an orphaned shared-stock
     * mirror behind. A no-op for movements that never triggered one
     * (including 'transfer' movements themselves — nothing references a
     * transfer as its own trigger).
     */
    public function deleteAutoGeneratedTransfers(): void
    {
        static::query()
            ->withoutGlobalScopes()
            ->where('reference_type', self::class)
            ->where('reference_id', $this->getKey())
            // The leg that takes stock away goes first: the other leg gives it back, so removing the pair can never
            // pass through a moment where the pool's stock looks negative (and the delete guard refuses it).
            ->orderBy('quantity')
            ->get()
            ->each->delete();
    }

    public function getSignedQuantityAttribute(): int
    {
        return static::signedQuantityFor($this->type, $this->quantity);
    }

    public static function normalizeQuantity(?string $type, int $quantity): int
    {
        return app(StockMovementService::class)->normalizeQuantity($type, $quantity);
    }

    public static function signedQuantityFor(?string $type, int $quantity): int
    {
        return app(StockMovementService::class)->signedQuantityFor($type, $quantity);
    }

    public static function projectedStockFor(
        int $productId,
        string $type,
        int $quantity,
        ?int $excludingMovementId = null,
    ): int {
        return app(StockMovementService::class)->projectedStockFor($productId, $type, $quantity, $excludingMovementId);
    }

    public static function validateMovement(StockMovement $movement): void
    {
        app(StockMovementService::class)->validate($movement);
    }

    public static function syncProductStock(?int $productId): void
    {
        app(StockMovementService::class)->syncProductStock($productId);
    }
}
