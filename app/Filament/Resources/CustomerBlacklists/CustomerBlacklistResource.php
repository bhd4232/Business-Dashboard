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
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Filters\SelectFilter;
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
            Section::make(__('Blacklist Entry'))
                ->icon('heroicon-o-no-symbol')
                ->columnSpanFull()
                ->extraAttributes(['class' => 'zz-pv zz-pf-card'])
                ->schema([
                    Select::make('company_id')->relationship('company', 'name')->placeholder(__('All companies (global)')),
                    TextInput::make('phone')->tel()->maxLength(40)->infoTip(__('Provide at least one customer identifier.')),
                    TextInput::make('email')->email()->maxLength(255),
                    TextInput::make('ip_address')->label(__('IP address'))->maxLength(45),
                    Textarea::make('address')->rows(3),
                    Textarea::make('reason')->required()->rows(3),
                    Toggle::make('is_active')->default(true),
                ])->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('phone')
                    ->label(__('Phone'))
                    ->searchable(['phone', 'email', 'ip_address'])
                    ->icon(Heroicon::OutlinedPhone)
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->copyable()
                    ->placeholder('—')
                    ->description(fn (CustomerBlacklist $record): ?string => collect([
                        $record->email,
                        $record->ip_address,
                        filled($record->address) ? str($record->address)->limit(60)->toString() : null,
                    ])->filter()->first()),
                TextColumn::make('company.name')
                    ->label(__('Scope'))
                    ->placeholder(__('All Companies')),
                TextColumn::make('reason')
                    ->limit(40)
                    ->wrap()
                    ->placeholder('—'),
                TextColumn::make('is_active')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? __('Active') : __('Inactive'))
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                TextColumn::make('creator.name')
                    ->label(__('Added By'))
                    ->placeholder(__('System'))
                    ->description(fn (CustomerBlacklist $record): string => $record->created_at?->localFormat('d M Y, H:i') ?: ''),
                ViewColumn::make('phone_card')
                    ->view('filament.courier.blacklist-card')
                    ->label('')
                    ->hiddenFrom('lg')
                    ->extraAttributes(['class' => 'zz-cl-card-cell']),
            ])
            ->filters([
                SelectFilter::make('is_active')
                    ->label(__('Status'))
                    ->options([1 => __('Active'), 0 => __('Inactive')]),
            ])
            ->recordActions([
                EditAction::make()->button()->color('primary'),
            ]);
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
