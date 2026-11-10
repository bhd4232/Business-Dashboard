<?php

namespace App\Filament\Resources\Warehouses;

use App\Filament\Clusters\Inventory;
use App\Filament\Concerns\TrashFollowsDelete;
use App\Filament\Resources\Warehouses\Pages\CreateWarehouse;
use App\Filament\Resources\Warehouses\Pages\EditWarehouse;
use App\Filament\Resources\Warehouses\Pages\ListWarehouses;
use App\Filament\Resources\Warehouses\Pages\TrashedWarehouses;
use App\Models\Warehouse;
use App\Support\CompanyScopedUnique;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Physical warehouses of the current company. A company can keep stock in
 * several places; one is the default used on purchases and orders.
 */
class WarehouseResource extends Resource
{
    use TrashFollowsDelete;

    protected static ?string $model = Warehouse::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $cluster = Inventory::class;

    protected static ?int $navigationSort = 5;

    protected static ?string $recordTitleAttribute = 'name';

    public static function getNavigationLabel(): string
    {
        return __('Warehouses');
    }

    public static function getModelLabel(): string
    {
        return __('Warehouse');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Warehouses');
    }

    public static function hasRecordTitle(): bool
    {
        return true;
    }

    public static function getRecordTitle(?Model $record): string|Htmlable|null
    {
        return $record?->name ?? parent::getRecordTitle($record);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->columns(1)->components([
            Section::make(__('Warehouse details'))
                ->infoTip(__('A warehouse is a physical place where this company keeps stock. Add every place you receive goods; one warehouse is the default and is preselected on purchases and orders.'))
                ->schema([
                    TextInput::make('name')
                        ->label(__('Name'))
                        ->required()
                        ->maxLength(255),

                    TextInput::make('code')
                        ->label(__('Code'))
                        ->required()
                        ->maxLength(30)
                        ->rule('regex:/^[A-Za-z0-9-]+$/')
                        ->unique(ignoreRecord: true, modifyRuleUsing: CompanyScopedUnique::rule())
                        ->dehydrateStateUsing(fn (?string $state): string => Str::upper(trim((string) $state)))
                        ->infoTip(__('A short code used in reports and stock lists. Letters, numbers and dashes only; unique within the company.')),

                    Textarea::make('address')
                        ->label(__('Address'))
                        ->rows(3)
                        ->columnSpanFull(),

                    TextInput::make('contact_person')
                        ->label(__('Contact person'))
                        ->maxLength(255),

                    TextInput::make('phone')
                        ->label(__('Phone'))
                        ->tel()
                        ->maxLength(30),

                    Toggle::make('is_default')
                        ->label(__('Default warehouse'))
                        ->infoTip(__('The default is preselected on a new purchase and a new order. Only one warehouse can be the default; setting this one turns the old default off.')),

                    Toggle::make('is_active')
                        ->label(__('Active'))
                        ->default(true)
                        ->infoTip(__('Inactive warehouses stay in the history but are not offered on new purchases or orders.')),

                    TextInput::make('sort_order')
                        ->label(__('Sort order'))
                        ->integer()
                        ->default(0)
                        ->minValue(0),
                ])
                ->columns(2),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->searchable()
                    ->sortable(),

                TextColumn::make('code')
                    ->label(__('Code'))
                    ->badge()
                    ->searchable(),

                TextColumn::make('address')
                    ->label(__('Address'))
                    ->limit(40)
                    ->toggleable(isToggledHiddenByDefault: true),

                TextColumn::make('contact_person')
                    ->label(__('Contact person'))
                    ->searchable()
                    ->toggleable(),

                TextColumn::make('phone')
                    ->label(__('Phone'))
                    ->toggleable(isToggledHiddenByDefault: true),

                IconColumn::make('is_default')
                    ->label(__('Default'))
                    ->boolean(),

                IconColumn::make('is_active')
                    ->label(__('Active'))
                    ->boolean(),

                TextColumn::make('sort_order')
                    ->label(__('Sort order'))
                    ->numeric()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                TernaryFilter::make('is_default')
                    ->label(__('Default warehouse')),

                TernaryFilter::make('is_active')
                    ->label(__('Active')),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    public static function canDelete(Model $record): bool
    {
        return ! $record->is_default && parent::canDelete($record);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListWarehouses::route('/'),
            'create' => CreateWarehouse::route('/create'),
            'trash' => TrashedWarehouses::route('/trash'),
            'edit' => EditWarehouse::route('/{record}/edit'),
        ];
    }
}
