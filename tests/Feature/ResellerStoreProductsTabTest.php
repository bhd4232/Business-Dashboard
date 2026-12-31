<?php

namespace Tests\Feature;

use App\Filament\Resources\Resellers\Pages\ViewReseller;
use App\Filament\Resources\Resellers\RelationManagers\ProductsRelationManager;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use App\Support\DefaultTableSort;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

class ResellerStoreProductsTabTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
        $this->buildTeam();
    }

    public function test_the_store_products_tab_lists_the_resellers_picks(): void
    {
        $this->product('Desk Lamp', 200, 1000, [], [$this->leader]);
        $this->asStaff();

        Livewire::test(ProductsRelationManager::class, ['ownerRecord' => $this->leader->fresh(), 'pageClass' => ViewReseller::class])
            ->assertOk()
            ->assertSee('Desk Lamp');
    }

    /** MySQL refuses an ambiguous "order by created_at" on a join (the pivot has one too); SQLite does not, so check the SQL. */
    public function test_the_default_newest_first_sort_names_its_table_on_a_join(): void
    {
        $this->assertSame('products.created_at', DefaultTableSort::column($this->leader->resellerCatalog()->getQuery()));
        $this->assertSame('created_at', DefaultTableSort::column(Product::query()));
    }

    protected function asStaff(string $role = 'manager'): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->company->getKey()]);
        app(CompanyContext::class)->set($this->company);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($user);

        return $user;
    }
}
