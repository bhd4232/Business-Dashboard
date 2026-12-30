<?php

namespace App\Filament\Resources\Resellers\RelationManagers;

use App\Filament\Resources\Orders\OrderResource;
use App\Models\Order;
use App\Support\Lang;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Every order placed through this reseller's storefront (Order::reseller(),
 * reseller_customer_id) -- distinct from the reseller's own purchase
 * history as a buyer, which stays on the regular Customer record. Read-only
 * here: order management already happens on the Orders resource itself.
 */
class OrdersRelationManager extends RelationManager
{
    protected static string $relationship = 'resellerOrders';

    protected static ?string $title = 'Store Orders';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Store Orders');
    }

    public function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('order_number')->label(__('Order #'))->searchable(),
                TextColumn::make('customer_name')->label(__('Buyer')),
                TextColumn::make('total_amount')->moneyWithoutTrailingZeroes('BDT'),
                TextColumn::make('status')->badge()
                    ->formatStateUsing(fn (string $state): string => Lang::map(Order::STATUSES)[$state] ?? $state),
                TextColumn::make('delivery_status')->label(__('Delivery status'))->badge()->placeholder('-')
                    ->formatStateUsing(fn (string $state): string => Lang::map(Order::DELIVERY_STATUSES)[$state] ?? $state),
                TextColumn::make('created_at')->dateTime()->sortable(),
                ViewColumn::make('phone_card')
                    ->view('filament.resellers.relation-order-card')
                    ->hiddenFrom('md')
                    ->label('')
                    ->extraAttributes(['class' => 'zz-reseller-rel-card-cell']),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                Action::make('open')
                    ->label(__('Open action'))
                    ->url(fn (Order $record): string => OrderResource::getUrl('view', ['record' => $record])),
            ]);
    }
}
