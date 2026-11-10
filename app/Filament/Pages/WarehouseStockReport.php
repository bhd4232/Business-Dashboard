<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Inventory;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use App\Services\StockMovementService;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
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
                    ->wrap(),

                TextColumn::make('sku')
                    ->label(__('SKU'))
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('category.name')
                    ->label(__('Category'))
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('warehouse_stock')
                    ->label(fn (): string => __('Stock in :warehouse', [
                        'warehouse' => $this->selectedWarehouse()?->name ?? __('Warehouse'),
                    ]))
                    ->badge()
                    ->color(fn (int $state): string => $state <= 0 ? 'danger' : 'success')
                    ->getStateUsing(fn (Product $record): int => $this->warehouseStock($record)),

                TextColumn::make('stock')
                    ->label(__('Total stock'))
                    ->numeric()
                    ->sortable(),

                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(Product::STATUSES[$state] ?? $state))
                    ->color(fn (string $state): string => $state === Product::STATUS_COMING_SOON ? 'warning' : 'success')
                    ->toggleable(),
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
            ])
            ->defaultSort('name')
            ->paginated([25, 50, 100]);
    }

    protected function warehouseStock(Product $product): int
    {
        $warehouseId = (int) ($this->tableFilters['warehouse_id']['value'] ?? 0);

        if (! $warehouseId) {
            return 0;
        }

        return app(StockMovementService::class)->stockForProductInWarehouse((int) $product->getKey(), $warehouseId);
    }

    protected function selectedWarehouse(): ?Warehouse
    {
        $warehouseId = (int) ($this->tableFilters['warehouse_id']['value'] ?? 0);

        return $warehouseId ? Warehouse::query()->find($warehouseId) : null;
    }

    protected function defaultWarehouseId(): ?int
    {
        return Warehouse::defaultIdForCompany(app(CompanyContext::class)->id());
    }
}
