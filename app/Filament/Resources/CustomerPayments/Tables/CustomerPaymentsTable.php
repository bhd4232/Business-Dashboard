<?php

namespace App\Filament\Resources\CustomerPayments\Tables;

use App\Models\CustomerPayment;
use App\Support\GuardedDelete;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Support\Lang;

class CustomerPaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['customer', 'account']))
            ->columns([
                TextColumn::make('payment_number')->label(__('Payment Number'))->searchable()->sortable(),
                TextColumn::make('customer.name')->searchable()->sortable(),
                TextColumn::make('account.name')->label(__('Account'))->searchable()->sortable(),
                TextColumn::make('payment_date')->date()->sortable(),
                TextColumn::make('amount')->moneyWithoutTrailingZeroes('BDT')->sortable(),
                TextColumn::make('method')->badge()->formatStateUsing(fn (?string $state): string => __(Lang::map(CustomerPayment::METHODS)[$state ?? ''] ?? str($state)->headline()->toString())),
            ])
            ->filters([
                SelectFilter::make('customer_id')->label(__('Customer'))->relationship('customer', 'name')->searchable(),
                SelectFilter::make('account_id')->label(__('Account'))->relationship('account', 'name')->searchable(),
                SelectFilter::make('method')->options(Lang::map(CustomerPayment::METHODS)),
            ])
            ->recordActions([ViewAction::make(), EditAction::make()])
            ->toolbarActions([BulkActionGroup::make([GuardedDelete::bulkAction(__('A payment is a transaction, so only payments made for testing can be deleted. A test payment goes to Trash: it is taken off its account and the amount comes back on the customer or supplier balance, until you restore it.'), testOption: true)])])
            ->defaultSort('payment_date', 'desc');
    }
}
