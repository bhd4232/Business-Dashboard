<?php

namespace App\Filament\Resources\Purchases\Tables;

use App\Filament\Resources\Purchases\Support\PurchaseDocumentActions;
use App\Models\Purchase;
use App\Support\BanglaDigits;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

class PurchasesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query
                ->with(['supplier', 'warehouse'])
                ->withCount('items'))
            ->columns([
                TextColumn::make('purchase_number')
                    ->label(__('Purchase'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (Purchase $record): string => trim(LocalTime::date($record->purchase_date).' · '.trans_choice(':count item|:count items', (int) $record->items_count, ['count' => BanglaDigits::numberFormat((int) $record->items_count)]))),

                TextColumn::make('supplier.name')
                    ->label(__('Supplier'))
                    ->searchable()
                    ->sortable()
                    ->placeholder('—')
                    ->description(fn (Purchase $record): string => $record->warehouse?->name ?: __('No warehouse')),

                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => __(Purchase::STATUSES[$state] ?? Str::headline($state)))
                    ->color(fn (string $state): string => match ($state) {
                        Purchase::STATUS_RECEIVED => 'success',
                        Purchase::STATUS_CANCELLED => 'danger',
                        Purchase::STATUS_DRAFT => 'gray',
                        default => 'info',
                    })
                    ->sortable()
                    ->description(fn (Purchase $record): string => $record->nextStatus() ? __('Next: :status', ['status' => __(Purchase::STATUSES[$record->nextStatus()] ?? $record->nextStatus())]) : __('Final')),

                TextColumn::make('total_amount')
                    ->label(__('Total'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->description(fn (Purchase $record): string => __('Due :amount', ['amount' => MoneyFormatter::screenCurrency((float) $record->due_amount, 'BDT')])),

                TextColumn::make('landed_cost_total')
                    ->label(__('Landed cost'))
                    ->state(fn (Purchase $record): float => $record->landedCostTotal())
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->description(fn (Purchase $record): string => __('China to BD Costs').': '.MoneyFormatter::screenCurrency($record->chinaToBdCostTotal(), 'BDT')),

                ViewColumn::make('phone_card')
                    ->view('filament.purchases.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('supplier_id')
                    ->label(__('Supplier'))
                    ->relationship('supplier', 'name')
                    ->searchable(),
                SelectFilter::make('warehouse_id')
                    ->label(__('Warehouse'))
                    ->relationship('warehouse', 'name')
                    ->searchable(),
            ])
            ->recordActions([
                ViewAction::make()->button()->color('primary'),
                ActionGroup::make([
                    EditAction::make(),
                    PurchaseDocumentActions::make('pi'),
                    PurchaseDocumentActions::make('ci'),
                    PurchaseDocumentActions::make('pl'),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ])
            ->defaultSort('purchase_date', 'desc');
    }
}
