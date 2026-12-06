<?php

namespace App\Filament\Resources\StockPools;

use App\Filament\Clusters\Inventory;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\StockPools\Pages\BulkLinkStockPools;
use App\Filament\Resources\StockPools\Pages\CreateStockPool;
use App\Filament\Resources\StockPools\Pages\EditStockPool;
use App\Filament\Resources\StockPools\Pages\ListStockPools;
use App\Filament\Resources\StockPools\Pages\TrashedStockPools;
use App\Models\Product;
use App\Models\StockPool;
use App\Services\StockPoolMembership;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

/**
 * Superadmin-only, cross-company by design: links Product rows that belong
 * to different companies but are physically the same stock in one warehouse
 * (e.g. ZamZam International wholesale + ZamZam Gadget retail selling the
 * same units). See App\Models\StockPool for the full mechanics.
 */
class StockPoolResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = StockPool::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?string $cluster = Inventory::class;

    protected static ?int $navigationSort = 4;

    public static function getNavigationLabel(): string
    {
        return __('Shared Stock Pools');
    }

    public static function getModelLabel(): string
    {
        return __('Shared stock pool');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Shared Stock Pools');
    }

    // A pool has no name of its own: it is known by the product that holds its real stock. The Delete
    // confirmation asks for this name (owner request 2026-11-01).
    public static function hasRecordTitle(): bool
    {
        return true;
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record?->sourceProduct?->name ?? parent::getRecordTitle($record);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Shared Stock'))
                ->icon('heroicon-o-squares-2x2')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->columnSpanFull()
                ->infoTip(__('Link products across companies that physically share one warehouse\'s stock. Selling in any linked company updates the same live quantity everywhere — no company ever shows a stale or double-counted number.'))
                ->schema([
                    Select::make('source_product_id')
                        ->label(__('Source product (holds the real stock)'))
                        ->options(fn (?StockPool $record): array => self::productOptions(currentPoolId: $record?->getKey()))
                        ->searchable()
                        ->required()
                        ->live()
                        ->infoTip(__('The product whose opening/purchase history represents the real physical inventory — usually the main/wholesale company\'s product. Its own stock movement log carries the true history; every other linked product below is a pass-through.')),
                    Select::make('member_product_ids')
                        ->label(__('Other linked products (pass-through)'))
                        ->options(fn (Get $get, ?StockPool $record): array => self::productOptions(
                            excludeId: $get('source_product_id') ? (int) $get('source_product_id') : null,
                            currentPoolId: $record?->getKey(),
                        ))
                        ->multiple()
                        ->searchable()
                        ->required()
                        ->minItems(1)
                        ->infoTip(__('Other companies\' products that sell the exact same physical units. Simple (non-variant) products only.')),
                ])->columns(['default' => 1, 'md' => 2]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with('sourceProduct.company'))
            ->columns([
                TextColumn::make('sourceProduct.name')
                    ->label(__('Source product'))
                    ->state(fn (StockPool $record): string => $record->sourceProduct?->name ?? '—')
                    ->description(fn (StockPool $record): ?string => $record->sourceProduct?->sku)
                    ->searchable(),
                TextColumn::make('source_company')
                    ->label(__('Source company'))
                    ->badge()
                    ->color('primary')
                    ->state(fn (StockPool $record): string => $record->sourceProduct?->company?->name ?? '—'),
                TextColumn::make('linked_companies')
                    ->label(__('Pools into'))
                    ->badge()
                    ->color('info')
                    ->state(fn (StockPool $record): array => self::memberProducts($record)
                        ->reject(fn (Product $p): bool => (int) $p->getKey() === (int) $record->source_product_id)
                        ->map(fn (Product $p): ?string => $p->company?->name)
                        ->filter()
                        ->unique()
                        ->sort()
                        ->values()
                        ->all() ?: ['—']),
                TextColumn::make('linked_products_count')
                    ->label(__('Linked products'))
                    ->badge()
                    ->state(fn (StockPool $record): int => self::memberProducts($record)
                        ->reject(fn (Product $p): bool => (int) $p->getKey() === (int) $record->source_product_id)
                        ->count()),
                TextColumn::make('shared_stock')
                    ->label(__('Live shared stock'))
                    ->state(fn (StockPool $record): int => (int) $record->sourceProduct?->stock)
                    ->badge()
                    ->color(fn (StockPool $record): string => ((int) $record->sourceProduct?->stock) > 0 ? 'success' : 'gray'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.stock-pools.list-card')
                    ->label('')
                    ->hiddenFrom('md')
                    ->extraAttributes(['class' => 'zz-pool-card-cell']),
            ])
            ->recordActions([
                EditAction::make()
                    ->button()
                    ->color('primary'),
                ActionGroup::make([
                    // Moving the pool to Trash takes its products out of the pool (StockPool::booted()).
                    DeleteAction::make(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->emptyStateHeading(__('No shared stock pools'))
            ->emptyStateDescription(__('Link products across companies that physically share one warehouse\'s stock.'));
    }

    /** @return Collection<int, Product> */
    public static function memberProducts(StockPool $pool): Collection
    {
        // A pool in Trash has no linked products (they went back to their own ledgers); the Trash
        // page shows the ones it remembers and will link again on Restore.
        return Product::query()
            ->withoutGlobalScopes()
            ->when(
                $pool->trashed(),
                fn ($query) => $query->whereIn('id', $pool->member_product_ids ?? []),
                fn ($query) => $query->where('stock_pool_id', $pool->getKey()),
            )
            ->with('company')
            ->get();
    }

    /**
     * Sets stock_pool_id on the source + selected member products and takes it off anything
     * previously in this pool that is no longer selected (see StockPoolMembership::sync()).
     *
     * @param  list<int>  $memberProductIds
     */
    public static function syncMembers(StockPool $pool, array $memberProductIds): void
    {
        app(StockPoolMembership::class)->sync($pool, $memberProductIds);
    }

    /** @return array<int, string> */
    protected static function productOptions(?int $excludeId = null, ?int $currentPoolId = null): array
    {
        return Product::query()
            ->withoutGlobalScopes()
            ->where('has_variants', false)
            ->where(function ($query) use ($currentPoolId): void {
                $query->whereNull('stock_pool_id');

                if ($currentPoolId) {
                    $query->orWhere('stock_pool_id', $currentPoolId);
                }
            })
            ->when($excludeId, fn ($query) => $query->whereKeyNot($excludeId))
            ->with('company')
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Product $product): array => [
                $product->getKey() => "{$product->name} — {$product->company?->name} (SKU: {$product->sku})",
            ])
            ->all();
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public static function canCreate(): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public static function canEdit($record): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public static function canDelete($record): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public static function canDeleteAny(): bool
    {
        return Auth::user()?->isSuperAdmin() ?? false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListStockPools::route('/'),
            'create' => CreateStockPool::route('/create'),
            'trash' => TrashedStockPools::route('/trash'),
            'bulk-link' => BulkLinkStockPools::route('/bulk-link'),
            'edit' => EditStockPool::route('/{record}/edit'),
        ];
    }
}
