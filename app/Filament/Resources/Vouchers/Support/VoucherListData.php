<?php

namespace App\Filament\Resources\Vouchers\Support;

use App\Models\Voucher;
use App\Support\ModuleGuard;
use Illuminate\Support\Facades\Auth;

/**
 * The four approved Vouchers list KPIs: pending, verified, paid (approved)
 * and this month. Live company-scoped counts.
 */
class VoucherListData
{
    /**
     * @return array<int, array{label: string, value: string, note: string, tone: string}>
     */
    public static function cards(): array
    {
        return ModuleGuard::run('admin.vouchers.kpi', function (): array {
            $query = static::visibleQuery();
            $pending = (clone $query)->where('status', Voucher::STATUS_PENDING)->count();
            $verified = (clone $query)->where('status', Voucher::STATUS_VERIFIED)->count();
            $paid = (clone $query)->where('status', Voucher::STATUS_APPROVED)->count();
            $thisMonth = (clone $query)->where('created_at', '>=', now()->startOfMonth())->count();

            return [
                ['label' => __('Pending'), 'value' => \App\Support\BanglaDigits::numberFormat($pending), 'note' => __('Needs review'), 'tone' => $pending > 0 ? 'warn' : 'plain'],
                ['label' => __('Verified'), 'value' => \App\Support\BanglaDigits::numberFormat($verified), 'note' => __('Ready to approve'), 'tone' => 'ok'],
                ['label' => __('Paid'), 'value' => \App\Support\BanglaDigits::numberFormat($paid), 'note' => __('Approved vouchers'), 'tone' => 'ok'],
                ['label' => __('This month'), 'value' => \App\Support\BanglaDigits::numberFormat($thisMonth), 'note' => __('Created this month'), 'tone' => 'plain'],
            ];
        }, []);
    }

    /**
     * The same own-vouchers rule as the list table: without "Voucher: View All"
     * a staff member only counts vouchers they submitted, so the cards never
     * show another person's totals beside an empty table.
     */
    public static function visibleQuery(): \Illuminate\Database\Eloquent\Builder
    {
        $query = Voucher::query();

        if (! (Auth::user()?->canViewAllVouchers() ?? false)) {
            $query->where('submitted_by', Auth::id() ?? 0);
        }

        return $query;
    }
}
