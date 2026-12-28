<?php

namespace App\Filament\Resources\Products\Support;

use App\Filament\Pages\Reports;
use App\Models\Product;
use App\Reports\DatePresets;
use App\Reports\ReportRegistry;
use Filament\Actions\Action;
use Illuminate\Support\Facades\Auth;

/**
 * "Sales report" on a product (list row and view page): opens the Product report of that product for the last
 * 30 days, so there is something to see; the quick date buttons there change the period.
 */
class ProductReportAction
{
    public static function make(): Action
    {
        return Action::make('salesReport')
            ->label(__('Sales report'))
            ->icon('heroicon-o-chart-bar')
            ->color('gray')
            ->visible(fn (): bool => (bool) Auth::user()?->canAccessReports() && (bool) ReportRegistry::find('product')?->canAccess())
            ->url(function (Product $record): string {
                $period = DatePresets::all()['last-30-days'];

                return Reports::getUrl([
                    'report_type' => 'product',
                    'product_id' => $record->getKey(),
                    'date_from' => $period['from'],
                    'date_to' => $period['to'],
                ]);
            });
    }
}
