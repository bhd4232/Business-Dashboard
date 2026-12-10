<?php

namespace App\Filament\Resources\ExchangeRates;

use App\Filament\Clusters\Investments;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\ExchangeRates\Pages\CreateExchangeRate;
use App\Filament\Resources\ExchangeRates\Pages\EditExchangeRate;
use App\Filament\Resources\ExchangeRates\Pages\ListExchangeRates;
use App\Filament\Resources\ExchangeRates\Pages\TrashedExchangeRates;
use App\Models\ExchangeRate;
use App\Services\CompanyContext;
use BackedEnum;
use Filament\Actions\ActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\Rules\Unique;

/**
 * Daily USD and RMB rates, typed by staff (17_IMS_IN_PORTAL_PLAN.md, phase R).
 * A project cost entered in a foreign currency is converted with the newest
 * rate on or before its date.
 */
class ExchangeRateResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = ExchangeRate::class;

    protected static ?string $cluster = Investments::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCurrencyDollar;

    protected static ?int $navigationSort = 7;

    protected static ?string $recordTitleAttribute = 'currency';

    public static function getNavigationLabel(): string
    {
        return __('Exchange Rates');
    }

    public static function getModelLabel(): string
    {
        return __('exchange rate');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Exchange Rates');
    }

    /** The list was open to every signed-in staff member (audit SEC-04): it needs the investments module. */
    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user !== null && ($user->isSuperAdmin() || $user->hasPermission('investments.view') || $user->hasPermission('investments.manage'));
    }

    public static function canManage(): bool
    {
        return auth()->user()?->hasPermission('investments.manage') ?? false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Exchange rate'))
                ->icon('heroicon-o-currency-dollar')
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->schema([
                    Select::make('currency')
                        ->label(__('Currency'))
                        ->options(collect(ExchangeRate::CURRENCIES)->map(fn (string $label): string => __($label))->all())
                        ->required()
                        ->live(),
                    DatePicker::make('rate_date')
                        ->label(__('Rate date'))
                        ->default(now())
                        ->required()
                        ->unique(
                            table: 'exchange_rates',
                            column: 'rate_date',
                            ignoreRecord: true,
                            modifyRuleUsing: fn (Unique $rule, Get $get): Unique => $rule
                                ->where('company_id', app(CompanyContext::class)->id())
                                ->where('currency', $get('currency')),
                        )
                        ->validationMessages(['unique' => __('A rate for this currency and day is already on file, possibly in Trash. Edit it, or restore or permanently delete the one in Trash.')]),
                    TextInput::make('rate')
                        ->label(__('Rate (BDT for 1 unit)'))
                        ->numeric()->minValue(0.000001)->required(),
                    TextInput::make('note')->label(__('Note'))->maxLength(255)->columnSpanFull(),
                ])->columns(['default' => 1, 'md' => 2]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('rate_date', 'desc')
            ->columns([
                TextColumn::make('rate_date')->label(__('Rate date'))->date()->sortable(),
                TextColumn::make('currency')->label(__('Currency'))
                    ->formatStateUsing(fn (string $state): string => ExchangeRate::labelFor($state))
                    ->badge()
                    ->searchable()
                    ->sortable(),
                TextColumn::make('rate')->label(__('Rate (BDT for 1 unit)'))
                    ->formatStateUsing(fn (string $state): string => rtrim(rtrim(\App\Support\BanglaDigits::numberFormat((float) $state, 6), '0'), '.')),
                TextColumn::make('note')->label(__('Note'))->placeholder('-')->limit(40)->searchable(),
                TextColumn::make('creator.name')->label(__('Entered by'))->placeholder('-')->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('phone_card')
                    ->view('filament.exchange-rates.list-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ])
            ->filters([
                SelectFilter::make('currency')->label(__('Currency'))
                    ->options(collect(ExchangeRate::CURRENCIES)->map(fn (string $label): string => __($label))->all()),
            ])
            ->recordActions([
                EditAction::make()->button()->color('primary'),
                ActionGroup::make([
                    DeleteAction::make(),
                ])
                    ->icon('heroicon-o-ellipsis-horizontal')
                    ->color('gray')
                    ->iconButton(),
            ]);
    }

    public static function canCreate(): bool
    {
        return static::canManage();
    }

    public static function canEdit(Model $record): bool
    {
        return static::canManage();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canManage();
    }

    public static function canDeleteAny(): bool
    {
        return static::canManage();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListExchangeRates::route('/'),
            'trash' => TrashedExchangeRates::route('/trash'),
            'create' => CreateExchangeRate::route('/create'),
            'edit' => EditExchangeRate::route('/{record}/edit'),
        ];
    }
}
