<?php

namespace Tests\Feature;

use App\Http\Middleware\SetAdminLocale;
use App\Models\Account;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\TransactionLedger;
use App\Models\User;
use App\Models\Voucher;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** The accounts section on a phone: only what is unusual, and money, dates and system notes in the screen's language. */
class AccountingPhoneTest extends TestCase
{
    use RefreshDatabase;

    private Account $account;

    private ExpenseCategory $category;

    protected function setUp(): void
    {
        parent::setUp();

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $company = $admin->defaultCompany();
        app(CompanyContext::class)->set($company);
        $this->actingAs($admin)->withSession(['current_company_id' => $company->getKey(), SetAdminLocale::SESSION_KEY => 'bn']);

        $this->account = Account::query()->create(['name' => 'Till', 'type' => 'cash', 'opening_balance' => 250000, 'current_balance' => 250000, 'is_active' => true]);
        $this->category = ExpenseCategory::query()->create(['name' => 'Rent', 'slug' => 'shop-rent', 'is_active' => true]);
    }

    public function test_cards_say_only_what_is_unusual_and_read_in_the_screen_language(): void
    {
        $expense = Expense::query()->create(['expense_category_id' => $this->category->getKey(), 'account_id' => $this->account->getKey(), 'amount' => 25000, 'expense_date' => '2026-12-09']);

        $this->get('/admin/finance/accounts')
            ->assertOk()
            ->assertSee('৳ ২,২৫,০০০')
            ->assertDontSee('zz-account-card-status', false);

        $this->get('/admin/finance/expenses')
            ->assertOk()
            ->assertSee('৯ ডিসেম্বর ২০২৬')
            ->assertSee('৳ ২৫,০০০')
            ->assertDontSee('class="zz-expense-card-status"', false);

        $this->get('/admin/finance/expense-categories')
            ->assertOk()
            ->assertDontSee('zz-expense-category-card-status', false)
            ->assertDontSee('স্লাগ: shop-rent');

        $this->get('/admin/finance/transaction-ledgers')
            ->assertOk()
            ->assertSee('খরচ '.$expense->expense_number)
            ->assertDontSee('Expense '.$expense->expense_number);
    }

    public function test_a_voucher_card_is_translated(): void
    {
        Voucher::query()->create([
            'voucher_number' => 'CV-PHONE-1', 'type' => 'credit', 'status' => 'pending', 'transaction_type' => 'inventory_purchase',
            'amount' => 12500, 'currency' => 'BDT', 'account_id' => $this->account->getKey(), 'payment_method' => 'bank', 'submitted_by' => auth()->id(),
        ]);

        $this->get('/admin/finance/vouchers')
            ->assertOk()
            ->assertSee('ক্রেডিট ভাউচার')
            ->assertSee('ইনভেন্টরি ক্রয়')
            ->assertDontSee('>Pending<', false)
            ->assertDontSee('>Credit Voucher<', false);
    }

    public function test_only_the_notes_the_system_writes_are_translated(): void
    {
        app()->setLocale('bn');

        $this->assertSame('কাস্টমার পেমেন্ট CPAY-1', TransactionLedger::noteForScreen('Customer payment CPAY-1'));
        $this->assertSame('ফান্ড ট্রান্সফার FT-1 → Till অ্যাকাউন্টে', TransactionLedger::noteForScreen('Fund transfer FT-1 to account #'.$this->account->getKey()));
        $this->assertSame('Expense for the new shop', TransactionLedger::noteForScreen('Expense for the new shop'));
        $this->assertNull(TransactionLedger::noteForScreen(null));
    }
}
