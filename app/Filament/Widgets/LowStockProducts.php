<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Filament\Resources\Products\ProductResource;
use App\Models\Product;
use App\Services\LowStockAlertService;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;

class LowStockProducts extends TableWidget
{
    use GuardsWidgetRendering;

    protected int | string | array $columnSpan = 'full';

    protected static bool $isLazy = false;

    protected static ?int $sort = 2;

    public static function canView(): bool
    {
        return Auth::user()?->hasPermission('inventory.view') ?? false;
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Low Stock Notifications'))
            // info-tip:keep (a live alert message)
            ->description(fn (): string => app(LowStockAlertService::class)->message())
            ->query(fn (): Builder => app(LowStockAlertService::class)
                ->query()
                ->orderBy('stock')
                ->orderBy('name'))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Product'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('sku')
                    ->label(__('SKU'))
                    ->searchable(),

                TextColumn::make('category.name')
                    ->label(__('Category'))
                    ->placeholder('-')
                    ->sortable(),

                TextColumn::make('stock')
                    ->label(__('Stock'))
                    ->badge()
                    ->color('danger')
                    ->sortable(),

                TextColumn::make('reorder_level')
                    ->label(__('Reorder Level'))
                    ->badge()
                    ->color('warning')
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('viewProduct')
                    ->label(__('View'))
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (Product $record): string => ProductResource::getUrl('view', ['record' => $record])),

                Action::make('editProduct')
                    ->label(__('Edit'))
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->url(fn (Product $record): string => ProductResource::getUrl('edit', ['record' => $record]))
                    ->visible(fn (): bool => Auth::user()?->canPerformModelAbility('update', Product::class) ?? false),
            ])
            ->paginated([5, 10, 25])
            ->defaultPaginationPageOption(5);
    }
}
