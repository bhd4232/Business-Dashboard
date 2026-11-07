<?php

namespace Tests\Feature;

use App\Filament\Resources\Accounts\AccountResource;
use App\Filament\Resources\Accounts\Pages\ListAccounts;
use App\Filament\Resources\Accounts\Pages\TrashedAccounts;
use App\Filament\Resources\CustomerPayments\Pages\ListCustomerPayments;
use App\Filament\Resources\CustomerPayments\Pages\TrashedCustomerPayments;
use App\Filament\Resources\ExpenseCategories\Pages\ListExpenseCategories;
use App\Filament\Resources\ExpenseCategories\Pages\TrashedExpenseCategories;
use App\Filament\Resources\InvestmentProjects\Pages\ListInvestmentProjects;
use App\Filament\Resources\SupplierPayments\Pages\ListSupplierPayments;
use App\Filament\Resources\SupplierPayments\Pages\TrashedSupplierPayments;
use App\Models\Account;
use App\Models\Customer;
use App\Models\CustomerPayment;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\FundSource;
use App\Models\Investment;
use App\Models\InvestmentProject;
use App\Models\ProjectCostItem;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use App\Services\LinkedRecordsGuard;
use App\Services\VoucherService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner rule 2026-11-06, phase T6a of docs/delete-and-trash-plan.md: a record
 * that other modules or the money books rely on (an account with transactions,
 * a category used by an expense, a payment booked by a voucher) is never
 * deleted, a warning names what it is linked to. What nothing relies on goes to
 * Trash. A payment goes to Trash with its money movement reversed.
 */
class FinanceTrashTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $company = $this->admin->defaultCompany();
        app(CompanyContext::class)->set($company);
        $this->session(['current_company_id' => $company->getKey()]);
    }

    public function test_an_account_with_transactions_is_not_deleted_and_the_warning_names_them(): void
    {
        $account = Account::query()->create(['name' => 'Cash', 'opening_balance' => 0]);
        $category = ExpenseCategory::query()->create(['name' => 'Rent', 'slug' => 'rent']);
        Account::query()->whereKey($account->id)->update(['opening_balance' => 300]);
        Expense::query()->create(['expense_category_id' => $category->id, 'account_id' => $account->id, 'amount' => 50, 'expense_date' => now()]);
        $account->refresh();

        Livewire::actingAs($this->admin)
            ->test(ListAccounts::class)
            ->callTableBulkAction('delete', [$account], data: ['confirmation' => 'DELETE'])
            ->assertNotified(__('Not deleted'));

        $this->assertNotSoftDeleted($account);

        $why = app(LinkedRecordsGuard::class)->refusal($account);
        $this->assertStringContainsString('Expenses (1)', $why);
        $this->assertStringContainsString('Transaction Ledgers (1)', $why);
    }

    public function test_an_account_with_only_an_opening_balance_can_be_deleted(): void
    {
        // Owner answer 2026-11-07: an opening balance is not a transaction.
        $account = Account::query()->create(['name' => 'Bank', 'opening_balance' => 1000]);

        Livewire::actingAs($this->admin)
            ->test(ListAccounts::class)
            ->callTableBulkAction('delete', [$account], data: ['confirmation' => 'DELETE'])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSoftDeleted($account);
    }

    public function test_an_account_nothing_relies_on_goes_to_trash_and_comes_back(): void
    {
        $account = Account::query()->create(['name' => 'Spare', 'opening_balance' => 0]);

        Livewire::actingAs($this->admin)
            ->test(ListAccounts::class)
            ->callTableBulkAction('delete', [$account], data: ['confirmation' => 'DELETE'])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSoftDeleted($account);

        Livewire::actingAs($this->admin)
            ->test(TrashedAccounts::class)
            ->assertCanSeeTableRecords([$account])
            ->callTableAction('restore', $account)
            ->assertHasNoTableActionErrors();

        $this->assertNotSoftDeleted($account);
    }

    public function test_a_mixed_selection_moves_the_free_ones_and_refuses_the_linked_ones(): void
    {
        $free = Account::query()->create(['name' => 'Free', 'opening_balance' => 0]);
        $held = Account::query()->create(['name' => 'Held', 'opening_balance' => 0]);
        $category = ExpenseCategory::query()->create(['name' => 'Rent', 'slug' => 'rent']);
        Account::query()->whereKey($held->id)->update(['opening_balance' => 500]);
        Expense::query()->create(['expense_category_id' => $category->id, 'account_id' => $held->id, 'amount' => 50, 'expense_date' => now()]);

        Livewire::actingAs($this->admin)
            ->test(ListAccounts::class)
            ->callTableBulkAction('delete', [$free, $held], data: ['confirmation' => 'DELETE']);

        $this->assertSoftDeleted($free);
        $this->assertNotSoftDeleted($held);
    }

    public function test_a_category_used_by_an_expense_stays_and_an_unused_one_goes_to_trash(): void
    {
        $used = ExpenseCategory::query()->create(['name' => 'Rent', 'slug' => 'rent']);
        $unused = ExpenseCategory::query()->create(['name' => 'Old', 'slug' => 'old']);
        $account = Account::query()->create(['name' => 'Cash', 'opening_balance' => 300]);
        Expense::query()->create(['expense_category_id' => $used->id, 'account_id' => $account->id, 'amount' => 50, 'expense_date' => now()]);

        Livewire::actingAs($this->admin)
            ->test(ListExpenseCategories::class)
            ->callTableBulkAction('delete', [$used, $unused], data: ['confirmation' => 'DELETE'])
            ->assertNotified(__('Not deleted'));

        $this->assertNotSoftDeleted($used);
        $this->assertSoftDeleted($unused);

        // A category in Trash keeps its slug: a new one with the same name gets the next free slug.
        $this->assertSame('old-2', ExpenseCategory::createWithUniqueSlug('Old')->slug);

        Livewire::actingAs($this->admin)
            ->test(TrashedExpenseCategories::class)
            ->assertCanSeeTableRecords([$unused])
            ->callTableAction('restore', $unused);

        $this->assertNotSoftDeleted($unused);
    }

    public function test_a_trashed_expense_still_holds_its_category_and_account(): void
    {
        $category = ExpenseCategory::query()->create(['name' => 'Rent', 'slug' => 'rent']);
        $account = Account::query()->create(['name' => 'Cash', 'opening_balance' => 300]);
        $expense = Expense::query()->create(['expense_category_id' => $category->id, 'account_id' => $account->id, 'amount' => 50, 'expense_date' => now()]);
        $expense->delete();

        $guard = app(LinkedRecordsGuard::class);

        $this->assertNotNull($guard->refusal($category->refresh()));
        $this->assertStringContainsString('Expenses (1)', (string) $guard->refusal($account->refresh()));
    }

    public function test_a_customer_payment_in_trash_is_taken_off_the_account_and_comes_back_on_restore(): void
    {
        $account = Account::query()->create(['name' => 'Cash', 'opening_balance' => 100]);
        $customer = Customer::query()->create(['name' => 'Karim', 'phone' => '01711111111', 'opening_balance' => 200]);
        $payment = CustomerPayment::query()->create(['customer_id' => $customer->id, 'account_id' => $account->id, 'amount' => 80, 'payment_date' => now()]);

        $this->assertSame('180.00', $account->refresh()->current_balance);
        $this->assertSame('120.00', $customer->refresh()->current_balance);

        // Without the test option a payment stays: it is a transaction.
        Livewire::actingAs($this->admin)
            ->test(ListCustomerPayments::class)
            ->callTableBulkAction('delete', [$payment], data: ['confirmation' => 'DELETE'])
            ->assertNotified(__('Not deleted'));
        $this->assertNotSoftDeleted($payment);

        // A test payment waits for its customer to be deleted first.
        Livewire::actingAs($this->admin)
            ->test(ListCustomerPayments::class)
            ->callTableBulkAction('delete', [$payment], data: ['confirmation' => 'DELETE', 'test_payment' => true])
            ->assertNotified(__('Not deleted'));
        $this->assertNotSoftDeleted($payment);

        $customer->delete();

        Livewire::actingAs($this->admin)
            ->test(ListCustomerPayments::class)
            ->callTableBulkAction('delete', [$payment], data: ['confirmation' => 'DELETE', 'test_payment' => true])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSoftDeleted($payment);
        $this->assertSame('100.00', $account->refresh()->current_balance);

        Livewire::actingAs($this->admin)
            ->test(TrashedCustomerPayments::class)
            ->assertCanSeeTableRecords([$payment])
            ->callTableAction('restore', $payment)
            ->assertHasNoTableActionErrors();

        $this->assertNotSoftDeleted($payment);
        $this->assertSame('180.00', $account->refresh()->current_balance);
    }

    public function test_a_supplier_payment_in_trash_is_taken_off_the_account_and_comes_back_on_restore(): void
    {
        $account = Account::query()->create(['name' => 'Cash', 'opening_balance' => 500]);
        $supplier = Supplier::query()->create(['name' => 'Supplier', 'opening_balance' => 300]);
        $payment = SupplierPayment::query()->create(['supplier_id' => $supplier->id, 'account_id' => $account->id, 'amount' => 120, 'payment_date' => now()]);

        $this->assertSame('380.00', $account->refresh()->current_balance);
        $this->assertSame('180.00', $supplier->refresh()->current_balance);

        Livewire::actingAs($this->admin)
            ->test(ListSupplierPayments::class)
            ->callTableBulkAction('delete', [$payment], data: ['confirmation' => 'DELETE'])
            ->assertNotified(__('Not deleted'));
        $this->assertNotSoftDeleted($payment);

        // A test payment waits for the supplier's purchases and the supplier to be deleted first.
        Livewire::actingAs($this->admin)
            ->test(ListSupplierPayments::class)
            ->callTableBulkAction('delete', [$payment], data: ['confirmation' => 'DELETE', 'test_payment' => true])
            ->assertNotified(__('Not deleted'));
        $this->assertNotSoftDeleted($payment);

        $supplier->delete();

        Livewire::actingAs($this->admin)
            ->test(ListSupplierPayments::class)
            ->callTableBulkAction('delete', [$payment], data: ['confirmation' => 'DELETE', 'test_payment' => true])
            ->assertHasNoTableBulkActionErrors();

        $this->assertSoftDeleted($payment);
        $this->assertSame('500.00', $account->refresh()->current_balance);

        Livewire::actingAs($this->admin)
            ->test(TrashedSupplierPayments::class)
            ->callTableAction('restore', $payment)
            ->assertHasNoTableActionErrors();

        $this->assertNotSoftDeleted($payment);
        $this->assertSame('380.00', $account->refresh()->current_balance);
    }

    public function test_a_payment_cannot_be_restored_when_the_account_no_longer_has_the_money(): void
    {
        $account = Account::query()->create(['name' => 'Cash', 'opening_balance' => 130]);
        $supplier = Supplier::query()->create(['name' => 'Supplier', 'opening_balance' => 300]);
        $payment = SupplierPayment::query()->create(['supplier_id' => $supplier->id, 'account_id' => $account->id, 'amount' => 120, 'payment_date' => now()]);
        $payment->delete();

        // The money was spent elsewhere in the meantime.
        $category = ExpenseCategory::query()->create(['name' => 'Rent', 'slug' => 'rent']);
        Expense::query()->create(['expense_category_id' => $category->id, 'account_id' => $account->id, 'amount' => 100, 'expense_date' => now()]);

        Livewire::actingAs($this->admin)
            ->test(TrashedSupplierPayments::class)
            ->callTableAction('restore', $payment);

        $this->assertSoftDeleted($payment);
    }

    public function test_a_payment_booked_by_a_voucher_is_not_deleted(): void
    {
        $account = Account::query()->create(['name' => 'Cash', 'opening_balance' => 500]);
        $supplier = Supplier::query()->create(['name' => 'Supplier', 'opening_balance' => 300]);
        $payment = SupplierPayment::query()->create(['supplier_id' => $supplier->id, 'account_id' => $account->id, 'amount' => 120, 'payment_date' => now()]);

        $this->actingAs($this->admin);
        $voucher = app(VoucherService::class)->submit([
            'company_id' => $this->admin->defaultCompany()->id,
            'type' => Voucher::TYPE_DEBIT,
            'transaction_type' => 'other',
            'amount' => 10,
            'account_id' => $account->id,
            'payment_method' => 'bank',
            'confirmation_source' => 'manual',
            'purpose' => 'Test',
        ], $this->admin);
        $voucher->forceFill(['resulting_model_type' => SupplierPayment::class, 'resulting_model_id' => $payment->id])->saveQuietly();

        Livewire::actingAs($this->admin)
            ->test(ListSupplierPayments::class)
            ->callTableBulkAction('delete', [$payment], data: ['confirmation' => 'DELETE', 'test_payment' => true])
            ->assertNotified(__('Not deleted'));

        $this->assertNotSoftDeleted($payment);
        $this->assertSame('380.00', $account->refresh()->current_balance);
        $this->assertStringContainsString('Vouchers', (string) app(LinkedRecordsGuard::class)->refusal($payment));
    }

    private function project(string $code): InvestmentProject
    {
        $account = Account::query()->create(['name' => 'Bank '.$code, 'type' => 'bank', 'opening_balance' => 100000]);
        $fundSource = FundSource::query()->create(['name' => 'Main '.$code, 'type' => 'owner_investment', 'account_id' => $account->id]);

        return InvestmentProject::query()->create([
            'company_id' => $this->admin->defaultCompany()->id,
            'project_code' => $code,
            'name' => 'Project '.$code,
            'duration_type' => 'custom_days',
            'trade_cycle_days' => 60,
            'start_date' => now()->toDateString(),
            'investor_share_percent' => 40,
            'channel_partner_share_percent' => 10,
            'company_share_percent' => 50,
            'payout_fund_source_id' => $fundSource->id,
            'status' => 'running',
        ]);
    }

    public function test_an_investment_project_with_costs_is_not_deleted_and_an_empty_one_is(): void
    {
        $used = $this->project('P-USED');
        $empty = $this->project('P-EMPTY');
        ProjectCostItem::query()->create(['project_id' => $used->id, 'category' => 'local_expense', 'label' => 'Delivery', 'amount' => 7500]);

        Livewire::actingAs($this->admin)
            ->test(ListInvestmentProjects::class)
            ->callTableBulkAction('delete', [$used, $empty], data: ['confirmation' => 'DELETE'])
            ->assertNotified(__('Not deleted'));

        $this->assertModelExists($used);
        $this->assertSoftDeleted($empty);
        $this->assertStringContainsString('Project Cost Items (1)', (string) app(LinkedRecordsGuard::class)->refusal($used));
    }

    public function test_an_investment_booked_by_a_voucher_or_in_a_settled_project_is_linked(): void
    {
        $guard = app(LinkedRecordsGuard::class);

        $this->assertSame([], $guard->links(new Investment(['project_id' => 999999])));
        $this->assertArrayHasKey('Vouchers', $guard->links(new Investment(['project_id' => 999999, 'voucher_id' => 5])));
    }

    public function test_only_someone_who_may_delete_can_open_these_trash_pages(): void
    {
        $staff = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);

        $this->actingAs($staff);
        $this->assertFalse(TrashedAccounts::canAccess());
        $this->assertFalse(TrashedCustomerPayments::canAccess());
        $this->assertFalse(AccountResource::canRestoreAny());

        $this->actingAs($this->admin);
        $this->assertTrue(TrashedAccounts::canAccess());
        $this->assertTrue(TrashedSupplierPayments::canAccess());
    }

    public function test_every_foreign_key_to_a_guarded_table_is_listed_in_the_guard(): void
    {
        foreach ([Account::class, ExpenseCategory::class, Investment::class, InvestmentProject::class] as $model) {
            $table = (new $model)->getTable();
            $listed = collect(LinkedRecordsGuard::LINKS[$model])
                ->flatMap(fn (array $columns, string $from): array => array_map(fn (string $column): string => $from.'.'.$column, $columns))
                ->all();

            $found = [];

            foreach (Schema::getTables() as $from) {
                foreach (Schema::getForeignKeys($from['name']) as $foreignKey) {
                    if ($foreignKey['foreign_table'] !== $table) {
                        continue;
                    }

                    foreach ($foreignKey['columns'] as $column) {
                        $found[] = $from['name'].'.'.$column;
                    }
                }
            }

            $found = array_values(array_diff($found, LinkedRecordsGuard::NOT_LINKS[$model] ?? []));

            $this->assertSame([], array_values(array_diff($found, $listed)), "These columns point at {$table} but are missing from LinkedRecordsGuard::LINKS.");
            $this->assertSame([], array_values(array_diff($listed, $found)), "LinkedRecordsGuard::LINKS names a column that no longer points at {$table}.");
        }
    }
}
