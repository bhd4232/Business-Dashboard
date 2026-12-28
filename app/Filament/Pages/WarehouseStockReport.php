<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Inventory;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Services\StockMovementService;
use App\Support\BanglaDigits;
use App\Support\Lang;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * One product list with the on-hand quantity in the selected warehouse.
 * Simple products use the stock ledger; variations use their per-warehouse
 * counters. The total column is the company-wide storefront stock.
 */
class WarehouseStockReport extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $cluster = Inventory::class;

    protected static ?int $navigationSort = 6;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected string $view = 'filament.pages.warehouse-stock-report';

    public static function getNavigationLabel(): string
    {
        return __('Stock by warehouse');
    }

    public function getTitle(): string
    {
        return __('Stock by warehouse');
    }

    /** @return array<int, string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page', 'zz-stock-report-page'];
    }

    public static function canAccess(): bool
    {
        return auth()->user()?->hasPermission('inventory.view') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->tableFilters = [
            'warehouse_id' => ['value' => $this->defaultWarehouseId()],
        ];
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => Product::query()->with('category'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Product'))
                    ->searchable()
                    ->sortable()
                    ->wrap()
                    ->description(fn (Product $record): ?string => trim(
                        ($record->sku ? __('SKU').': '.$record->sku : '').
                        ($record->category ? ' · '.$record->category->name : ''),
                        ' ·',
                    ) ?: null),

                TextColumn::make('sku')
                    ->label(__('SKU'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('category.name')
                    ->label(__('Category'))
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('warehouse_stock')
                    ->label(fn (): string => __('Stock in :warehouse', [
                        'warehouse' => $this->selectedWarehouse()?->name ?? __('Warehouse'),
                    ]))
                    ->badge()
                    ->formatStateUsing(fn (int $state): string => BanglaDigits::numberFormat($state))
                    ->color(fn (int $state, Product $record): string => $state <= (int) $record->reorder_level ? 'danger' : 'success')
                    ->getStateUsing(fn (Product $record): int => $this->warehouseStock($record)),

                TextColumn::make('stock')
                    ->label(__('Total stock'))
                    ->numeric()
                    ->sortable(),

                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(Lang::map(Product::STATUSES)[$state] ?? $state))
                    ->color(fn (string $state): string => $state === Product::STATUS_COMING_SOON ? 'warning' : 'success')
                    ->toggleable(),

                ViewColumn::make('phone_card')
                    ->view('filament.warehouse-stock-report.card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-stock-report-card-cell']),
            ])
            ->filters([
                SelectFilter::make('warehouse_id')
                    ->label(__('Warehouse'))
                    ->options(fn (): array => Warehouse::query()
                        ->where('company_id', app(CompanyContext::class)->id())
                        ->orderByDesc('is_default')
                        ->orderBy('sort_order')
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->default(fn (): ?int => $this->defaultWarehouseId())
                    ->selectablePlaceholder(false)
                    // The value changes which column we read; the product
                    // query itself has no warehouse_id column.
                    ->query(fn (Builder $query): Builder => $query),

                Filter::make('low_stock')
                    ->label(__('Low stock only'))
                    ->query(fn (Builder $query): Builder => $this->filterLowStock($query))
                    ->toggle(),
            ])
            ->defaultSort('name')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(__('No products in this view'))
            ->emptyStateDescription(__('Try another warehouse or turn off Low stock only.'));
    }

    /**
     * Filters on the same quantity the report column shows: the selected
     * warehouse's ledger for simple products, the variation counters for
     * variable products, and the pool-wide total for shared products.
     */
    protected function filterLowStock(Builder $query): Builder
    {
        $warehouseId = (int) ($this->tableFilters['warehouse_id']['value'] ?? 0);

        if (! $warehouseId) {
            return $query->whereColumn('stock', '<=', 'reorder_level');
        }

        $warehouseStock = <<<'SQL'
            CASE
                WHEN products.has_variants = 1 THEN (
                    SELECT COALESCE(SUM(pvws.stock), 0)
                    FROM product_variant_warehouse_stocks pvws
                    INNER JOIN product_variants pv ON pv.id = pvws.product_variant_id
                    WHERE pv.product_id = products.id
                      AND pvws.warehouse_id = ?
                )
                WHEN products.stock_pool_id IS NOT NULL THEN products.stock
                ELSE (
                    SELECT COALESCE(SUM(
                        CASE
                            WHEN sm.type IN ('sale', 'damage') THEN -ABS(sm.quantity)
                            WHEN sm.type IN ('adjustment', 'transfer') THEN sm.quantity
                            ELSE ABS(sm.quantity)
                        END
                    ), 0)
                    FROM stock_movements sm
                    WHERE sm.product_id = products.id
                      AND sm.warehouse_id = ?
                )
            END
            SQL;

        return $query->whereRaw("({$warehouseStock}) <= products.reorder_level", [$warehouseId, $warehouseId]);
    }

    public function warehouseStock(Product $product): int
    {
        $warehouseId = (int) ($this->tableFilters['warehouse_id']['value'] ?? 0);

        if (! $warehouseId) {
            return 0;
        }

        return app(StockMovementService::class)->stockForProductInWarehouse((int) $product->getKey(), $warehouseId);
    }

    public function selectedWarehouse(): ?Warehouse
    {
        $warehouseId = (int) ($this->tableFilters['warehouse_id']['value'] ?? 0);

        return $warehouseId ? Warehouse::query()->find($warehouseId) : null;
    }

    protected function defaultWarehouseId(): ?int
    {
        return Warehouse::defaultIdForCompany(app(CompanyContext::class)->id());
    }
}
