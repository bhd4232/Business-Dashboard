<?php

namespace App\Filament\Resources\SupplierPayments\Tables;

use App\Filament\Resources\SupplierPayments\SupplierPaymentResource;
use App\Models\SupplierPayment;
use App\Support\GuardedDelete;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class SupplierPaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['supplier', 'account']))
            ->columns([
                TextColumn::make('supplier.name')
                    ->label(__('Supplier'))
                    ->searchable()
                    ->sortable()
                    ->placeholder('—')
                    ->description(fn (SupplierPayment $record): string => $record->payment_number),

                TextColumn::make('account.name')
                    ->label(__('Account'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (SupplierPayment $record): string => __(SupplierPayment::METHODS[$record->method] ?? $record->method)),

                TextColumn::make('payment_date')
                    ->label(__('Date'))
                    ->date()
                    ->sortable(),

                TextColumn::make('amount')
                    ->label(__('Amount'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->color('danger'),

                TextColumn::make('reference')
                    ->label(__('Reference'))
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.supplier-payments.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('supplier_id')->label(__('Supplier'))->relationship('supplier', 'name')->searchable(),
                SelectFilter::make('account_id')->label(__('Account'))->relationship('account', 'name')->searchable(),
                SelectFilter::make('method')->label(__('Method'))->options(array_map(fn (string $label): string => __($label), SupplierPayment::METHODS)),
            ])
            ->recordActions([
                ViewAction::make()->button()->color('primary'),
                ActionGroup::make([
                    EditAction::make()->visible(fn (SupplierPayment $record): bool => SupplierPaymentResource::canEdit($record)),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton()
                    ->visible(fn (SupplierPayment $record): bool => SupplierPaymentResource::canEdit($record)),
            ])
            ->toolbarActions([BulkActionGroup::make([GuardedDelete::bulkAction(__('A payment is a transaction, so only payments made for testing can be deleted. A test payment goes to Trash: it is taken off its account and the amount comes back on the customer or supplier balance, until you restore it.'), testOption: true)])])
            ->defaultSort('payment_date', 'desc');
    }
}
