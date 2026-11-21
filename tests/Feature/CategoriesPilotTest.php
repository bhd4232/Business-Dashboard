<?php

namespace Tests\Feature;

use App\Filament\Resources\Categories\CategoryResource;
use App\Models\Category;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CategoriesPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Category Pilot Co', 'slug' => 'category-pilot-co', 'invoice_prefix' => 'CAT',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function category(array $attributes = []): Category
    {
        return Category::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Electronics',
            'slug' => 'pilot-electronics',
            'description' => 'Phones, audio and everyday gadgets.',
            'tagline' => 'Phones · Audio · Accessories',
            'icon' => 'heroicon-o-device-phone-mobile',
            'is_active' => true,
            ...$attributes,
        ]);
    }

    public function test_categories_list_uses_compact_rows_and_phone_cards(): void
    {
        $category = $this->category();

        $this->get(CategoryResource::getUrl('index'))
            ->assertOk()
            ->assertSee($category->name)
            ->assertSee('zz-list-page')
            ->assertSee('zz-category-card', false)
            ->assertSee(__('Products'))
            ->assertSee(__('Icon fallback'));
    }

    public function test_category_create_edit_and_view_use_the_shared_cards(): void
    {
        $category = $this->category();

        $this->get(CategoryResource::getUrl('create'))
            ->assertOk()
            ->assertSee(__('Category media'))
            ->assertSee(__('Category image'))
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get(CategoryResource::getUrl('edit', ['record' => $category]))
            ->assertOk()
            ->assertSee(__('Save changes'))
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get(CategoryResource::getUrl('view', ['record' => $category]))
            ->assertOk()
            ->assertSee(__('View').' '.$category->name)
            ->assertSee(__('Category details'))
            ->assertSee(__('Linked products'))
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);
    }

    public function test_category_trash_uses_the_shared_list_and_phone_card(): void
    {
        $category = $this->category();
        $category->delete();

        $this->get(CategoryResource::getUrl('trash'))
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-category-card', false)
            ->assertSee(__('Restore'));
    }
}
