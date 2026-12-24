<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Coupons;
use App\Filament\Reseller\Pages\Expenses;
use App\Filament\Reseller\Pages\StorePages;
use App\Models\Company;
use App\Models\Customer;
use App\Models\ResellerCoupon;
use App\Models\ResellerExpense;
use App\Models\ResellerStorePage;
use App\Services\CompanyContext;
use App\Support\TypeToConfirmDelete;
use Filament\Actions\Testing\TestAction;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/** A reseller's coupons, expenses and store pages are deleted only after their name is typed. */
class ResellerPortalDeleteConfirmTest extends TestCase
{
    use RefreshDatabase;

    public function test_nothing_is_deleted_until_the_name_is_typed(): void
    {
        $company = Company::query()->create([
            'name' => 'Delete Co', 'slug' => 'delete-co', 'domain' => 'delete-co.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'DEL', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        app(CompanyContext::class)->set($company);
        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Delete Reseller', 'phone' => '01911112222',
            'reseller_status' => 'approved', 'reseller_slug' => 'delete-shop', 'business_name' => 'Delete Shop', 'is_active' => true,
        ]);
        $owner = ['company_id' => $company->getKey(), 'reseller_customer_id' => $reseller->getKey()];
        $records = [
            [Coupons::class, 'deleteCoupon', ResellerCoupon::query()->create($owner + ['code' => 'EID10', 'type' => 'percent', 'value' => 10, 'is_active' => true]), 'EID10'],
            [Expenses::class, 'deleteExpense', ResellerExpense::query()->create(['company_id' => $company->getKey(), 'customer_id' => $reseller->getKey(), 'title' => 'Facebook ad', 'amount' => 500, 'expense_date' => now()->toDateString()]), 'Facebook ad'],
            [StorePages::class, 'deletePage', ResellerStorePage::query()->create($owner + ['title' => 'Delivery information', 'slug' => 'delivery', 'content' => 'Text', 'is_published' => true]), 'Delivery information'],
        ];
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($reseller, 'customer');

        foreach ($records as [$page, $action, $record, $name]) {
            $delete = TestAction::make($action)->table($record);

            Livewire::test($page)->callAction($delete, [TypeToConfirmDelete::FIELD => 'something else'])->assertHasFormErrors([TypeToConfirmDelete::FIELD]);
            $this->assertNotNull($record->fresh(), $page);

            Livewire::test($page)->callAction($delete, [TypeToConfirmDelete::FIELD => $name])->assertHasNoFormErrors();
            $this->assertNull($record->fresh(), $page);
        }
    }
}
