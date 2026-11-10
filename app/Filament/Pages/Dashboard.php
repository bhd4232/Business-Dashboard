<?php

namespace App\Filament\Pages;

use App\Filament\Resources\SupplierImports\SupplierImportResource;
use Filament\Actions\Action;
use Filament\Pages\Dashboard as BaseDashboard;

/**
 * The admin home page. The only addition is the purchase-import extension
 * download, available to staff who can open purchases.
 */
class Dashboard extends BaseDashboard
{
    protected function getHeaderActions(): array
    {
        return [
            Action::make('downloadPurchaseExtension')
                ->label(__('Download extension'))
                ->icon('heroicon-o-arrow-down-tray')
                ->color('gray')
                ->visible(fn (): bool => SupplierImportResource::canViewAny())
                ->url(route('admin.supplier-import.extension'))
                ->openUrlInNewTab(false),
        ];
    }
}
