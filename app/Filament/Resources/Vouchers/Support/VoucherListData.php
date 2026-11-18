<?php

namespace App\Filament\Resources\Vouchers\Support;

use App\Models\Voucher;
use App\Support\ModuleGuard;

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
            $pending = Voucher::query()->where('status', Voucher::STATUS_PENDING)->count();
            $verified = Voucher::query()->where('status', Voucher::STATUS_VERIFIED)->count();
            $paid = Voucher::query()->where('status', Voucher::STATUS_APPROVED)->count();
            $thisMonth = Voucher::query()->where('created_at', '>=', now()->startOfMonth())->count();

            return [
                ['label' => __('Pending'), 'value' => \App\Support\BanglaDigits::numberFormat($pending), 'note' => __('Needs review'), 'tone' => $pending > 0 ? 'warn' : 'plain'],
                ['label' => __('Verified'), 'value' => \App\Support\BanglaDigits::numberFormat($verified), 'note' => __('Ready to approve'), 'tone' => 'ok'],
                ['label' => __('Paid'), 'value' => \App\Support\BanglaDigits::numberFormat($paid), 'note' => __('Approved vouchers'), 'tone' => 'ok'],
                ['label' => __('This month'), 'value' => \App\Support\BanglaDigits::numberFormat($thisMonth), 'note' => __('Created this month'), 'tone' => 'plain'],
            ];
        }, []);
    }
}
