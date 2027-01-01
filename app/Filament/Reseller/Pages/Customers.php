<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\Customer;
use App\Models\Order;
use App\Support\BanglaDigits;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 1: the reseller's own customers — buyers with at least one order
 * through this reseller. Every count/total below is computed from THIS
 * reseller's orders only (reseller_customer_id filter in every aggregate),
 * because one phone number is one shared Customer row across resellers.
 * The shared row's address and balances are never shown.
 */
class Customers extends Page implements HasTable
{
    use ForApprovedResellers;

    /** Phase 3: staff may handle orders/customers for their owner. */
    public static function canAccess(array $parameters = []): bool
    {
        return static::canAccessAsStaff();
    }
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 13;

    protected string $view = 'filament.reseller.pages.customers';

    public static function getNavigationLabel(): string
    {
        return __('My customers');
    }

    public function getTitle(): string
    {
        return __('My customers');
    }

    public function table(Table $table): Table
    {
        $resellerId = (int) $this->reseller()->getKey();
        $currency = $this->currency();

        $own = fn (Builder $query): Builder => $query->where('reseller_customer_id', $resellerId);

        return $table
            ->stackedOnMobile()
            ->query(fn (): Builder => Customer::query()
                ->whereHas('orders', $own)
                ->with(['orders' => fn ($query) => $query
                    ->where('reseller_customer_id', $resellerId)
                    ->whereIn('status', Order::ACCOUNTED_STATUSES)
                    ->with('items')])
                ->withCount([
                    'orders as own_orders_count' => $own,
                    'orders as own_completed_count' => fn (Builder $query): Builder => $own($query)->delivered(),
                    'orders as own_returned_count' => fn (Builder $query): Builder => $own($query)->where('status', Order::STATUS_RETURNED),
                    'orders as own_cancelled_count' => fn (Builder $query): Builder => $own($query)->where('status', Order::STATUS_CANCELLED),
                ])
                ->withMax(['orders as own_last_order_date' => $own], 'order_date'))
            ->columns([
                // The name typed on this reseller's latest order: the shared record may carry one typed elsewhere.
                TextColumn::make('own_name')
                    ->label(__('Customer'))
                    ->state(fn (Customer $record): ?string => $record->orders()->where('reseller_customer_id', $resellerId)->latest('id')->value('customer_name'))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->whereHas('orders', fn (Builder $orders): Builder => $own($orders)->where('customer_name', 'like', '%'.$search.'%'))),
                TextColumn::make('phone')
                    ->label(__('Phone'))
                    ->searchable(),
                TextColumn::make('own_orders_count')
                    ->label(__('Orders'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::number($state ?? 0))
                    ->alignEnd(),
                TextColumn::make('own_completed_count')
                    ->label(__('Delivered'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::number($state ?? 0))
                    ->alignEnd(),
                TextColumn::make('own_returned_count')
                    ->label(__('Returned'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::number($state ?? 0))
                    ->alignEnd(),
                TextColumn::make('own_cancelled_count')
                    ->label(__('Cancelled'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::number($state ?? 0))
                    ->alignEnd(),
                TextColumn::make('own_total_spent')
                    ->label(__('Total spent'))
                    ->alignEnd()
                    ->state(fn (Customer $record): string => MoneyFormatter::screenCurrency(
                        $record->orders->sum(fn (Order $order): float => $order->buyerTotal()),
                        $currency,
                    )),
                TextColumn::make('own_last_order_date')
                    ->label(__('Last order'))
                    ->date('j M Y'),
            ])
            ->defaultSort('own_last_order_date', 'desc')
            ->searchPlaceholder(__('Search name or phone...'));
    }
}
