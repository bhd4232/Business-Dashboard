<?php

namespace App\Filament\Resources\Resellers\Support;

use App\Models\Customer;
use App\Models\ResellerCommission;
use App\Models\ResellerPayoutRequest;
use App\Services\ResellerSalesReportService;
use App\Support\BanglaDigits;
use App\Support\ModuleGuard;
use App\Support\MoneyFormatter;

/**
 * The four approved Resellers list facts: active shops, withdrawal requests,
 * payable commission and this month's reseller sales. Every figure is
 * company-scoped through the model scopes.
 */
class ResellerListData
{
    /**
     * @return array<int, array{label: string, value: string, note: string, tone: string}>
     */
    public static function cards(): array
    {
        return ModuleGuard::run('admin.resellers.kpi', function (): array {
            $active = Customer::query()
                ->where('reseller_status', 'approved')
                ->where('is_active', true)
                ->count();

            $withdrawals = ResellerPayoutRequest::query()
                ->where('status', ResellerPayoutRequest::STATUS_REQUESTED)
                ->count();

            $commission = (float) ResellerCommission::query()
                ->where('status', ResellerCommission::STATUS_PAYABLE)
                ->sum('amount');

            $report = app(ResellerSalesReportService::class);
            $sales = (float) $report->totals(
                $report->rows(now()->startOfMonth(), now()->endOfMonth())
            )['sales'];

            return [
                ['label' => __('Active resellers'), 'value' => BanglaDigits::numberFormat($active), 'note' => __('Approved and active'), 'tone' => $active > 0 ? 'ok' : 'plain'],
                ['label' => __('Pending withdrawals'), 'value' => BanglaDigits::numberFormat($withdrawals), 'note' => __('Awaiting review'), 'tone' => $withdrawals > 0 ? 'warn' : 'plain'],
                ['label' => __('Commission due'), 'value' => MoneyFormatter::screenCurrency($commission, 'BDT'), 'note' => __('Payable balance'), 'tone' => $commission > 0 ? 'warn' : 'plain'],
                ['label' => __('Reseller sales this month'), 'value' => MoneyFormatter::screenCurrency($sales, 'BDT'), 'note' => __('This month'), 'tone' => 'plain'],
            ];
        }, []);
    }
}
