<?php

namespace Tests\Feature;

use App\Models\Account;
use App\Models\Company;
use App\Models\ExpenseCategory;
use App\Models\ExpenseScan;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseScansPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Smart Scan Pilot Co', 'slug' => 'smart-scan-pilot-co', 'invoice_prefix' => 'SSP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function scan(): ExpenseScan
    {
        $account = Account::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Cash',
            'type' => 'cash',
            'opening_balance' => 5000,
        ]);
        $category = ExpenseCategory::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Food',
            'slug' => 'pilot-food',
            'is_active' => true,
        ]);
        $scan = ExpenseScan::query()->create([
            'company_id' => $this->company->getKey(),
            'user_id' => $this->user->getKey(),
            'image_paths' => [],
            'source_text' => "20/09/2026\nLunch 300",
            'status' => ExpenseScan::STATUS_READY,
        ]);
        $scan->items()->create([
            'company_id' => $this->company->getKey(),
            'expense_date' => '2026-09-20',
            'description' => 'Lunch',
            'amount' => 300,
            'expense_category_id' => $category->getKey(),
            'account_id' => $account->getKey(),
        ]);

        return $scan;
    }

    public function test_smart_scans_list_uses_compact_rows_and_phone_cards(): void
    {
        $scan = $this->scan();

        $this->get('/admin/finance/expense-scans')
            ->assertOk()
            ->assertSee('Scan #'.$scan->getKey())
            ->assertSee('Ready for review')
            ->assertSee('zz-list-page')
            ->assertSee('zz-scan-card', false);
    }

    public function test_smart_scan_view_create_and_review_use_the_shared_cards(): void
    {
        $scan = $this->scan();

        $this->get('/admin/finance/expense-scans/'.$scan->getKey())
            ->assertOk()
            ->assertSee('Smart scan')
            ->assertSee('Expense lines')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);

        $this->get('/admin/finance/expense-scans/create')
            ->assertOk()
            ->assertSee('Your expenses')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/finance/expense-scans/'.$scan->getKey().'/review')
            ->assertOk()
            ->assertSee('Review scanned expenses')
            ->assertSee('Publish')
            ->assertSee('zz-pv zz-pf-card', false);
    }
}
