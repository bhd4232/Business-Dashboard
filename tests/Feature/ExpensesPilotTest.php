<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpensesPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    private Account $account;

    private ExpenseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Expense Pilot Co', 'slug' => 'expense-pilot-co', 'invoice_prefix' => 'EPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);

        $this->account = Account::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Cash', 'type' => 'cash',
            'opening_balance' => 100000, 'current_balance' => 100000, 'is_active' => true,
        ]);
        $this->category = ExpenseCategory::createWithUniqueSlug('Office supplies', 'Office expenses');
    }

    private function expense(float $amount, string $reference): Expense
    {
        return Expense::query()->create([
            'company_id' => $this->company->getKey(),
            'expense_category_id' => $this->category->getKey(),
            'account_id' => $this->account->getKey(),
            'amount' => $amount,
            'expense_date' => now()->toDateString(),
            'reference' => $reference,
            'note' => 'Pilot expense',
        ]);
    }

    public function test_expenses_list_has_compact_rows_phone_cards_and_category_summary(): void
    {
        $first = $this->expense(850, 'Chairs');
        $second = $this->expense(1250, 'Fuel');

        $this->get('/admin/finance/expenses')
            ->assertOk()
            ->assertSee($first->expense_number)
            ->assertSee($second->expense_number)
            ->assertSee('Office supplies')
            ->assertSee('Cash')
            ->assertSee('zz-list-page')
            ->assertSee('zz-expense-card', false)
            ->assertSee('Paid');
    }

    public function test_expense_view_and_edit_pages_use_the_shared_cards(): void
    {
        $expense = $this->expense(850, 'Chairs');

        $this->get('/admin/finance/expenses/'.$expense->getKey())
            ->assertOk()
            ->assertSee($expense->expense_number)
            ->assertSee('Expense details')
            ->assertSee('Paid from account')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);

        $this->get('/admin/finance/expenses/'.$expense->getKey().'/edit')
            ->assertOk()
            ->assertSee('Expense')
            ->assertSee('For a supplier account')
            ->assertSee('zz-pv zz-pf-card', false)
            ->assertSee('Save changes');
    }

    public function test_expense_trash_uses_the_shared_list_and_restore_action(): void
    {
        $expense = $this->expense(850, 'Chairs');
        $expense->delete();

        $this->get('/admin/finance/expenses/trash')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-expense-card', false)
            ->assertSee($expense->expense_number)
            ->assertSee('Restore');
    }
}
