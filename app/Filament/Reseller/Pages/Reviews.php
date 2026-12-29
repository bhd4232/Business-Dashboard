<?php

namespace App\Filament\Reseller\Pages;

use App\Filament\Reseller\Concerns\ForApprovedResellers;
use App\Models\ProductReview;
use App\Support\BanglaDigits;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Phase 1: reviews of orders placed through this reseller, read-only.
 * Attribution is order_id -> orders.reseller_customer_id (never product,
 * which would leak other stores' reviews). Approve/reject stays with
 * the admin; pending reviews are shown so the reseller knows they are
 * waiting, rejected ones are not shown.
 */
class Reviews extends Page implements HasTable
{
    use ForApprovedResellers;
    use InteractsWithTable;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedStar;

    protected static ?int $navigationSort = 14;

    protected string $view = 'filament.reseller.pages.reviews';

    public static function getNavigationLabel(): string
    {
        return __('Reviews');
    }

    public function getTitle(): string
    {
        return __('Reviews');
    }

    public function table(Table $table): Table
    {
        $resellerId = (int) $this->reseller()->getKey();

        return $table
            ->stackedOnMobile()
            ->query(fn (): Builder => ProductReview::query()
                ->whereHas('order', fn (Builder $query): Builder => $query->where('reseller_customer_id', $resellerId))
                ->whereIn('status', [ProductReview::STATUS_PENDING, ProductReview::STATUS_APPROVED])
                ->with(['product', 'order']))
            ->columns([
                TextColumn::make('product.name')
                    ->label(__('Product'))
                    ->searchable(),
                TextColumn::make('rating')
                    ->label(__('Rating'))
                    ->formatStateUsing(fn ($state): string => BanglaDigits::number($state ?? 0))
                    ->alignEnd(),
                TextColumn::make('comment')
                    ->label(__('Review'))
                    ->wrap(),
                TextColumn::make('customer_name')
                    ->label(__('Customer')),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->formatStateUsing(fn (string $state): string => __(ProductReview::STATUSES[$state] ?? $state)),
                TextColumn::make('created_at')
                    ->label(__('Date'))
                    ->date('j M Y')
                    ->sortable(),
            ])
            ->defaultSort('created_at', 'desc');
    }
}
