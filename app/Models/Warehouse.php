<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use App\Models\Concerns\TranslatesSystemName;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A physical place where a company keeps stock. A company can have several
 * warehouses and exactly one default; the default is preselected on purchases
 * and orders. Everything stock-related stores a warehouse_id from here so the
 * same product can hold different quantities in different places.
 */
class Warehouse extends Model
{
    use BelongsToCompany, SoftDeletes, TranslatesSystemName;

    protected function systemMarkerAttribute(): string
    {
        return 'code';
    }

    protected function systemDefaultNames(): array
    {
        return ['Main Warehouse'];
    }

    protected function isSystemNamedRecord(): bool
    {
        return ($this->attributes['code'] ?? null) === 'MAIN';
    }

    protected $fillable = [
        'company_id',
        'name',
        'code',
        'address',
        'contact_person',
        'phone',
        'is_default',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active' => 'boolean',
        'sort_order' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(function (self $warehouse): void {
            $warehouse->code = Str::upper(trim((string) $warehouse->code));

            if (! $warehouse->company_id) {
                return;
            }

            $others = self::withoutGlobalScopes()
                ->where('company_id', $warehouse->company_id);

            if ($warehouse->exists) {
                $others->whereKeyNot($warehouse->getKey());
            }

            if ($warehouse->is_default) {
                $others->update(['is_default' => false]);

                return;
            }

            // Keep exactly one default: if this is the only warehouse, or the
            // current default was deleted, this one becomes the default.
            if (! (clone $others)->where('is_default', true)->exists()) {
                $warehouse->is_default = true;
            }
        });

        $guardDelete = function (self $warehouse): void {
            if ($warehouse->is_default) {
                throw ValidationException::withMessages([
                    'warehouse' => __('Set another warehouse as default before deleting this one.'),
                ]);
            }

            if (
                (Schema::hasTable('purchases') && Schema::hasColumn('purchases', 'warehouse_id')
                    && self::withoutGlobalScopes()->whereKey($warehouse->getKey())->whereHas('purchases')->exists())
                || (Schema::hasTable('orders') && Schema::hasColumn('orders', 'warehouse_id')
                    && self::withoutGlobalScopes()->whereKey($warehouse->getKey())->whereHas('orders')->exists())
                || (Schema::hasTable('stock_movements') && Schema::hasColumn('stock_movements', 'warehouse_id')
                    && StockMovement::withoutGlobalScopes()->where('warehouse_id', $warehouse->getKey())->exists())
            ) {
                throw ValidationException::withMessages([
                    'warehouse' => __('This warehouse is used by purchases, orders or stock history. Keep it for the records.'),
                ]);
            }
        };

        static::deleting($guardDelete);
        static::forceDeleting($guardDelete);
    }

    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }

    public function scopeDefault(Builder $query): Builder
    {
        return $query->where('is_default', true);
    }

    public function purchases(): HasMany
    {
        return $this->hasMany(Purchase::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(Order::class);
    }

    /**
     * The warehouse a new document should use: the company's default, else
     * its oldest active warehouse. Null only before the migration seeded one.
     */
    public static function defaultForCompany(?int $companyId): ?self
    {
        if (! $companyId || ! Schema::hasTable('warehouses')) {
            return null;
        }

        return self::withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->first()
            ?? self::withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->first();
    }

    public static function defaultIdForCompany(?int $companyId): ?int
    {
        return self::defaultForCompany($companyId)?->getKey();
    }

    /**
     * The Main Warehouse every company starts with. Waits for the migration
     * when a company is created before the warehouses table exists (install,
     * early tests).
     */
    public static function ensureMainFor(Company $company): ?self
    {
        if (! Schema::hasTable('warehouses')) {
            return null;
        }

        $warehouse = self::withoutGlobalScopes()->firstOrCreate(
            ['company_id' => $company->getKey(), 'code' => 'MAIN'],
            [
                'name' => 'Main Warehouse',
                'is_default' => true,
                'is_active' => true,
                'sort_order' => 0,
            ],
        );

        if (! self::withoutGlobalScopes()
            ->where('company_id', $company->getKey())
            ->where('is_default', true)
            ->exists()) {
            $warehouse->forceFill(['is_default' => true])->saveQuietly();
        }

        return $warehouse;
    }
}
