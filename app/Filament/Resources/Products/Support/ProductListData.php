<?php

namespace App\Filament\Resources\Products\Support;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Support\ModuleGuard;
use App\Support\MoneyFormatter;

/**
 * The four approved Products list KPIs: total SKU, active SKU, low stock and
 * stock value. Same live definitions as ProductStatsOverview, scoped by the
 * product company scope.
 */
class ProductListData
{
    /**
     * @return array<int, array{label: string, value: string, note: string, tone: string}>
     */
    public static function cards(): array
    {
        return ModuleGuard::run('admin.products.kpi', function (): array {
            $totalSkus = Product::query()->count() + ProductVariant::query()->count();
            $activeSkus = Product::query()->where('is_active', true)->count()
                + ProductVariant::query()->where('is_active', true)->count();
            $lowStock = Product::query()->whereColumn('stock', '<=', 'reorder_level')->count();

            $simple = Product::query()->where('has_variants', false)->get(['stock', 'cost_price']);
            $variants = ProductVariant::query()->with('product:id,cost_price')->get(['id', 'product_id', 'stock', 'cost_price']);
            $stockValue = $simple->sum(fn (Product $product): float => (int) $product->stock * (float) $product->cost_price)
                + $variants->sum(fn (ProductVariant $variant): float => (int) $variant->stock * $variant->effectiveCostPrice());

            $cards = [
                ['label' => __('Total SKU'), 'value' => \App\Support\BanglaDigits::numberFormat($totalSkus), 'note' => __('Products and variants'), 'tone' => 'plain'],
                ['label' => __('Active SKU'), 'value' => \App\Support\BanglaDigits::numberFormat($activeSkus), 'note' => __('Selling now'), 'tone' => 'ok'],
                ['label' => __('Low stock'), 'value' => \App\Support\BanglaDigits::numberFormat($lowStock), 'note' => __('At or below reorder'), 'tone' => $lowStock > 0 ? 'bad' : 'plain'],
                ['label' => __('Stock value'), 'value' => MoneyFormatter::screenCurrency($stockValue, 'BDT'), 'note' => __('At cost'), 'tone' => 'info'],
            ];

            // The stock value is worked out from cost prices: only who may see those sees it.
            return \App\Models\User::currentCanSeeCostPrice() ? $cards : array_slice($cards, 0, 3);
        }, []);
    }
}
