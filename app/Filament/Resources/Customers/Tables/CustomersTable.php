<?php

namespace App\Filament\Resources\Customers\Tables;

use App\Models\Customer;
use App\Models\CustomerRiskProfile;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\ViewColumn;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use App\Support\Lang;

class CustomersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('riskProfile'))
            ->columns([
                TextColumn::make('name')
                    ->description(fn (Customer $record): string => trim(implode(' · ', array_filter([
                        $record->phone,
                        \Illuminate\Support\Str::limit((string) $record->address, 48),
                    ]))) ?: '-')
                    ->searchable()
                    ->sortable()
                    ->extraAttributes(['class' => 'zz-customer-name']),

                TextColumn::make('phone')
                    ->searchable()
                    ->copyable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('address')
                    ->label(__('Customer Address'))
                    ->searchable()
                    ->wrap()
                    ->lineClamp(3)
                    ->placeholder('-')
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('email')
                    ->searchable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('customer_type')
                    ->label(__('Type'))
                    ->badge()
                    ->formatStateUsing(fn (?string $state): ?string => Customer::typeLabel($state))
                    ->description(fn (Customer $record): ?string => Customer::sourceLabel($record->customer_source))
                    ->sortable(),

                TextColumn::make('current_balance')
                    ->moneyWithoutTrailingZeroes('BDT')
                    ->description(fn (Customer $record): string => (float) $record->current_balance > 0 ? __('Due') : __('Paid in full'))
                    ->sortable(),

                TextColumn::make('riskProfile.risk_level')
                    ->label(__('Risk'))
                    ->badge()
                    ->placeholder(__('Not checked'))
                    ->formatStateUsing(fn (?string $state): string => Lang::map(CustomerRiskProfile::LEVELS)[$state ?? ''] ?? __('Not checked'))
                    ->color(fn (?string $state): string => match ($state) {
                        'low' => 'success', 'medium' => 'warning', 'high', 'blacklisted' => 'danger', default => 'gray',
                    }),

                TextColumn::make('riskProfile.risk_score')
                    ->label(__('Score'))
                    ->placeholder('-')
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('is_active')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'gray'),

                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),

                ViewColumn::make('phone_card')
                    ->view('filament.customers.list-card')
                    ->label('')
                    ->extraAttributes(['class' => 'zz-customer-card-cell']),
            ])
            ->filters([
                SelectFilter::make('customer_type')
                    ->label(__('Customer type'))
                    ->options(fn (): array => Customer::typeOptions()),

                SelectFilter::make('customer_source')
                    ->label(__('Customer source'))
                    ->options(fn (): array => Customer::sourceOptions()),

                TernaryFilter::make('is_active')
                    ->label(__('Active status'))
                    ->trueLabel(__('Active customers'))
                    ->falseLabel(__('Inactive customers')),

                Filter::make('has_due')
                    ->label(__('Has due'))
                    ->query(fn (Builder $query): Builder => $query->where('current_balance', '>', 0))
                    ->toggle(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                ViewAction::make()->button()->color('gray'),
                ActionGroup::make([EditAction::make()])
                    ->icon(Heroicon::EllipsisHorizontal)
                    ->color('gray')
                    ->iconButton(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
