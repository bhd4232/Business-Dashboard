<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Actions\ActionGroup;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The Products header used to carry its own phone-only "Product actions" copy of
 * its buttons. Since 2026-11-04 every page header turns its buttons into one
 * three-line page menu below 1024px (see PageHeaderMobileMenuTest), so the page
 * only declares its buttons once.
 */
class ProductHeaderActionsResponsiveTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_products_header_declares_each_button_once_and_no_phone_only_copy(): void
    {
        [$company, $user] = $this->makeCompanyAndUser();
        $this->actingAs($user)->withSession(['current_company_id' => $company->id]);

        $component = Livewire::test(ListProducts::class)
            ->assertActionExists('importCsv')
            ->assertActionExists('downloadSampleCsv')
            ->assertActionExists('bulkUpdateStock')
            ->assertActionExists('exportCsv')
            ->assertActionExists('create')
            ->assertActionDoesNotExist('mobileImportCsv')
            ->assertActionDoesNotExist('mobileCreate')
            ->assertDontSeeHtml('zz-products-mobile-actions');

        $actions = $component->instance()->getCachedHeaderActions();

        $this->assertSame(
            ['trash', 'importCsv', 'downloadSampleCsv', 'bulkUpdateStock', 'exportCsv', 'create'],
            array_values(array_map(fn ($action) => $action->getName(), $actions)),
        );
        $this->assertEmpty(array_filter($actions, fn (mixed $action): bool => $action instanceof ActionGroup));
    }

    /** @return array{0: Company, 1: User} */
    protected function makeCompanyAndUser(): array
    {
        $company = Company::query()->create([
            'name' => 'Responsive Product Header Co',
            'slug' => 'responsive-product-header-co',
            'invoice_prefix' => 'RPH',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $user = User::factory()->create([
            'role' => 'super_admin',
            'is_active' => true,
        ]);

        return [$company, $user];
    }
}
