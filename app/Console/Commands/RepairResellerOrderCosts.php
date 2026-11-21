<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Order;
use App\Services\CompanyContext;
use App\Services\ResellerCommissionService;
use App\Services\ResellerOrderAssignmentService;
use Illuminate\Console\Command;

/**
 * Owner request 2026-11-18: a product added to a reseller's order after it was placed kept no store rate, so the
 * reseller's "Your cost" and profit left it out. New lines are priced when they are added; this prices the old ones.
 * It only shows what it would do unless --apply is given.
 */
class RepairResellerOrderCosts extends Command
{
    protected $signature = 'reseller:repair-order-costs
        {--company= : Company id (default: every company)}
        {--apply : Write the costs and book the profit again (without it nothing is changed)}';

    protected $description = 'Give the lines of reseller orders that kept no store rate their cost (and the profit) -- shows the orders first, changes them only with --apply.';

    public function handle(ResellerOrderAssignmentService $assignment, CompanyContext $context): int
    {
        $apply = (bool) $this->option('apply');
        $companies = Company::withoutGlobalScopes()
            ->when($this->option('company'), fn ($query, $id) => $query->whereKey($id))
            ->orderBy('id')
            ->get();

        if ($companies->isEmpty()) {
            $this->error('No company found.');

            return self::FAILURE;
        }

        $rows = [];

        foreach ($companies as $company) {
            $context->set($company);

            $orders = Order::withoutGlobalScopes()
                ->where('company_id', $company->getKey())
                ->whereNotNull('reseller_customer_id')
                ->where('reseller_own_courier', false)
                ->where('reseller_zero_condition', false)
                ->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED])
                ->whereHas('items', fn ($items) => $items->withoutGlobalScopes()->whereNull('reseller_base_price'))
                ->orderBy('id')
                ->get();

            // Read first, then changed: an order stops matching once it is repaired.
            $orders->each(function (Order $order) use ($assignment, $apply, &$rows): void {
                    $before = (float) ($order->resellerCommission()->withoutGlobalScopes()->first()?->amount ?? 0);
                    $lines = $assignment->repairMissingCosts($order, dryRun: ! $apply);

                    if ($lines === 0) {
                        return;
                    }

                    $after = $apply ? (float) ($order->resellerCommission()->withoutGlobalScopes()->first()?->amount ?? 0) : null;
                    $rows[] = [
                        $order->order_number,
                        app(ResellerCommissionService::class)->statusFor($order),
                        $lines,
                        number_format($before, 2),
                        $after === null ? '-' : number_format($after, 2),
                    ];
                });
        }

        $context->set(null);

        if ($rows === []) {
            $this->info('Every reseller order line that has a wholesale rate already has its cost.');

            return self::SUCCESS;
        }

        $this->table(['Order', 'Profit status', 'Lines priced', 'Profit before', 'Profit after'], $rows);
        $this->line($apply
            ? 'Done. Profit of delivered orders is payable again at the new amount.'
            : 'Nothing was changed. Run again with --apply to write these costs and book the profit again.');

        return self::SUCCESS;
    }
}
