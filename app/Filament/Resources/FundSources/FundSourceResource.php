<?php

namespace App\Filament\Resources\FundSources;

use App\Filament\Clusters\Finance;
use App\Models\FundSource;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use App\Support\Lang;

class FundSourceResource extends Resource
{
    protected static ?string $model = FundSource::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?string $cluster = Finance::class;

    protected static ?string $navigationLabel = 'Fund Sources';

    protected static ?int $navigationSort = 1;

    protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('fund source');
    }

    public static function getPluralModelLabel(): string
    {
        return __('fund sources');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Fund Source'))->columnSpanFull()->schema([
                TextInput::make('name')->required()->maxLength(255),
                Select::make('type')->options(Lang::map(FundSource::TYPES))->required()->live()->default('cash'),
                Select::make('account_id')
                    ->relationship('account', 'name', fn ($query) => $query->manual())
                    ->label(__('Linked Account'))
                    ->infoTip(__('Required for cash/bank/mobile banking/wallet/petty cash types — balance is always read from this account.'))
                    ->visible(fn (Get $get) => in_array($get('type'), FundSource::ACCOUNT_LINKED_TYPES, true))
                    ->required(fn (Get $get) => in_array($get('type'), FundSource::ACCOUNT_LINKED_TYPES, true)),
                TextInput::make('opening_balance')
                    ->numeric()->prefix('৳')->default(0)
                    ->infoTip(__('Only used for capital-type sources (investment/profit/loan/credit) that do not have a linked account.'))
                    ->visible(fn (Get $get) => ! in_array($get('type'), FundSource::ACCOUNT_LINKED_TYPES, true)),
                Toggle::make('is_active')->default(true),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->searchable()->sortable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn (string $state) => Lang::map(FundSource::TYPES)[$state] ?? $state),
                TextColumn::make('account.name')->label(__('Linked Account'))->placeholder('—'),
                TextColumn::make('balance')->label(__('Balance'))->state(fn (FundSource $record) => $record->balance())->moneyWithoutTrailingZeroes('BDT'),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->filters([SelectFilter::make('type')->options(Lang::map(FundSource::TYPES))])
            ->recordActions([EditAction::make()]);
    }

    public static function canViewAny(): bool
    {
        return Auth::user()?->canManageFundSources() ?? false;
    }

    public static function canCreate(): bool
    {
        return Auth::user()?->canManageFundSources() ?? false;
    }

    public static function canEdit(Model $record): bool
    {
        return Auth::user()?->canManageFundSources() ?? false;
    }

    public static function canDelete(Model $record): bool
    {
        return Auth::user()?->canDeleteSensitiveRecords() ?? false;
    }

    public static function getPages(): array
    {
        return [];
    }
}
