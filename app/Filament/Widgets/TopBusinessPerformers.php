<?php

namespace App\Filament\Widgets;

use App\Filament\Concerns\GuardsWidgetRendering;
use App\Services\ReportService;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Auth;

class TopBusinessPerformers extends Widget
{
    use GuardsWidgetRendering;

    protected string $view = 'filament.widgets.top-business-performers';

    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user !== null && ($user->hasPermission('sales.view') || $user->hasPermission('purchasing.view'));
    }

    public function getViewData(): array
    {
        $reports = app(ReportService::class);
        $user = Auth::user();
        $canSales = $user?->hasPermission('sales.view') ?? false;
        $canPurchasing = $user?->hasPermission('purchasing.view') ?? false;

        $description = match (true) {
            $canSales && $canPurchasing => __('Best products, customers, and suppliers by confirmed business activity.'),
            $canSales => __('Best products and customers by confirmed business activity.'),
            default => __('Top suppliers by confirmed purchase activity.'),
        };

        return [
            'products' => $canSales ? $reports->topSellingProducts() : collect(),
            'customers' => $canSales ? $reports->topCustomers() : collect(),
            'suppliers' => $canPurchasing ? $reports->topSuppliers() : collect(),
            'canSeeSalesPerformers' => $canSales,
            'canSeePurchasingPerformers' => $canPurchasing,
            'description' => $description,
        ];
    }
}
