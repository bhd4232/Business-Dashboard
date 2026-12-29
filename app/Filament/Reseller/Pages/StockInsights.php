<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Support\BanglaDigits;
use App\Support\InfoTip;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 2: stock insight for the products this reseller picked for their
 * store — current stock, how many pieces THEY sold in the last 30 days,
 * and roughly how long the stock lasts at that rate. The sales rate is
 * this reseller's own orders only (reseller_customer_id), never other
 * resellers' or the main store's, so no one else's sales leak; the page
 * says the estimate is based on their own sales. A picked product with
 * stock but no sale by this reseller in 30 days is marked slow-moving
 * (dead stock for this store). Read-only; no cost or base price shown.
 */
class StockInsights extends Page implements HasTable
{
    use ForApprovedResellers;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static ?int $navigationSort = 16;

    protected string $view = 'filament.reseller.pages.stock-insights';

    public static function getNavigationLabel(): string
    {
        return __('Stock insight');
    }

    public function getTitle(): string
    {
        return __('Stock insight');
    }

    public function getHeading(): string|Htmlable
    {
        return InfoTip::heading(
            __('Stock insight'),
            __('Based on your own sales in the last 30 days.'),
        );
    }

    /** Pieces this reseller sold of each product in the last 30 days. */
    protected function soldLast30Days(): array
    {
        return OrderItem::query()
            ->whereHas('order', fn (Builder $query): Builder => $query
                ->where('reseller_customer_id', (int) $this->reseller()->getKey())
                ->whereIn('status', Order::ACCOUNTED_STATUSES)
                ->where('order_date', '>=', now()->subDays(30)->toDateString()))
            ->selectRaw('product_id, SUM(quantity) as pieces')
            ->groupBy('product_id')
            ->pluck('pieces', 'product_id')
            ->map(fn ($pieces): int => (int) $pieces)
            ->all();
    }

    public function table(Table $table): Table
    {
        $resellerId = (int) $this->reseller()->getKey();
        $sold = $this->soldLast30Days();

        return $table
            ->stackedOnMobile()
            ->query(fn (): Builder => Product::query()
                ->whereIn('id', ResellerProduct::query()
                    ->where('customer_id', $resellerId)
                    ->where('is_active', true)
                    ->select('product_id')))
            ->columns([
                TextColumn::make('name')
                    ->label(__('Product'))
                    ->searchable(),
                TextColumn::make('sku')
                    ->label(__('SKU'))
                    ->searchable(),
                TextColumn::make('stock')
                    ->label(__('Stock'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::number($state ?? 0))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('sold_30_days')
                    ->label(__('You sold (30 days)'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::number($state ?? 0))
                    ->alignEnd()
                    ->state(fn (Product $record): int => $sold[(int) $record->getKey()] ?? 0),
                TextColumn::make('days_left')
                    ->label(__('Stock lasts about'))
                    ->alignEnd()
                    ->state(function (Product $record) use ($sold): string {
                        $pieces = $sold[(int) $record->getKey()] ?? 0;

                        if ((int) $record->stock <= 0) {
                            return __('Out of stock');
                        }

                        if ($pieces <= 0) {
                            return __('No sale in 30 days');
                        }

                        $days = (int) floor(((int) $record->stock) / ($pieces / 30));

                        return BanglaDigits::number($days).' '.__('days');
                    }),
            ])
            ->defaultSort('stock', 'asc')
            ->searchPlaceholder(__('Search product or SKU...'));
    }
}
