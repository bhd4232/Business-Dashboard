<?php

namespace App\Filament\Resources\CustomerRiskProfiles;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CustomerRiskProfiles\Pages\ListCustomerRiskProfiles;
use App\Filament\Resources\Customers\CustomerResource;
use App\Models\CustomerRiskProfile;
use App\Support\Lang;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class CustomerRiskProfileResource extends Resource
{
    protected static ?string $model = CustomerRiskProfile::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShieldCheck;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Risk Profiles';

    protected static ?int $navigationSort = 1;

    public static function getModelLabel(): string
    {
        return __('customer risk profile');
    }

    public static function getPluralModelLabel(): string
    {
        return __('customer risk profiles');
    }

    public static function table(Table $table): Table
    {
        $percent = fn (mixed $state): string => MoneyFormatter::screenNumber($state, 1).'%';

        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('customer'))
            ->defaultSort('risk_score')
            ->recordUrl(fn (CustomerRiskProfile $record): ?string => $record->customer && ! $record->customer->trashed() && CustomerResource::canViewAny()
                ? CustomerResource::getUrl('view', ['record' => $record->customer])
                : null)
            ->columns([
                TextColumn::make('customer.name')
                    ->label(__('Customer'))
                    ->description(fn (CustomerRiskProfile $record): ?string => $record->phone)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $either): Builder => $either
                        ->where('phone', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn (Builder $customer): Builder => $customer->where('name', 'like', "%{$search}%")))),
                TextColumn::make('risk_level')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(CustomerRiskProfile::LEVELS)[$state] ?? $state)
                    ->color(fn (string $state): string => self::levelColor($state)),
                TextColumn::make('total_courier_orders')->label(__('Courier Orders'))->formatStateUsing(fn (mixed $state): string => MoneyFormatter::screenNumber($state))->sortable(),
                TextColumn::make('success_ratio')->formatStateUsing($percent)->sortable(),
                TextColumn::make('risk_score')->toggleable(isToggledHiddenByDefault: true)->label(__('Score'))->formatStateUsing(fn (mixed $state): string => MoneyFormatter::screenNumber($state))->sortable(),
                TextColumn::make('return_ratio')->toggleable(isToggledHiddenByDefault: true)->formatStateUsing($percent)->sortable(),
                TextColumn::make('cancel_ratio')->toggleable(isToggledHiddenByDefault: true)->formatStateUsing($percent)->sortable(),
                TextColumn::make('evaluated_at')->toggleable(isToggledHiddenByDefault: true)->dateTime()->sortable(),
                ViewColumn::make('phone_card')
                    ->view('filament.customer-risk.profile-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([SelectFilter::make('risk_level')->options(Lang::map(CustomerRiskProfile::LEVELS))]);
    }

    public static function levelColor(?string $level): string
    {
        return match ($level) {
            CustomerRiskProfile::LEVEL_LOW => 'success',
            CustomerRiskProfile::LEVEL_MEDIUM => 'warning',
            default => 'danger',
        };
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
