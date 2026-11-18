<?php

namespace App\Filament\Resources\CustomerPayments\Tables;

use App\Models\CustomerPayment;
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

class CustomerPaymentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['customer', 'account']))
            ->columns([
                TextColumn::make('customer.name')
                    ->label(__('Customer'))
                    ->searchable()
                    ->sortable()
                    ->placeholder('—')
                    ->description(fn (CustomerPayment $record): string => $record->payment_number),

                TextColumn::make('account.name')
                    ->label(__('Account'))
                    ->searchable()
                    ->sortable()
                    ->description(fn (CustomerPayment $record): string => __(CustomerPayment::METHODS[$record->method] ?? $record->method)),

                TextColumn::make('payment_date')
                    ->label(__('Date'))
                    ->date()
                    ->sortable(),

                TextColumn::make('amount')
                    ->label(__('Amount'))
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->sortable()
                    ->color('success'),

                TextColumn::make('reference')
                    ->label(__('Reference'))
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.customer-payments.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('customer_id')->label(__('Customer'))->relationship('customer', 'name')->searchable(),
                SelectFilter::make('account_id')->label(__('Account'))->relationship('account', 'name')->searchable(),
                SelectFilter::make('method')->label(__('Method'))->options(array_map(fn (string $label): string => __($label), CustomerPayment::METHODS)),
            ])
            ->recordActions([
                ViewAction::make()->button()->color('primary'),
                ActionGroup::make([
                    EditAction::make()->visible(fn (CustomerPayment $record): bool => \App\Filament\Resources\CustomerPayments\CustomerPaymentResource::canEdit($record)),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton()
                    ->visible(fn (CustomerPayment $record): bool => \App\Filament\Resources\CustomerPayments\CustomerPaymentResource::canEdit($record)),
            ])
            ->toolbarActions([BulkActionGroup::make([GuardedDelete::bulkAction(__('A payment is a transaction, so only payments made for testing can be deleted. A test payment goes to Trash: it is taken off its account and the amount comes back on the customer or supplier balance, until you restore it.'), testOption: true)])])
            ->defaultSort('payment_date', 'desc');
    }
}
