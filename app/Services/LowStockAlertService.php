<?php

namespace App\Services;

use App\Filament\Resources\Products\ProductResource;
use App\Models\Company;
use App\Models\Product;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

class LowStockAlertService
{
    public function query(): Builder
    {
        return Product::query()
            ->with('category')
            ->whereColumn('stock', '<=', 'reorder_level');
    }

    public function count(): int
    {
        return (int) $this->query()->count();
    }

    public function products(int $limit = 10): Collection
    {
        return $this->query()
            ->orderBy('stock')
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    public function hasAlerts(): bool
    {
        return $this->count() > 0;
    }

    public function message(): string
    {
        $count = $this->count();

        return $count === 1
            ? __('1 product is at or below its reorder level.')
            : __(':count products are at or below their reorder levels.', ['count' => \App\Support\BanglaDigits::localize((string) $count)]);
    }

    /**
     * Tells the company's staff who see stock (`inventory.view`) once, at the moment a product's stock falls to or below
     * its low-stock level (`reorder_level`), as the Noor Solar website's low-stock push did (step 1b part 2). Only a
     * level above 0 counts: 0 is the default of every product and means "no level set". Staying below the level, or
     * coming back above it, says nothing. Sent after the stock change is saved; a failure never stops the stock change.
     */
    public function notifyIfCrossed(int $productId, int $before, int $after): void
    {
        $product = Product::query()->withoutGlobalScopes()->find($productId, ['id', 'company_id', 'name', 'reorder_level', 'has_variants']);
        $level = (int) ($product?->reorder_level ?? 0);

        if ($product === null || $level <= 0 || $before <= $level || $after > $level) {
            return;
        }

        DB::afterCommit(function () use ($product, $after, $level): void {
            try {
                $company = Company::query()->find($product->company_id);

                if ($company === null) {
                    return;
                }

                app(BusinessNotificationService::class)->notifyCompany(
                    $company,
                    'inventory.low_stock',
                    'inventory.view',
                    __('Low stock: :product', ['product' => $product->name]),
                    __(':count left (low-stock level :level).', ['count' => $after, 'level' => $level]),
                    ['product_id' => (string) $product->getKey()],
                    ProductResource::getUrl('view', ['record' => $product->getKey()], panel: 'admin'),
                    __('Open product'),
                );
            } catch (Throwable $exception) {
                Log::warning('A low-stock alert could not be sent.', ['product_id' => $product->getKey(), 'error' => $exception->getMessage()]);
            }
        });
    }
}
