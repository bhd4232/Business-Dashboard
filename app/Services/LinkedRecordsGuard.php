<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\ExpenseCategory;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\Order;
use App\Models\Purchase;
use App\Models\SupplierPayment;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * A record that other modules or the money books rely on is never deleted
 * (owner decision 2026-11-06, docs/delete-and-trash-plan.md T6): a warning
 * names what it is linked to, and the record stays. Deleting it would leave
 * the accounts and the reports wrong.
 *
 * LINKS maps a model to the tables (and the columns in them) that point at it.
 * Rows in Trash count too: a trashed expense that is restored later still needs
 * its category and account. `LinkedRecordsGuardTest` fails when a foreign key
 * to one of these tables is missing from LINKS, so a new link cannot be forgotten.
 *
 * The check runs where a user deletes (the Filament delete actions), not in a
 * model event: company deletion and test-data clean-up legitimately remove the
 * whole set in order.
 */
class LinkedRecordsGuard
{
    /** @var array<class-string<Model>, array<string, list<string>>> */
    public const LINKS = [
        Account::class => [
            'customer_payments' => ['account_id'],
            'delivery_challans' => ['payment_account_id'],
            'expense_scan_items' => ['account_id'],
            'expense_scans' => ['default_account_id'],
            'expenses' => ['account_id'],
            'fund_sources' => ['account_id'],
            'fund_transfers' => ['from_account_id', 'to_account_id'],
            'order_payments' => ['account_id'],
            'supplier_payments' => ['account_id'],
            'transaction_ledgers' => ['account_id'],
            'vouchers' => ['account_id'],
        ],
        ExpenseCategory::class => [
            'expense_scan_items' => ['expense_category_id'],
            'expenses' => ['expense_category_id'],
            'vouchers' => ['expense_category_id'],
        ],
        // A payment is linked through the voucher that booked it (a pointer, not a foreign key).
        CustomerPayment::class => [],
        SupplierPayment::class => [],
        // An investment is linked through its receiving voucher and its project's settlement (see `links()`).
        Investment::class => [
            'capital_returns' => ['investment_id'],
            'investor_cycle_elections' => ['reinvestment_id'],
        ],
        // A project is empty (no money, costs, settlement, report, update or request) or it stays.
        InvestmentProject::class => [
            'investment_project_purchases' => ['project_id'],
            'investment_withdrawal_notices' => ['project_id'],
            'investments' => ['project_id'],
            'investor_cycle_elections' => ['next_project_id'],
            'investor_drafts' => ['project_id'],
            'investor_requests' => ['project_id'],
            'profit_proposals' => ['project_id'],
            'project_cost_items' => ['project_id'],
            'project_milestones' => ['project_id'],
            'project_profit_reports' => ['project_id'],
            'project_reports' => ['project_id'],
            'project_settlements' => ['project_id'],
            'project_updates' => ['project_id'],
            'support_threads' => ['project_id'],
        ],
    ];

    /**
     * Foreign keys to a guarded table that are the record's own papers, not links to other modules
     * (the test that compares LINKS with the real foreign keys skips them). An invite only names the
     * project a person is invited to (owner 2026-12-17): no money hangs on it, so it never stops a
     * project going to Trash, and deleting the project for good empties it (null on delete).
     *
     * @var array<class-string<Model>, list<string>>
     */
    public const NOT_LINKS = [
        Investment::class => ['investment_witnesses.investment_id', 'investor_security_instruments.investment_id'],
        InvestmentProject::class => ['investor_invites.project_id'],
    ];

    /**
     * What this record is linked to: label => number of rows.
     *
     * @return array<string, int>
     */
    public function links(Model $record): array
    {
        $found = [];

        foreach (self::LINKS[$record::class] ?? [] as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }

            $count = 0;

            foreach ($columns as $column) {
                if (Schema::hasColumn($table, $column)) {
                    $count += $this->count($table, $column, $record->getKey());
                }
            }

            if ($count > 0) {
                $found[Str::headline($table)] = $count;
            }
        }

        if ($record instanceof Investment) {
            if (filled($record->voucher_id)) {
                $found[Str::headline('vouchers')] = 1;
            }

            $settlements = $this->count('project_settlements', 'project_id', $record->project_id);

            if ($settlements > 0) {
                $found[Str::headline('project_settlements')] = $settlements;
            }
        }

        if ($record instanceof CustomerPayment || $record instanceof SupplierPayment) {
            $vouchers = $this->count('vouchers', 'resulting_model_id', $record->getKey(), ['resulting_model_type' => $record::class]);

            if ($vouchers > 0) {
                $found[Str::headline('vouchers')] = $vouchers;
            }
        }

        return $found;
    }

    /**
     * Why this record cannot be deleted, or null when nothing relies on it.
     *
     * @param  bool  $testDelete  the user says it is a record made for testing (only payments take this; see `paymentRefusal()`)
     */
    public function refusal(Model $record, bool $testDelete = false): ?string
    {
        if ($record instanceof CustomerPayment || $record instanceof SupplierPayment) {
            return $this->paymentRefusal($record, $testDelete);
        }

        $links = $this->links($record);

        if ($links === []) {
            return null;
        }

        $names = collect($links)
            ->map(fn (int $count, string $label): string => $label.' ('.$count.')')
            ->take(5)
            ->implode(', ');

        return __('This record is linked to other modules or transactions (:records), so it cannot be deleted. Deleting it would make the accounts and reports wrong.', ['records' => $names]);
    }

    /**
     * A payment is itself a transaction: it is never deleted, except one made for
     * testing (owner decision 2026-11-07), and a test payment goes only after what
     * was created under it (its customer or supplier, their orders, purchases and
     * challans) is deleted first. A payment that a voucher booked never goes.
     */
    private function paymentRefusal(CustomerPayment|SupplierPayment $payment, bool $testDelete): ?string
    {
        $links = $this->links($payment);

        if ($links !== []) {
            $names = collect($links)->map(fn (int $count, string $label): string => $label.' ('.$count.')')->implode(', ');

            return __('This record is linked to other modules or transactions (:records), so it cannot be deleted. Deleting it would make the accounts and reports wrong.', ['records' => $names]);
        }

        if (! $testDelete) {
            return __('A payment is a transaction, so it cannot be deleted. Only a payment made for testing can be: switch on "These are test payments".');
        }

        $left = [];

        if ($payment instanceof SupplierPayment) {
            if ($payment->supplier !== null && ! $payment->supplier->trashed()) {
                $left[] = __('Supplier').' ('.$payment->supplier->name.')';
            }

            $purchases = Purchase::query()->withoutGlobalScopes()->withoutTrashed()->where('supplier_id', $payment->supplier_id)->count();

            if ($purchases > 0) {
                $left[] = __('Purchases').' ('.$purchases.')';
            }
        } else {
            $customer = Customer::withTrashed()->find($payment->customer_id);

            if ($customer !== null && ! $customer->trashed()) {
                $left[] = __('Customer').' ('.$customer->name.')';
            }

            $orders = Order::query()->withoutGlobalScopes()->withoutTrashed()->where('customer_id', $payment->customer_id)->count();

            if ($orders > 0) {
                $left[] = __('Orders').' ('.$orders.')';
            }

            $challans = $this->count('delivery_challans', 'customer_id', $payment->customer_id);

            if ($challans > 0) {
                $left[] = __('Delivery Challans').' ('.$challans.')';
            }
        }

        if ($left === []) {
            return null;
        }

        return __('A test payment can be deleted only after what was made under it is deleted. Still there: :records.', ['records' => implode(', ', $left)]);
    }

    /** @param  array<string, string>  $where */
    private function count(string $table, string $column, mixed $key, array $where = []): int
    {
        if (! Schema::hasTable($table)) {
            return 0;
        }

        try {
            return DB::table($table)->where($column, $key)->where($where)->count();
        } catch (QueryException) {
            // A table that cannot be read is not a reason to block; the foreign key still protects the data.
            return 0;
        }
    }
}
