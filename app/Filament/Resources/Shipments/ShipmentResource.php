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
        return __('shipment');
    }

    public static function getPluralModelLabel(): string
    {
        return __('shipments');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Shipment'))
                ->icon('heroicon-o-truck')
                ->columns(2)
                ->schema([
                    TextInput::make('tracking_number')->required()->maxLength(100),
                    TextInput::make('carrier')->maxLength(255),
                    Select::make('container_id')->label(__('Container'))->relationship('container', 'container_number')->searchable()->preload(),
                    Select::make('purchase_id')->label(__('Purchase'))->relationship('purchase', 'purchase_number')->searchable()->preload(),
                    Select::make('transport_mode')->options(fn (): array => self::modeOptions())->required(),
                    Select::make('status')->options(Lang::map(Shipment::STATUSES))->required(),
                ]),
            Section::make(__('Dates'))
                ->icon('heroicon-o-calendar-days')
                ->columns(2)
                ->schema([
                    DatePicker::make('shipped_at'),
                    DatePicker::make('estimated_arrival'),
                    DatePicker::make('received_at'),
                    Textarea::make('notes')->columnSpanFull(),
                ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('tracking_number')->searchable()->sortable(), TextColumn::make('purchase.purchase_number')->label(__('Purchase'))->searchable(), TextColumn::make('container.container_number')->label(__('Container'))->searchable(), TextColumn::make('carrier'), TextColumn::make('transport_mode')->badge()->formatStateUsing(fn (string $state): string => self::modeLabel($state)), TextColumn::make('status')->badge()->formatStateUsing(fn (string $state): string => self::statusLabel($state))->color(fn (string $state): string => self::statusColor($state)), TextColumn::make('estimated_arrival')->date()->sortable(),
            ViewColumn::make('phone_card')->view('filament.shipments.list-card')->label('')->hiddenFrom('md'),
        ])->recordActions([EditAction::make()]);
    }

    /** @return array<string, string> */
    public static function modeOptions(): array
    {
        return ['sea' => __('Sea'), 'air' => __('Air'), 'road' => __('Road'), 'rail' => __('Rail')];
    }

    public static function modeLabel(?string $mode): string
    {
        return self::modeOptions()[$mode] ?? (string) $mode;
    }

    public static function statusLabel(string $status): string
    {
        return __(Shipment::STATUSES[$status] ?? $status);
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'shipped', 'in_transit', 'customs' => 'warning',
            'booked' => 'info',
            'received' => 'success',
            'cancelled' => 'danger',
            default => 'gray',
        };
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListShipments::route('/'), 'create' => Pages\CreateShipment::route('/create'), 'edit' => Pages\EditShipment::route('/{record}/edit')];
    }
}
