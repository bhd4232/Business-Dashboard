<?php

namespace App\Filament\Pages;

use App\Filament\Widgets\BackupHealthWidget;
use App\Filament\Widgets\BusinessOverview;
use App\Filament\Widgets\CourierHealthWidget;
use App\Filament\Widgets\CustomerDueNotifications;
use App\Filament\Widgets\CustomerRiskAlerts;
use App\Filament\Widgets\CustomerRiskOverview;
use App\Filament\Widgets\LowStockProducts;
use App\Filament\Widgets\SalesPurchaseTrend;
use App\Filament\Widgets\TopBusinessPerformers;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Support\Facades\Auth;

/**
 * The admin home page. The purchase-import extension is downloaded from the
 * pairing popup on Supplier imports, not from every page header.
 *
 * The widgets keep their definitions and permissions; the page only groups
 * them under a desk band so the day reads as money, trend, performers,
 * customer health and the checks that need a person.
 */
class Dashboard extends BaseDashboard
{
    /**
     * @return array<string>
     */
    public function getPageClasses(): array
    {
        return [...parent::getPageClasses(), 'zz-desk-page'];
    }

    public function content(Schema $schema): Schema
    {
        $user = Auth::user();
        $canSales = $user?->hasPermission('sales.view') ?? false;
        $canPurchasing = $user?->hasPermission('purchasing.view') ?? false;
        $canAccounts = $user?->hasPermission('accounts.view') ?? false;
        $canBackups = $user?->canManageBackups() ?? false;

        $moneyNote = $canPurchasing && $canAccounts
            ? __('Confirmed sales and purchases today, with payments, dues and balances.')
            : __('Today\'s confirmed trade, payments, dues and stock alerts.');

        $performerNote = match (true) {
            $canSales && $canPurchasing => __('The products, customers and suppliers carrying the business.'),
            $canSales => __('The products and customers carrying the business.'),
            default => __('The suppliers carrying the business.'),
        };

        $operationsNote = $canBackups
            ? __('Courier movement and the backup checks that keep the data safe.')
            : __('Courier movement that keeps deliveries on track.');

        return $schema->components([
            View::make('filament.pages.dashboard-desk')->columnSpanFull(),
            ...$this->group(__('Money today'), $moneyNote, [
                BusinessOverview::class,
            ]),
            ...$this->group(__('The last six months'), __('Sales and purchases month by month.'), [
                SalesPurchaseTrend::class,
            ], fullWidth: true),
            ...$this->group(__('Top performers'), $performerNote, [
                TopBusinessPerformers::class,
            ]),
            ...$this->group(__('Customer health'), __('Risk levels, blacklist matches and reviews waiting for a decision.'), [
                CustomerRiskOverview::class,
            ]),
            ...$this->group(__('Needs attention'), __('Low stock, customer dues and the risk alerts raised today.'), [
                LowStockProducts::class,
                CustomerDueNotifications::class,
                CustomerRiskAlerts::class,
            ]),
            ...$this->group(__('Operations'), $operationsNote, [
                CourierHealthWidget::class,
                BackupHealthWidget::class,
            ]),
        ]);
    }

    /**
     * @param  array<class-string>  $widgets
     * @return array<int, mixed>
     */
    protected function group(string $title, string $note, array $widgets, bool $fullWidth = false): array
    {
        $components = $this->getWidgetsSchemaComponents($widgets);

        if ($components === []) {
            return [];
        }

        return [
            View::make('filament.pages.dashboard-group')
                ->viewData(['title' => $title, 'note' => $note])
                ->columnSpanFull(),
            Grid::make($fullWidth ? 1 : $this->getColumns())
                ->schema($components),
        ];
    }
}
