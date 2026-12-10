<?php

namespace App\Filament\Resources\Containers;

use App\Models\Container;
use App\Support\Lang;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

class ContainerResource extends Resource
{
    protected static ?string $model = Container::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Purchases';

    protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('Container');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Containers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Container'))
                ->schema([
                    TextInput::make('container_number')->required()->maxLength(100),
                    TextInput::make('shipping_line')->maxLength(255),
                    Select::make('status')->options(Lang::map(Container::STATUSES))->required(),
                ])
                ->columns(2),
            Section::make(__('Route'))
                ->schema([
                    TextInput::make('origin')->maxLength(255),
                    TextInput::make('destination')->maxLength(255),
                ])
                ->columns(2),
            Section::make(__('Schedule'))
                ->schema([
                    DatePicker::make('estimated_departure'),
                    DatePicker::make('actual_departure'),
                    DatePicker::make('estimated_arrival'),
                    DatePicker::make('actual_arrival'),
                ])
                ->columns(2),
            Section::make(__('Notes'))
                ->schema([
                    Textarea::make('notes')->columnSpanFull(),
                ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table->defaultSort('estimated_arrival', 'desc')
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('shipments'))
            ->columns([
                TextColumn::make('container_number')
                    ->label(__('Container'))
                    ->icon(Heroicon::OutlinedCube)
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->searchable()
                    ->sortable()
                    ->description(fn (Container $record): string => collect([$record->shipping_line, static::shipmentCount((int) $record->shipments_count)])->filter()->implode(' · ')),
                TextColumn::make('origin')
                    ->label(__('Route'))
                    ->state(fn (Container $record): string => collect([$record->origin, $record->destination])->filter()->implode(' → ') ?: '-'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(Container::STATUSES)[$state] ?? ucfirst($state))
                    ->color(fn (string $state): string => static::statusColor($state)),
                TextColumn::make('estimated_arrival')
                    ->label(__('Estimated arrival'))
                    ->formatStateUsing(fn ($state): ?string => $state?->localFormat('d M Y'))
                    ->sortable()
                    ->description(fn (Container $record): ?string => $record->actual_arrival ? __('Arrived').' '.$record->actual_arrival->localFormat('d M Y') : null),
                TextColumn::make('shipments_count')
                    ->label(__('Shipments'))
                    ->counts('shipments')
                    ->numeric()
                    ->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('phone_card')
                    ->view('filament.storefront.container-card')
                    ->label('')
                    ->hiddenFrom('xl')
                    ->extraAttributes(['class' => 'zz-cl-card-cell']),
            ])->recordActions([EditAction::make()->button()->color('primary')]);
    }

    /** "1 shipment" / "2 shipments" without a pluralisation key in the language files. */
    public static function shipmentCount(int $count): string
    {
        return $count.' '.($count === 1 ? __('shipment') : __('shipments'));
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'arrived', 'released' => 'success',
            'cancelled' => 'danger',
            'in_transit', 'customs' => 'warning',
            'booked' => 'info',
            default => 'gray',
        };
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListContainers::route('/'), 'create' => Pages\CreateContainer::route('/create'), 'edit' => Pages\EditContainer::route('/{record}/edit')];
    }
}
