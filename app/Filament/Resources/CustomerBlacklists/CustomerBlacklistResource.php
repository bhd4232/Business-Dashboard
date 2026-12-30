<?php

namespace App\Filament\Resources\CustomerBlacklists;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CustomerBlacklists\Pages\CreateCustomerBlacklist;
use App\Filament\Resources\CustomerBlacklists\Pages\EditCustomerBlacklist;
use App\Filament\Resources\CustomerBlacklists\Pages\ListCustomerBlacklists;
use App\Models\CustomerBlacklist;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema as SchemaFacade;

class CustomerBlacklistResource extends Resource
{
    protected static ?string $model = CustomerBlacklist::class;

    public static function getModelLabel(): string
    {
        return __('customer blacklist');
    }

    public static function getPluralModelLabel(): string
    {
        return __('customer blacklists');
    }

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNoSymbol;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Blacklists';

    protected static ?int $navigationSort = 2;

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Blacklist Entry'))->columnSpanFull()->schema([
                TextInput::make('phone')->tel()->maxLength(40)->infoTip(__('Provide at least one customer identifier.')),
                TextInput::make('email')->email()->maxLength(255),
                TextInput::make('ip_address')->label(__('IP address'))->maxLength(45),
                Textarea::make('address')->rows(3),
                Textarea::make('reason')->required()->rows(3),
                Select::make('company_id')->label(__('Company'))->relationship('company', 'name')->placeholder(__('All companies (global)')),
                Toggle::make('is_active')->default(true),
            ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('company.name')->label(__('Scope'))->placeholder(__('All Companies')),
            TextColumn::make('phone')->searchable()->placeholder('-'),
            TextColumn::make('email')->toggleable(isToggledHiddenByDefault: true)->searchable()->placeholder('-'),
            TextColumn::make('ip_address')->toggleable(isToggledHiddenByDefault: true)->label(__('IP address'))->searchable()->placeholder('-'),
            TextColumn::make('address')->toggleable(isToggledHiddenByDefault: true)->limit(40)->placeholder('-'),
            TextColumn::make('reason')->limit(50),
            IconColumn::make('is_active')->boolean(),
            TextColumn::make('creator.name')->toggleable(isToggledHiddenByDefault: true)->label(__('Added By'))->placeholder(__('System')),
            TextColumn::make('created_at')->dateTime()->sortable(),
            ViewColumn::make('phone_card')
                ->view('filament.customer-risk.blacklist-card')
                ->label('')
                ->hiddenFrom('md'),
        ])->recordActions([EditAction::make()->button()->color('gray')]);
    }

    public static function canViewAny(): bool
    {
        return SchemaFacade::hasTable('customer_blacklists') && (Auth::user()?->isSuperAdmin() ?? false);
    }

    public static function canCreate(): bool
    {
        return SchemaFacade::hasTable('customer_blacklists') && (Auth::user()?->isSuperAdmin() ?? false);
    }

    public static function canEdit($record): bool
    {
        return SchemaFacade::hasTable('customer_blacklists') && (Auth::user()?->isSuperAdmin() ?? false);
    }

    public static function canDelete($record): bool
    {
        return SchemaFacade::hasTable('customer_blacklists') && (Auth::user()?->isSuperAdmin() ?? false);
    }

    public static function getPages(): array
    {
        return ['index' => ListCustomerBlacklists::route('/'), 'create' => CreateCustomerBlacklist::route('/create'), 'edit' => EditCustomerBlacklist::route('/{record}/edit')];
    }
}
