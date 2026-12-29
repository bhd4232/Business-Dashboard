<?php

namespace App\Filament\Resources\Products;

use App\Filament\Clusters\Inventory;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\Products\Pages\BulkUpdateStock;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Resources\Products\Pages\TrashedProducts;
use App\Filament\Resources\Products\RelationManagers\ProductVideosRelationManager;
use App\Filament\Resources\Products\RelationManagers\StockMovementsRelationManager;
use App\Filament\Resources\Products\Schemas\ProductForm;
use App\Filament\Resources\Products\Schemas\ProductInfolist;
use App\Filament\Resources\Products\Tables\ProductsTable;
use App\Filament\Resources\Products\Widgets\ProductReportPanel;
use App\Filament\Resources\Products\Widgets\ProductStatsOverview;
use App\Models\Product;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

class ProductResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static ?string $cluster = Inventory::class;

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Products';

    protected static ?string $recordTitleAttribute = 'name';

    public static function getModelLabel(): string
    {
        return __('product');
    }

    public static function getPluralModelLabel(): string
    {
        return __('products');
    }

    public static function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return ProductInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProductsTable::configure($table);
    }

    public static function getWidgets(): array
    {
        return [
            ProductStatsOverview::class,
            ProductReportPanel::class,
        ];
    }

    public static function getRelations(): array
    {
        return [
            StockMovementsRelationManager::class,
            ProductVideosRelationManager::class,
        ];
    }

    public static function getGloballySearchableAttributes(): array
    {
        return ['name', 'sku', 'barcode'];
    }

    public static function getGlobalSearchResultDetails(Model $record): array
    {
        return ['SKU' => (string) $record->sku];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'bulk-stock' => BulkUpdateStock::route('/bulk-stock'),
            'trash' => TrashedProducts::route('/trash'),
            'view' => Pages\ViewProduct::route('/{record}'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
