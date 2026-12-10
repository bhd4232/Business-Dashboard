<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpenseCategoriesPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Expense Category Pilot Co', 'slug' => 'expense-category-pilot-co', 'invoice_prefix' => 'ECP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function category(array $attributes = []): ExpenseCategory
    {
        return ExpenseCategory::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Rent',
            'slug' => 'pilot-rent',
            'description' => 'Monthly pilot rent.',
            'is_active' => true,
            ...$attributes,
        ]);
    }

    public function test_expense_categories_list_uses_compact_rows_and_phone_cards(): void
    {
        $category = $this->category();

        $this->get('/admin/finance/expense-categories')
            ->assertOk()
            ->assertSee($category->name)
            ->assertSee('zz-list-page')
            ->assertSee('zz-expense-category-card', false);
    }

    public function test_expense_category_create_edit_and_view_use_the_shared_cards(): void
    {
        $category = $this->category();

        $this->get('/admin/finance/expense-categories/create')
            ->assertOk()
            ->assertSee('Category')
            ->assertSee('Description')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/finance/expense-categories/'.$category->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/finance/expense-categories/'.$category->getKey())
            ->assertOk()
            ->assertSee('View '.$category->name)
            ->assertSee('Unique reference')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);
    }

    public function test_expense_category_trash_uses_the_shared_list_and_phone_card(): void
    {
        $category = $this->category();
        $category->delete();

        $this->get('/admin/finance/expense-categories/trash')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-expense-category-card', false)
            ->assertSee('Restore');
    }
}
