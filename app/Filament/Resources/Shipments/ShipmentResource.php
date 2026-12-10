<?php

namespace App\Filament\Resources\Shipments;

use App\Models\Shipment;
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
use UnitEnum;

class ShipmentResource extends Resource
{
    protected static ?string $model = Shipment::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedGlobeAsiaAustralia;

    protected static string|UnitEnum|null $navigationGroup = 'Purchases';

    protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('Shipment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Shipments');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Shipment'))
                ->schema([
                    TextInput::make('tracking_number')->required()->maxLength(100),
                    TextInput::make('carrier')->maxLength(255),
                    Select::make('transport_mode')->options(static::transportModes())->required(),
                    Select::make('status')->options(Lang::map(Shipment::STATUSES))->required(),
                ])
                ->columns(2),
            Section::make(__('Links'))
                ->schema([
                    Select::make('container_id')->relationship('container', 'container_number')->searchable()->preload(),
                    Select::make('purchase_id')->relationship('purchase', 'purchase_number')->searchable()->preload(),
                ])
                ->columns(2),
            Section::make(__('Schedule'))
                ->schema([
                    DatePicker::make('shipped_at'),
                    DatePicker::make('estimated_arrival'),
                    DatePicker::make('received_at'),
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
        return $table->defaultSort('estimated_arrival', 'desc')->columns([
            TextColumn::make('tracking_number')
                ->label(__('Tracking number'))
                ->icon(Heroicon::OutlinedTruck)
                ->extraCellAttributes(['class' => 'zz-identity-cell'])
                ->searchable()
                ->sortable()
                ->description(fn (Shipment $record): string => collect([$record->carrier, $record->transport_mode ? static::transportModes()[$record->transport_mode] ?? null : null])->filter()->implode(' · ')),
            TextColumn::make('purchase.purchase_number')
                ->label(__('Purchase'))
                ->searchable()
                ->placeholder('-'),
            TextColumn::make('container.container_number')
                ->label(__('Container'))
                ->searchable()
                ->placeholder(__('Not assigned')),
            TextColumn::make('transport_mode')
                ->label(__('Mode'))
                ->badge()
                ->formatStateUsing(fn (?string $state): string => static::transportModes()[$state] ?? ucfirst((string) $state))
                ->toggleable(isToggledHiddenByDefault: true),
            TextColumn::make('status')
                ->badge()
                ->formatStateUsing(fn (string $state): string => Lang::map(Shipment::STATUSES)[$state] ?? ucfirst($state))
                ->color(fn (string $state): string => static::statusColor($state)),
            TextColumn::make('estimated_arrival')
                ->label(__('Estimated arrival'))
                ->formatStateUsing(fn ($state): ?string => $state?->localFormat('d M Y'))
                ->sortable()
                ->description(fn (Shipment $record): ?string => $record->received_at ? __('Received').' '.$record->received_at->localFormat('d M Y') : null),
            ViewColumn::make('phone_card')
                ->view('filament.storefront.shipment-card')
                ->label('')
                ->hiddenFrom('xl')
                ->extraAttributes(['class' => 'zz-cl-card-cell']),
        ])->recordActions([EditAction::make()->button()->color('primary')]);
    }

    /**
     * @return array<string, string>
     */
    public static function transportModes(): array
    {
        return ['sea' => __('Sea'), 'air' => __('Air'), 'road' => __('Road'), 'rail' => __('Rail')];
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'received' => 'success',
            'cancelled' => 'danger',
            'shipped', 'in_transit', 'customs' => 'warning',
            'booked' => 'info',
            default => 'gray',
        };
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListShipments::route('/'), 'create' => Pages\CreateShipment::route('/create'), 'edit' => Pages\EditShipment::route('/{record}/edit')];
    }
}
