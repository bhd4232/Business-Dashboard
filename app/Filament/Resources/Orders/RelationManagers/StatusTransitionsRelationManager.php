<?php

namespace App\Filament\Resources\Orders\RelationManagers;

use App\Models\Order;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;
use App\Support\Lang;

class StatusTransitionsRelationManager extends RelationManager
{
    protected static string $relationship = 'statusTransitions';

    protected static ?string $title = 'Status History';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Status History');
    }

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
                    ->label(__('Changed At'))
                    ->dateTime()
                    ->sortable()
                    ->visibleFrom('md'),
                TextColumn::make('stage')
                    ->label(__('Workflow Stage'))
                    ->badge()
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(Order::WORKFLOW_STAGES)[$state ?? ''] ?? ($state ? str($state)->headline()->toString() : 'Direct update')))
                    ->placeholder(__('Direct update')),
                TextColumn::make('from_status')
                    ->label(__('From Order Status'))
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(Order::STATUSES)[$state ?? ''] ?? ($state ? str($state)->headline()->toString() : '-'))),
                TextColumn::make('to_status')
                    ->label(__('To Order Status'))
                    ->badge()
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (string $state): string => __(Lang::map(Order::STATUSES)[$state] ?? str($state)->headline()->toString())),
                TextColumn::make('from_delivery_status')
                    ->label(__('From Delivery'))
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(Order::DELIVERY_STATUSES)[$state ?? ''] ?? ($state ? str($state)->headline()->toString() : '-')))
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('to_delivery_status')
                    ->label(__('To Delivery'))
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (?string $state): string => __(Lang::map(Order::DELIVERY_STATUSES)[$state ?? ''] ?? ($state ? str($state)->headline()->toString() : '-'))),
                TextColumn::make('changedBy.name')
                    ->label(__('Changed By'))
                    ->placeholder(__('System'))
                    ->visibleFrom('md'),
                TextColumn::make('source')->label(__('Source'))
                    ->badge()
                    ->visibleFrom('md')
                    ->formatStateUsing(fn (string $state): string => str($state)->headline()->toString())
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('reason')->label(__('Reason'))
                    ->wrap()
                    ->placeholder('-')
                    ->visibleFrom('md'),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
