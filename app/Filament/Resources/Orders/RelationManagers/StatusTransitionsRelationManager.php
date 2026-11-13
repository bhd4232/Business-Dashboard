<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Models\Order;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;

class StatusTransitionsRelationManager extends RelationManager
{
    protected static string $relationship = 'statusTransitions';

    protected static ?string $title = 'Status History';

    public function table(Table $table): Table
    {
        return $table
            ->extraAttributes(['class' => 'zz-rm-table zz-rm-status'])
            ->columns([
                ViewColumn::make('card')
                    ->label('')
                    ->view('filament.orders.relation-cards.status')
                    ->hiddenFrom('md'),
                TextColumn::make('created_at')
                    ->label('Changed At')
                    ->dateTime()
                    ->sortable()
                    ->visibleFrom('md'),
                TextColumn::make('stage')
                    ->label('Workflow Stage')
                    ->badge()
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (?string $state): string => Order::WORKFLOW_STAGES[$state ?? ''] ?? ($state ? str($state)->headline()->toString() : 'Direct update'))
                    ->placeholder('Direct update'),
                TextColumn::make('from_status')
                    ->label('From Order Status')
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (?string $state): string => Order::STATUSES[$state ?? ''] ?? ($state ? str($state)->headline()->toString() : '-')),
                TextColumn::make('to_status')
                    ->label('To Order Status')
                    ->badge()
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (string $state): string => Order::STATUSES[$state] ?? str($state)->headline()->toString()),
                TextColumn::make('from_delivery_status')
                    ->label('From Delivery')
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (?string $state): string => Order::DELIVERY_STATUSES[$state ?? ''] ?? ($state ? str($state)->headline()->toString() : '-'))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('to_delivery_status')
                    ->label('To Delivery')
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (?string $state): string => Order::DELIVERY_STATUSES[$state ?? ''] ?? ($state ? str($state)->headline()->toString() : '-')),
                TextColumn::make('changedBy.name')
                    ->label('Changed By')
                    ->placeholder('System')
                    ->visibleFrom('md'),
                TextColumn::make('source')
                    ->badge()
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (string $state): string => str($state)->headline()->toString())
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reason')
                    ->wrap()
                    ->placeholder('-')
                    ->visibleFrom('md'),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
