<?php

namespace App\Filament\Resources\CustomerRiskEvents;

use App\Filament\Clusters\Courier;
use App\Filament\Resources\CustomerRiskEvents\Pages\ListCustomerRiskEvents;
use App\Filament\Resources\Orders\OrderResource;
use App\Models\CustomerRiskEvent;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ViewColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;

class CustomerRiskEventResource extends Resource
{
    protected static ?string $model = CustomerRiskEvent::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClock;

    protected static ?string $cluster = Courier::class;

    protected static ?string $navigationLabel = 'Risk Events';

    protected static ?int $navigationSort = 4;

    public static function getModelLabel(): string
    {
        return __('customer risk event');
    }

    public static function getPluralModelLabel(): string
    {
        return __('customer risk events');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with(['customer', 'order']))
            ->defaultSort('created_at', 'desc')
            ->recordUrl(fn (CustomerRiskEvent $record): ?string => $record->order && OrderResource::canViewAny()
                ? OrderResource::getUrl('view', ['record' => $record->order])
                : null)
            ->columns([
                TextColumn::make('customer.name')
                    ->label(__('Customer'))
                    ->description(fn (CustomerRiskEvent $record): ?string => $record->order?->order_number)
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $either): Builder => $either
                        ->whereHas('customer', fn (Builder $customer): Builder => $customer->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('order', fn (Builder $order): Builder => $order->where('order_number', 'like', "%{$search}%"))))
                    ->placeholder('-'),
                TextColumn::make('event_type')
                    ->badge()
                    ->formatStateUsing(fn (string $state): string => self::eventLabel($state))
                    ->color(fn (string $state): string => self::eventColor($state)),
                TextColumn::make('details')
                    ->state(fn (CustomerRiskEvent $record): ?string => self::details($record))
                    ->wrap()
                    ->placeholder('—'),
                TextColumn::make('score_change')
                    ->formatStateUsing(fn (mixed $state): string => self::signed((int) $state))
                    ->color(fn (mixed $state): string => (int) $state < 0 ? 'danger' : ((int) $state > 0 ? 'success' : 'gray'))
                    ->sortable(),
                TextColumn::make('created_at')->dateTime()->sortable(),
                TextColumn::make('metadata')
                    ->label(__('Metadata'))
                    ->formatStateUsing(fn ($state): string => is_array($state) ? json_encode($state) : (string) $state)
                    ->limit(60)
                    ->toggleable(isToggledHiddenByDefault: true),
                ViewColumn::make('phone_card')
                    ->view('filament.customer-risk.event-card')
                    ->label('')
                    ->hiddenFrom('md'),
            ]);
    }

    public static function eventLabel(string $type): string
    {
        return match ($type) {
            'order_delivered' => __('Delivered'),
            'order_returned' => __('Returned'),
            'order_cancelled' => __('Cancelled'),
            'external_courier_fraud_check' => __('Courier fraud check'),
            default => str($type)->headline()->toString(),
        };
    }

    public static function eventColor(string $type): string
    {
        return match ($type) {
            'order_delivered' => 'success',
            'order_returned' => 'danger',
            'order_cancelled' => 'warning',
            default => 'gray',
        };
    }

    public static function signed(int $change): string
    {
        return ($change > 0 ? '+' : ($change < 0 ? '−' : '')).MoneyFormatter::screenNumber(abs($change));
    }

    /** What the couriers answered, in words; a delivery event says it all in its name already. */
    public static function details(CustomerRiskEvent $record): ?string
    {
        $couriers = collect($record->metadata ?? [])->filter(fn (mixed $stats): bool => is_array($stats) && array_key_exists('total', $stats));

        if ($couriers->isEmpty()) {
            return null;
        }

        return __(':total parcels, :success delivered', [
            'total' => MoneyFormatter::screenNumber($couriers->sum('total')),
            'success' => MoneyFormatter::screenNumber($couriers->sum('success')),
        ]);
    }

    public static function canViewAny(): bool
    {
        return Schema::hasTable('customer_risk_events') && (Auth::user()?->hasPermission('sales.view') ?? false);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return ['index' => ListCustomerRiskEvents::route('/')];
    }
}
