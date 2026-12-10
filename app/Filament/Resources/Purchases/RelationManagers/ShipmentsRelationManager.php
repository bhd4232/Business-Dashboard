<?php

namespace App\Filament\Resources\Purchases\RelationManagers;

use App\Filament\Resources\Shipments\ShipmentResource;
use App\Models\Container;
use App\Models\Purchase;
use App\Models\Shipment;
use App\Support\Lang;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema as SchemaFacade;
use Livewire\Attributes\On;

class ShipmentsRelationManager extends RelationManager
{
    protected static string $relationship = 'shipments';

    protected static ?string $title = 'Shipment & Container Tracking';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return SchemaFacade::hasTable('shipments')
            && $ownerRecord instanceof Purchase
            && ($ownerRecord->status !== 'cancelled' || $ownerRecord->shipments()->exists());
    }

    /** The phone layout's actions sheet (Purchase page) opens the same "Add shipment plan" pop-up as the button in this table. */
    #[On('zz-purchase-add-shipment')]
    public function openAddShipmentPlan(): void
    {
        if ($this->getOwnerRecord()->status === 'draft' && ! $this->isReadOnly()) {
            $this->mountAction('create', [], ['table' => true]);
        }
    }

    /**
     * Only a draft purchase can have its shipment plan changed. Filament makes relation managers read-only on View pages by
     * default; the redesigned Purchase page (owner request 2026-11-05) shows Add / Edit / Delete there too, so only the status counts.
     */
    public function isReadOnly(): bool
    {
        return $this->getOwnerRecord()->status !== 'draft';
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make(fn (): string => match ($this->getOwnerRecord()->status) {
                'received' => 'Received Purchase — Logistics History',
                'cancelled' => 'Cancelled Purchase — Logistics History',
                default => 'Draft Purchase — Shipping Plan',
            })
                // info-tip:keep (the state of this purchase)
                ->description(fn (): string => match ($this->getOwnerRecord()->status) {
                    'received' => 'This purchase has been received. Shipment records are retained as read-only history.',
                    'cancelled' => 'This purchase was cancelled. Existing shipment records are retained for audit.',
                    default => 'Plan and update the shipment and container before marking the purchase as received.',
                })
                ->schema([
                    TextInput::make('tracking_number')
                        ->label(__('Shipment / Tracking Number'))
                        ->required()
                        ->maxLength(100),
                    TextInput::make('carrier')
                        ->maxLength(255),
                    Select::make('container_id')
                        ->label(__('Container'))
                        ->relationship('container', 'container_number')
                        ->searchable()
                        ->preload()
                        ->createOptionForm([
                            TextInput::make('container_number')->required()->maxLength(100),
                            TextInput::make('shipping_line')->maxLength(255),
                            TextInput::make('origin')->maxLength(255),
                            TextInput::make('destination')->maxLength(255),
                            Select::make('status')->options(Lang::map(Container::STATUSES))->default('planned')->required(),
                            DatePicker::make('estimated_departure'),
                            DatePicker::make('estimated_arrival'),
                        ])
                        ->createOptionUsing(fn (array $data): int => Container::query()->create($data)->getKey()),
                    Select::make('transport_mode')
                        ->options(['sea' => __('Sea'), 'air' => __('Air'), 'road' => __('Road'), 'rail' => __('Rail')])
                        ->default('sea')
                        ->required(),
                    Select::make('status')
                        ->options(Lang::map(Shipment::STATUSES))
                        ->default('planned')
                        ->required(),
                    DatePicker::make('shipped_at'),
                    DatePicker::make('estimated_arrival'),
                    DatePicker::make('received_at'),
                    Textarea::make('notes')->columnSpanFull(),
                ])
                ->columns(2),
        ]);
    }

    public function table(Table $table): Table
    {
        return $table
            // info-tip:keep (the state of this purchase)
            ->description(fn (): string => match ($this->getOwnerRecord()->status) {
                'received' => 'Received purchases show completed logistics history.',
                'cancelled' => 'Cancelled purchases show audit history only.',
                default => 'Add the shipment and container plan for this draft purchase.',
            })
            ->columns([
                TextColumn::make('tracking_number')
                    ->label(__('Tracking Number'))
                    ->icon(Heroicon::OutlinedTruck)
                    ->extraCellAttributes(['class' => 'zz-identity-cell'])
                    ->searchable()
                    ->description(fn (Shipment $record): string => collect([
                        $record->carrier,
                        $record->transport_mode ? ShipmentResource::transportModes()[$record->transport_mode] ?? null : null,
                    ])->filter()->implode(' · ')),
                TextColumn::make('container.container_number')->label(__('Container'))->placeholder(__('Not assigned'))->searchable(),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(Shipment::STATUSES)[$state] ?? ucfirst($state))
                    ->color(fn (string $state): string => ShipmentResource::statusColor($state)),
                TextColumn::make('estimated_arrival')
                    ->label(__('Estimated arrival'))
                    ->formatStateUsing(fn ($state): ?string => $state?->localFormat('d M Y'))
                    ->placeholder('-'),
                TextColumn::make('received_at')
                    ->label(__('Received'))
                    ->formatStateUsing(fn ($state): ?string => $state?->localFormat('d M Y'))
                    ->placeholder('-'),
            ])
            ->headerActions([
                CreateAction::make()
                    ->label(__('Add shipment plan'))
                    ->visible(fn (): bool => $this->getOwnerRecord()->status === 'draft'),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (): bool => $this->getOwnerRecord()->status === 'draft'),
                DeleteAction::make()->visible(fn (): bool => $this->getOwnerRecord()->status === 'draft'),
            ]);
    }
}
