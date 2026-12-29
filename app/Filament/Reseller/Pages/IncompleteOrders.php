<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\StorefrontCartRecord;
use App\Services\ResellerIncompleteOrderService;
use App\Support\BanglaDigits;
use App\Support\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Enums\Size;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

/**
 * Phase 1: incomplete orders from this reseller's own store -- customers
 * who started checkout (or left a cart) and did not finish. Only records
 * stamped with this reseller's id are listed; the main store's and other
 * resellers' incomplete orders never appear. The reseller can mark one
 * contacted, or turn it into a full order in one click (the order rules
 * and duplicate guard live in ResellerIncompleteOrderService).
 */
class IncompleteOrders extends Page implements HasTable
{
    use ForApprovedResellers;

    /** Phase 3: staff may handle orders/customers for their owner. */
    public static function canAccess(array $parameters = []): bool
    {
        return static::canAccessAsStaff();
    }
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    protected static ?int $navigationSort = 15;

    protected string $view = 'filament.reseller.pages.incomplete-orders';

    public static function getNavigationLabel(): string
    {
        return __('Incomplete orders');
    }

    public function getTitle(): string
    {
        return __('Incomplete orders');
    }

    public function table(Table $table): Table
    {
        $resellerId = (int) $this->reseller()->getKey();
        $currency = $this->currency();

        return $table
            ->stackedOnMobile()
            ->query(fn (): Builder => StorefrontCartRecord::query()
                ->where('reseller_customer_id', $resellerId)
                ->whereIn('status', [
                    StorefrontCartRecord::STATUS_ACTIVE,
                    StorefrontCartRecord::STATUS_CHECKOUT_STARTED,
                    StorefrontCartRecord::STATUS_REMINDED,
                ])
                // Ones with a phone number first -- those can be contacted.
                ->orderByRaw('phone IS NULL')
                ->orderByDesc('last_activity_at'))
            ->columns([
                TextColumn::make('customer_name')
                    ->label(__('Customer'))
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('phone')
                    ->label(__('Phone'))
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('items_count')
                    ->label(__('Pieces'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::number($state ?? 0))
                    ->alignEnd()
                    ->state(fn (StorefrontCartRecord $record): int => $record->itemCount()),
                TextColumn::make('subtotal')
                    ->label(__('Amount'))
                    ->alignEnd()
                    ->state(fn (StorefrontCartRecord $record): string => MoneyFormatter::screenCurrency(
                        (float) $record->subtotal,
                        $currency,
                    )),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->formatStateUsing(fn (string $state): string => __(StorefrontCartRecord::STATUSES[$state] ?? $state)),
                TextColumn::make('contacted_at')
                    ->label(__('Contacted'))
                    ->dateTime('j M Y, g:i A')
                    ->placeholder('—'),
                TextColumn::make('last_activity_at')
                    ->label(__('Last activity'))
                    ->dateTime('j M Y, g:i A')
                    ->sortable(),
            ])
            ->recordActions([
                Action::make('markContacted')
                    ->label(fn (StorefrontCartRecord $record): string => $record->contacted_at
                        ? __('Contacted')
                        : __('Mark contacted'))
                    ->icon(Heroicon::OutlinedPhone)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->action(function (StorefrontCartRecord $record): void {
                        abort_unless((int) $record->reseller_customer_id === (int) $this->reseller()->getKey(), 404);

                        // Toggle: marking again clears it. Either way the
                        // record must be this reseller's own (checked above).
                        $record->forceFill([
                            'contacted_at' => $record->contacted_at ? null : now(),
                        ])->save();

                        Notification::make()
                            ->success()
                            ->title($record->contacted_at ? __('Marked as contacted') : __('Contacted mark removed'))
                            ->send();
                    }),

                Action::make('convert')
                    ->label(__('Create order'))
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->button()
                    ->color('gray')
                    ->size(Size::Small)
                    ->requiresConfirmation()
                    ->modalHeading(__('Create order from this incomplete order?'))
                    ->modalDescription(fn (StorefrontCartRecord $record): string => __(
                        ':name (:phone) — :pieces pieces, :amount. Prices and stock are checked again now.',
                        [
                            'name' => $record->customer_name ?: '—',
                            'phone' => $record->phone ?: '—',
                            'pieces' => $record->itemCount(),
                            'amount' => MoneyFormatter::screenCurrency((float) $record->subtotal, $currency),
                        ],
                    ))
                    ->action(function (StorefrontCartRecord $record): void {
                        abort_unless((int) $record->reseller_customer_id === (int) $this->reseller()->getKey(), 404);

                        try {
                            $order = app(ResellerIncompleteOrderService::class)
                                ->convert($this->reseller(), $record);
                        } catch (ValidationException $exception) {
                            Notification::make()
                                ->danger()
                                ->title(__('Could not create the order'))
                                ->body(collect($exception->errors())->flatten()->implode(' '))
                                ->send();

                            return;
                        }

                        Notification::make()
                            ->success()
                            ->title(__('Order created: #:number', ['number' => $order->order_number]))
                            ->send();
                    }),
            ])
            ->searchPlaceholder(__('Search name or phone...'));
    }
}
