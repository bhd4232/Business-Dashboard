<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Filament\Pages\NeedsAttention;
use App\Filament\Resources\CustomerRiskReviews\CustomerRiskReviewResource;
use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Resources\Orders\Support\OrderListData;
use App\Filament\Resources\Products\ProductResource;
use App\Models\AttentionItem;
use App\Models\CustomerRiskReview;
use App\Services\LowStockAlertService;
use App\Services\ReportService;
use App\Support\BanglaDigits;
use App\Support\ModuleGuard;
use Closure;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\Layout\Split;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * "What is waiting for me" on the home page: one row for each kind of waiting
 * work, with how many, opening the list that holds exactly those. A row shows
 * only to someone who may open that list, and only while something waits.
 */
class HomeTodo extends TableWidget
{
    use GuardsWidgetRendering;

    protected static bool $isDiscovered = false;

    protected static bool $isLazy = false;

    /** @var int|string|array<string, int|string> */
    protected int|string|array $columnSpan = ['default' => 'full', 'lg' => 1];

    public function table(Table $table): Table
    {
        return $table
            ->heading(__('Today’s work'))
            ->records(fn (): array => self::rows())
            ->columns([
                Split::make([
                    TextColumn::make('count')->badge()->color('warning')->grow(false),
                    TextColumn::make('label')->wrap(),
                ]),
            ])
            ->recordUrl(fn (array $record): string => $record['url'])
            ->paginated(false)
            ->emptyStateIcon(Heroicon::OutlinedCheckCircle)
            ->emptyStateHeading(__('Nothing is waiting'));
    }

    /** @return array<string, array{count: string, label: string, url: string}> */
    public static function rows(): array
    {
        $rows = [];

        foreach (self::checks() as $key => [$label, $count, $url]) {
            // One check that fails leaves the others on screen.
            $waiting = (int) ModuleGuard::run('home.todo.'.$key, $count, 0);

            if ($waiting > 0) {
                $rows[$key] = ['count' => BanglaDigits::numberFormat($waiting), 'label' => $label, 'url' => $url()];
            }
        }

        return $rows;
    }

    /** @return array<string, array{0: string, 1: Closure(): int, 2: Closure(): string}> */
    private static function checks(): array
    {
        return [
            'web_orders' => [
                __('Website orders to confirm'),
                fn (): int => OrderResource::canViewAny() ? app(ReportService::class)->storefrontPendingCount() : 0,
                fn (): string => OrderResource::getUrl('index', ['filters' => ['website_pending' => ['isActive' => true]]]),
            ],
            'courier' => [
                __('Orders to book with a courier'),
                fn (): int => OrderResource::canViewAny() ? OrderListData::notBookedCount() : 0,
                fn (): string => OrderResource::getUrl('index', ['filters' => ['not_booked' => ['isActive' => true]]]),
            ],
            'low_stock' => [
                __('Products low on stock'),
                fn (): int => ProductResource::canViewAny() ? app(LowStockAlertService::class)->count() : 0,
                fn (): string => ProductResource::getUrl('index', ['filters' => ['low_stock' => ['isActive' => true]]]),
            ],
            'risk_reviews' => [
                __('Risk reviews waiting'),
                fn (): int => CustomerRiskReviewResource::canViewAny() ? CustomerRiskReview::query()->where('status', CustomerRiskReview::STATUS_PENDING)->count() : 0,
                fn (): string => CustomerRiskReviewResource::getUrl('index', ['filters' => ['status' => ['value' => CustomerRiskReview::STATUS_PENDING]]]),
            ],
            'attention' => [
                __('Chats and leads waiting for a person'),
                fn (): int => NeedsAttention::canAccess() ? AttentionItem::query()->open()->count() : 0,
                fn (): string => NeedsAttention::getUrl(),
            ],
        ];
    }
}
