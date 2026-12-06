<?php

namespace App\Filament\Pages;

use App\Filament\Clusters\Inventory;
use App\Models\StockMovement;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

/**
 * Inventory → Transfer history: one row per WarehouseTransferService
 * transfer. The ledger keeps both legs; this page reads the negative
 * (source) leg and its paired positive leg for the destination warehouse.
 */
class WarehouseTransferHistory extends Page implements HasTable
{
    use InteractsWithTable;

    protected static ?string $cluster = Inventory::class;

    protected static ?int $navigationSort = 7;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowsRightLeft;

    protected string $view = 'filament.pages.warehouse-transfer-history';

    public static function getNavigationLabel(): string
    {
        return __('Transfer history');
    }

    public function getTitle(): string
    {
        return __('Transfer history');
    }

    /** @return array<int, string> */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-list-page', 'zz-transfer-history-page'];
    }

    public static function canAccess(): bool
    {
        return Auth::user()?->hasPermission('inventory.view') ?? false;
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn (): Builder => StockMovement::query()
                ->where('reference_type', 'warehouse_transfer')
                ->whereNotNull('transfer_group')
                ->where('quantity', '<', 0)
                ->with(['product', 'productVariant', 'warehouse', 'transferIn.warehouse']))
            ->columns([
                TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->dateTime()
                    ->sortable(),

                TextColumn::make('product.name')
                    ->label(__('Product'))
                    ->searchable()
                    ->sortable()
                    ->wrap()
                    ->description(fn (StockMovement $record): ?string => $record->productVariant?->label() ?: $record->product?->sku),

                TextColumn::make('productVariant')
                    ->label(__('Variation'))
                    ->state(fn (StockMovement $record): ?string => $record->productVariant?->label())
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('warehouse.name')
                    ->label(__('From warehouse'))
                    ->sortable(),

                TextColumn::make('transferIn.warehouse.name')
                    ->label(__('To warehouse'))
                    ->placeholder('-'),

                TextColumn::make('quantity')
                    ->label(__('Quantity'))
                    ->state(fn (StockMovement $record): int => abs((int) $record->quantity))
                    ->numeric(),

                TextColumn::make('note')
                    ->label(__('Note'))
                    ->placeholder('-')
                    ->limit(60)
                    ->wrap()
                    ->toggleable(),

                ViewColumn::make('phone_card')
                    ->view('filament.warehouse-transfer-history.card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-transfer-card-cell']),
            ])
            ->filters([
                SelectFilter::make('warehouse_id')
                    ->label(__('From warehouse'))
                    ->options(fn (): array => Warehouse::query()
                        ->where('company_id', app(CompanyContext::class)->id())
                        ->orderByDesc('is_default')
                        ->orderBy('sort_order')
                        ->orderBy('name')
                        ->pluck('name', 'id')
                        ->all())
                    ->searchable(),

                SelectFilter::make('product_id')
                    ->label(__('Product'))
                    ->relationship('product', 'name')
                    ->searchable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->paginated([25, 50, 100])
            ->emptyStateHeading(__('No transfers yet'))
            ->emptyStateDescription(__('Stock transfers between warehouses will appear here.'));
    }
}
