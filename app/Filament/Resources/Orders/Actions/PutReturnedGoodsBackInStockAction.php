<?php

namespace App\Filament\Resources\Orders\Actions;

use App\Models\Order;
use App\Services\ReturnedGoodsService;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Auth;

/**
 * Owner decision 2026-10-15: when an order is returned its goods stay out of
 * stock until staff have looked at them. For every item staff enter how many
 * pieces are fine (a "Return" movement tied to the order puts them back on the
 * shelf) and how many came back damaged. A damaged piece is counted, not
 * shelved: it is booked as a Return and straight away written off as a
 * customer-return "Damage" (so on-hand stock does not change, and the pieces
 * appear in the damage totals labelled as customer-return damage). Pieces that
 * are not entered stay on the list, so this can be done in parts, and it never
 * takes more than was sold.
 */
class PutReturnedGoodsBackInStockAction
{
    public static function make(): Action
    {
        return Action::make('putReturnedGoodsBackInStock')
            ->label(__('Put returned goods back in stock'))
            ->icon(Heroicon::OutlinedArchiveBoxArrowDown)
            ->color('warning')
            ->visible(fn (Order $record): bool => static::allowed($record) && static::lines($record) !== [])
            ->modalHeading(fn (Order $record): string => __('Put returned goods back in stock: :order', ['order' => $record->order_number]))
            ->modalDescription(__('Check what came back. For each item enter the pieces in good condition (they are added to stock) and the pieces that came back damaged (they are counted as customer-return damage and not added to stock). Pieces you leave out stay on this list, so you can do this in parts.'))
            ->modalSubmitActionLabel(__('Save'))
            ->schema(fn (Order $record): array => collect(static::lines($record))
                ->map(fn (array $line): Section => Section::make($line['label'])
                    // info-tip:keep (live counts of this order's item, not an instruction)
                    ->description(__('Sold :sold, already checked :back, still to check :left.', [
                        'sold' => $line['sold'],
                        'back' => $line['back'],
                        'left' => $line['remaining'],
                    ]))
                    ->columns(2)
                    ->schema([
                        TextInput::make('good_'.$line['item']->getKey())
                            ->label(__('Good pieces'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue($line['remaining'])
                            ->default($line['remaining'])
                            ->required(),
                        TextInput::make('damaged_'.$line['item']->getKey())
                            ->label(__('Damaged pieces'))
                            ->numeric()
                            ->integer()
                            ->minValue(0)
                            ->maxValue($line['remaining'])
                            ->default(0)
                            ->required()
                            ->rules([
                                fn (Get $get): \Closure => function (string $attribute, mixed $value, \Closure $fail) use ($get, $line): void {
                                    $total = (int) $get('good_'.$line['item']->getKey()) + (int) $value;

                                    if ($total > $line['remaining']) {
                                        $fail(__('Good and damaged pieces together cannot be more than :left.', ['left' => $line['remaining']]));
                                    }
                                },
                            ]),
                    ]))
                ->values()
                ->all())
            ->action(function (Order $record, array $data): void {
                abort_unless(static::allowed($record), 403);

                $result = app(ReturnedGoodsService::class)->checkIn($record, $data);
                $good = $result['good'];
                $damaged = $result['damaged'];

                if (static::lines($record->fresh()) === []) {
                    app(ReturnedGoodsService::class)->markParcelReceived($record);
                }

                $parts = [];

                if ($good > 0) {
                    $parts[] = __(':count pieces were added back to stock.', ['count' => $good]);
                }

                if ($damaged > 0) {
                    $parts[] = __(':count pieces were counted as customer-return damage.', ['count' => $damaged]);
                }

                Notification::make()
                    ->title($parts !== [] ? implode(' ', $parts) : __('Nothing was added to stock.'))
                    ->color($parts !== [] ? 'success' : 'warning')
                    ->send();
            });
    }

    /**
     * One entry per item still waiting to be checked.
     *
     * @return list<array{item: \App\Models\OrderItem, label: string, sold: int, back: int, remaining: int}>
     */
    protected static function lines(Order $order): array
    {
        return app(ReturnedGoodsService::class)->lines($order);
    }

    protected static function allowed(Order $order): bool
    {
        return Auth::user()?->can('create', \App\Models\StockMovement::class) ?? false;
    }
}
