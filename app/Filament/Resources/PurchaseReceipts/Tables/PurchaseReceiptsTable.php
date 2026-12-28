<?php

namespace App\Filament\Resources\PurchaseReceipts\Tables;

use App\Filament\Resources\PurchaseReceipts\PurchaseReceiptResource;
use App\Models\PurchaseReceipt;
use App\Support\BanglaDigits;
use App\Support\LocalTime;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class PurchaseReceiptsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['supplier', 'items']))
            ->defaultSort('received_on', 'desc')
            ->columns([
                TextColumn::make('receipt_number')
                    ->label(__('Receipt'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (PurchaseReceipt $record): string => trim(LocalTime::date($record->received_on).' · '.trans_choice(':count line|:count lines', $record->items->count(), ['count' => BanglaDigits::numberFormat($record->items->count())]))),

                TextColumn::make('supplier.name')
                    ->label(__('Supplier'))
                    ->searchable()
                    ->sortable()
                    ->placeholder('—')
                    ->description(fn (PurchaseReceipt $record): string => $record->reference ?: __('No reference')),

                TextColumn::make('total_pieces')
                    ->label(__('Pieces'))
                    ->state(fn (PurchaseReceipt $record): int => $record->totalPieces())
                    ->numeric()
                    ->description(fn (PurchaseReceipt $record): string => $record->is_opening ? __('Opening receipt') : __('Goods received')),

                TextColumn::make('total_value')
                    ->label(__('Value'))
                    ->state(fn (PurchaseReceipt $record): float => $record->totalValue())
                    ->moneyWithoutTrailingZeroes('BDT'),

                ViewColumn::make('phone_card')
                    ->view('filament.purchase-receipts.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('supplier_id')
                    ->label(__('Supplier'))
                    ->relationship('supplier', 'name')
                    ->searchable(),
                Filter::make('received_on')
                    ->label(__('Received On'))
                    ->schema([
                        DatePicker::make('from')->label(__('From')),
                        DatePicker::make('until')->label(__('To')),
                    ])
                    ->query(fn (Builder $query, array $data): Builder => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('received_on', '>=', $date))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date): Builder => $query->whereDate('received_on', '<=', $date))),
            ])
            ->recordActions([
                ViewAction::make()->button()->color('primary'),
                ActionGroup::make([
                    EditAction::make(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make()
                        ->using(fn (Collection $records) => $records->each(
                            fn ($record): bool => PurchaseReceiptResource::deleteSafely($record)
                        )),
                ]),
            ]);
    }
}
