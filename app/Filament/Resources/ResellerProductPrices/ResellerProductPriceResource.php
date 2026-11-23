<?php

namespace App\Filament\Resources\ResellerProductPrices;

use App\Filament\Clusters\Resellers;
use App\Filament\Resources\ResellerProductPrices\Pages\ListResellerProductPrices;
use App\Filament\Resources\Resellers\ResellerResource;
use App\Models\Product;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Actions\BulkAction;
use Filament\Actions\BulkActionGroup;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\TextInputColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * The same quick price list as "Variation selling prices", for products that
 * have no variations: type the suggested selling price in the row, or tick
 * several rows and give them the same price. A product with no suggested price
 * suggests its own sale price (the behaviour before this list existed), so the
 * filter "No suggested price yet" shows which still follow the sale price. The
 * sale price is shown for reference only and is never changed here.
 */
class ResellerProductPriceResource extends Resource
{
    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $cluster = Resellers::class;

    protected static ?int $navigationSort = 5;

    protected static ?string $slug = 'reseller-product-prices';

    public static function getNavigationLabel(): string
    {
        return __('Product selling prices');
    }

    public static function getModelLabel(): string
    {
        return __('Product');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Products');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->where('is_active', true)
                ->where(fn (Builder $inner): Builder => $inner->where('has_variants', false)->orWhereNull('has_variants')))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Product'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (Product $record): string => $record->sku ?: '—'),
                TextColumn::make('sku')
                    ->label(__('SKU'))
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('sale_price')
                    ->label(__('Sale price'))
                    ->formatStateUsing(fn ($state, Product $record): string => MoneyFormatter::screenCurrency($record->baseSellingPrice()))
                    ->sortable(),
                TextInputColumn::make('reseller_wholesale_rate')
                    ->label(__('Reseller wholesale rate'))
                    ->type('number')
                    ->step('0.01')
                    ->placeholder(__('Not set'))
                    ->rules(['nullable', 'numeric', 'min:0', 'max:9999999999'])
                    ->disabled(fn (): bool => ! static::canEditPrices())
                    ->updateStateUsing(function (Product $record, mixed $state): void {
                        abort_unless(static::canEditPrices(), 403);

                        $rate = is_numeric($state) && (float) $state > 0 ? round((float) $state, 2) : null;
                        $record->update(['reseller_wholesale_rate' => $rate]);
                    }),
                TextInputColumn::make('reseller_suggested_price')
                    ->label(__('Suggested selling price'))
                    ->type('number')
                    ->step('0.01')
                    ->placeholder(__('Not set'))
                    ->rules(['nullable', 'numeric', 'min:0', 'max:9999999999'])
                    ->disabled(fn (): bool => ! static::canEditPrices())
                    ->updateStateUsing(function (Product $record, mixed $state): void {
                        abort_unless(static::canEditPrices(), 403);

                        $price = is_numeric($state) && (float) $state > 0 ? round((float) $state, 2) : null;
                        $record->update(['reseller_suggested_price' => $price]);
                    }),
                ViewColumn::make('phone_card')
                    ->view('filament.reseller-product-prices.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                Filter::make('no_reseller_wholesale_rate')
                    ->label(__('No reseller wholesale rate yet'))
                    ->query(fn (Builder $query): Builder => $query->where(
                        fn (Builder $inner): Builder => $inner->whereNull('reseller_wholesale_rate')->orWhere('reseller_wholesale_rate', '<=', 0)
                    )),
                Filter::make('no_suggested_price')
                    ->label(__('No suggested price yet'))
                    ->query(fn (Builder $query): Builder => $query->where(
                        fn (Builder $inner): Builder => $inner->whereNull('reseller_suggested_price')->orWhere('reseller_suggested_price', '<=', 0)
                    )),
                SelectFilter::make('category_id')
                    ->label(__('Category'))
                    ->relationship('category', 'name')
                    ->searchable()
                    ->preload(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    BulkAction::make('setSamePrice')
                        ->label(__('Set the same price'))
                        ->icon(Heroicon::OutlinedTag)
                        ->visible(fn (): bool => static::canEditPrices())
                        ->modalDescription(__('Every selected product gets this suggested selling price. Resellers can still set their own price.'))
                        ->schema([
                            TextInput::make('price')
                                ->label(__('Suggested selling price'))
                                ->numeric()
                                ->minValue(0.01)
                                ->maxValue(9999999999)
                                ->required(),
                        ])
                        ->action(function (Collection $records, array $data): void {
                            abort_unless(static::canEditPrices(), 403);

                            $price = round((float) $data['price'], 2);
                            $records->each(fn (Product $product): bool => $product->update(['reseller_suggested_price' => $price]));

                            Notification::make()
                                ->title(__(':count products now have this suggested price.', ['count' => $records->count()]))
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                    BulkAction::make('clearPrice')
                        ->label(__('Clear the suggested price'))
                        ->icon(Heroicon::OutlinedXCircle)
                        ->color('danger')
                        ->visible(fn (): bool => static::canEditPrices())
                        ->requiresConfirmation()
                        ->modalDescription(__('The selected products go back to suggesting their own sale price to resellers.'))
                        ->action(function (Collection $records): void {
                            abort_unless(static::canEditPrices(), 403);

                            $records->each(fn (Product $product): bool => $product->update(['reseller_suggested_price' => null]));

                            Notification::make()
                                ->title(__(':count products no longer have a suggested price.', ['count' => $records->count()]))
                                ->success()
                                ->send();
                        })
                        ->deselectRecordsAfterCompletion(),
                ]),
            ])
            ->defaultSort('name')
            ->paginated([25, 50, 100]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListResellerProductPrices::route('/'),
        ];
    }

    public static function canViewAny(): bool
    {
        return (Auth::user()?->canPerformModelAbility('viewAny', Product::class) ?? false)
            && ResellerResource::resellerModuleEnabledForCurrentContext();
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    /** Prices are edited from the table itself, which needs the right to change products. */
    public static function canEditPrices(): bool
    {
        return Auth::user()?->canPerformModelAbility('update', Product::class) ?? false;
    }
}
