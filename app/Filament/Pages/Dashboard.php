<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Orders\OrderResource;
use App\Filament\Widgets\BackupHealthWidget;
use App\Filament\Widgets\HomeSummary;
use App\Filament\Widgets\HomeTodo;
use App\Filament\Widgets\SalesPurchaseTrend;
use App\Services\BackupHealth;
use App\Support\ModuleGuard;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;

/**
 * The admin home page: four figures, the work that is waiting and one chart
 * (owner request 2026-12-26). Every other figure is on the next tab
 * (AllFigures), courier and risk figures are with their own pages, and the
 * backup cards appear here only while a backup needs attention.
 *
 * The purchase-import extension is downloaded from the pairing popup on
 * Supplier imports, not from every page header.
 */
class Dashboard extends BaseDashboard
{
    public function getWidgets(): array
    {
        return array_values(array_filter([
            $this->backupNeedsAttention() ? BackupHealthWidget::class : null,
            HomeSummary::class,
            HomeTodo::class,
            SalesPurchaseTrend::class,
        ]));
    }

    public function getColumns(): int|array
    {
        return ['default' => 1, 'lg' => 3];
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('newOrder')
                ->label(__('New order'))
                ->icon(Heroicon::Plus)
                ->url(fn (): string => OrderResource::getUrl('create'))
                ->visible(fn (): bool => OrderResource::canCreate()),
        ];
    }

    private function backupNeedsAttention(): bool
    {
        return (bool) ModuleGuard::run('home.backup', fn (): bool => BackupHealthWidget::canView()
            && in_array(app(BackupHealth::class)->overall(), [BackupHealth::WARNING, BackupHealth::DANGER], true), false);
    }
}
