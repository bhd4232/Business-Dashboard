<?php

namespace App\Filament\Resources\Customers\Support;

use App\Models\Customer;
use App\Models\CustomerRiskProfile;
use App\Support\ModuleGuard;

/**
 * The four Customers KPI cards. Owner-approved metric labels (2026-11-14);
 * the values are live company-scoped counts, never hard-coded.
 */
class CustomerListData
{
    /**
     * @return array<int, array{label: string, value: string, note: string, tone: string}>
     */
    public static function cards(): array
    {
        return ModuleGuard::run('admin.customers.kpi', function (): array {
            $total = Customer::query()->count();
            $active = Customer::query()->where('is_active', true)->count();
            $dueQuery = Customer::query()->where('current_balance', '>', 0);
            $dueCustomers = (clone $dueQuery)->count();
            $dueTotal = (float) (clone $dueQuery)->sum('current_balance');
            $highRisk = Customer::query()
                ->whereHas('riskProfile', fn ($query) => $query->whereIn('risk_level', [
                    CustomerRiskProfile::LEVEL_HIGH,
                    CustomerRiskProfile::LEVEL_BLACKLISTED,
                ]))
                ->count();
            $newThisMonth = Customer::query()
                ->where('created_at', '>=', now()->startOfMonth())
                ->count();

            return [
                [
                    'label' => __('Total customers'),
                    'value' => \App\Support\BanglaDigits::numberFormat($total),
                    'note' => __(':count active', ['count' => \App\Support\BanglaDigits::numberFormat($active)]),
                    'tone' => 'plain',
                ],
                [
                    'label' => __('With due'),
                    'value' => '৳ '.\App\Support\BanglaDigits::numberFormat($dueTotal, 0),
                    'note' => __(':count customers', ['count' => \App\Support\BanglaDigits::numberFormat($dueCustomers)]),
                    'tone' => 'warn',
                ],
                [
                    'label' => __('High risk'),
                    'value' => \App\Support\BanglaDigits::numberFormat($highRisk),
                    'note' => __('Needs review'),
                    'tone' => 'bad',
                ],
                [
                    'label' => __('New this month'),
                    'value' => \App\Support\BanglaDigits::numberFormat($newThisMonth),
                    'note' => __('This month'),
                    'tone' => 'ok',
                ],
            ];
        }, []);
    }
}
