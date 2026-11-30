<?php

namespace App\Filament\Resources\CustomerRiskProfiles;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CustomerRiskProfiles\Pages\ListCustomerRiskProfiles;
use App\Models\CustomerRiskProfile;
use App\Support\Lang;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class CustomerRiskProfileResource extends Resource
{
    protected static ?string $model = CustomerRiskProfile::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Risk Profiles';

    protected static ?int $navigationSort = 1;

    public static function table(Table $table): Table
    {
        return $table->defaultSort('risk_score')->columns([
            TextColumn::make('customer.name')
                ->label(__('Customer'))
                ->searchable()
                ->icon(Heroicon::OutlinedUser)
                ->extraCellAttributes(['class' => 'zz-identity-cell'])
                ->description(fn (CustomerRiskProfile $record): ?string => $record->phone),
            TextColumn::make('phone')
                ->label(__('Phone'))
                ->searchable()
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('risk_level')
                ->label(__('Risk level'))
                ->badge()
                ->formatStateUsing(fn (string $state): string => __(Lang::map(CustomerRiskProfile::LEVELS)[$state] ?? $state))
                ->color(fn (string $state): string => match ($state) {
                    CustomerRiskProfile::LEVEL_LOW => 'success',
                    CustomerRiskProfile::LEVEL_MEDIUM => 'warning',
                    default => 'danger',
                }),
            TextColumn::make('risk_score')
                ->label(__('Score'))
                ->sortable()
                ->color(fn (CustomerRiskProfile $record): string => match ($record->risk_level) {
                    CustomerRiskProfile::LEVEL_LOW => 'success',
                    CustomerRiskProfile::LEVEL_MEDIUM => 'warning',
                    default => 'danger',
                }),
            TextColumn::make('total_courier_orders')
                ->label(__('Courier Orders'))
                ->sortable(),
            TextColumn::make('success_ratio')
                ->label(__('Success'))
                ->suffix('%')
                ->sortable(),
            TextColumn::make('return_ratio')
                ->label(__('Returns'))
                ->suffix('%')
                ->sortable(),
            TextColumn::make('cancel_ratio')
                ->label(__('Cancelled'))
                ->suffix('%')
                ->sortable()
                ->toggleable(),
            TextColumn::make('evaluated_at')
                ->label(__('Evaluated'))
                ->dateTime('d M Y, H:i')
                ->sortable(),
            ViewColumn::make('phone_card')
                ->view('filament.courier.risk-profile-card')
                ->label('')
                ->hiddenFrom('lg')
                ->extraAttributes(['class' => 'zz-cl-card-cell']),
        ])->filters([SelectFilter::make('risk_level')->label(__('Risk level'))->options(Lang::map(CustomerRiskProfile::LEVELS))]);
    }

    public static function canViewAny(): bool
    {
        return Schema::hasTable('customer_risk_profiles') && (Auth::user()?->hasPermission('sales.view') ?? false);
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

    public static function getPages(): array
    {
        return ['index' => ListCustomerRiskProfiles::route('/')];
    }
}
