<?php

namespace App\Filament\Resources\Resellers\Support;

use App\Models\Customer;
use App\Models\ResellerCommission;
use App\Services\ResellerOwnCourierService;
use App\Services\ResellerSalesReportService;
use App\Support\BanglaDigits;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;

/**
 * Read-only facts for the Resellers view page. The money values use the same
 * ledgers as the reseller portal and the reseller sales report.
 */
class ResellerViewData
{
    /**
     * @return array<string, mixed>
     */
    public static function for(Customer $reseller): array
    {
        $report = app(ResellerSalesReportService::class);
        $row = $report->rows(now()->startOfMonth(), now()->endOfMonth())
            ->firstWhere('id', $reseller->getKey());

        $commissionDue = (float) ResellerCommission::query()
            ->where('customer_id', $reseller->getKey())
            ->where('status', ResellerCommission::STATUS_PAYABLE)
            ->sum('amount');

        $deposit = app(ResellerOwnCourierService::class)->depositBalance($reseller);
        $sales = (float) ($row['sales'] ?? 0);

        return [
            'name' => $reseller->name,
            'business' => $reseller->business_name ?: __('Reseller'),
            'status' => Customer::RESELLER_STATUSES[$reseller->reseller_status] ?? $reseller->reseller_status,
            'statusTone' => match ($reseller->reseller_status) {
                'approved' => 'ok',
                'pending' => 'warn',
                'rejected' => 'bad',
                default => 'plain',
            },
            'level' => $reseller->resellerLevel?->name,
            'phone' => $reseller->phone,
            'email' => $reseller->email,
            'applied' => $reseller->created_at ? LocalTime::date($reseller->created_at) : null,
            'active' => (bool) $reseller->is_active,
            'logo' => $reseller->resellerLogoUrl(),
            'initial' => mb_strtoupper(mb_substr($reseller->name ?: 'R', 0, 1)),
            'slug' => $reseller->reseller_slug,
            'storeUrl' => $reseller->resellerStoreUrl(),
            'customDomain' => $reseller->reseller_custom_domain,
            'note' => $reseller->reseller_note,
            'rejectionReason' => $reseller->reseller_status === 'rejected' ? $reseller->reseller_rejection_reason : null,
            'deposit' => MoneyFormatter::symbol('BDT').' '.BanglaDigits::numberFormat($deposit, 2),
            'commissionDue' => MoneyFormatter::screenCurrency($commissionDue, 'BDT'),
            'salesMonth' => MoneyFormatter::screenCurrency($sales, 'BDT'),
            'orders' => (int) $reseller->resellerOrders()->count(),
            'commissionTone' => $commissionDue > 0 ? 'is-due' : '',
        ];
    }
}
