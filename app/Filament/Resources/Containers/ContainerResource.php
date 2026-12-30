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
use UnitEnum;

class ContainerResource extends Resource
{
    protected static ?string $model = Container::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCube;

    protected static string|UnitEnum|null $navigationGroup = 'Purchases';

    protected static bool $shouldRegisterNavigation = false;

    public static function getModelLabel(): string
    {
        return __('container');
    }

    public static function getPluralModelLabel(): string
    {
        return __('containers');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(__('Container'))
                ->icon('heroicon-o-cube')
                ->columns(2)
                ->schema([
                    TextInput::make('container_number')->required()->maxLength(100),
                    TextInput::make('shipping_line')->maxLength(255),
                    TextInput::make('origin')->maxLength(255),
                    TextInput::make('destination')->maxLength(255),
                    Select::make('status')->options(Lang::map(Container::STATUSES))->required(),
                ]),
            Section::make(__('Dates'))
                ->icon('heroicon-o-calendar-days')
                ->columns(2)
                ->schema([
                    DatePicker::make('estimated_departure'),
                    DatePicker::make('actual_departure'),
                    DatePicker::make('estimated_arrival'),
                    DatePicker::make('actual_arrival'),
                    Textarea::make('notes')->columnSpanFull(),
                ]),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table->columns([
            TextColumn::make('container_number')->searchable()->sortable(), TextColumn::make('shipping_line')->searchable(), TextColumn::make('origin'), TextColumn::make('destination'), TextColumn::make('status')->badge()->formatStateUsing(fn (string $state): string => self::statusLabel($state))->color(fn (string $state): string => self::statusColor($state)), TextColumn::make('estimated_arrival')->date()->sortable(), TextColumn::make('shipments_count')->counts('shipments')->label(__('Shipments')),
            ViewColumn::make('phone_card')->view('filament.containers.list-card')->label('')->hiddenFrom('md'),
        ])->recordActions([EditAction::make()]);
    }

    public static function statusLabel(string $status): string
    {
        return __(Container::STATUSES[$status] ?? $status);
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'in_transit', 'customs' => 'warning',
            'booked' => 'info',
            'arrived', 'released' => 'success',
            'cancelled' => 'danger',
            default => 'gray',
        };
    }

    public static function getPages(): array
    {
        return ['index' => Pages\ListContainers::route('/'), 'create' => Pages\CreateContainer::route('/create'), 'edit' => Pages\EditContainer::route('/{record}/edit')];
    }
}
