<?php

namespace Tests\Feature;

use App\Filament\Resources\Warehouses\WarehouseResource;
use App\Models\Company;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class WarehouseTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_company_starts_with_one_default_main_warehouse(): void
    {
        $company = $this->company('Warehouse Co');

        $main = Warehouse::query()->where('company_id', $company->getKey())->sole();

        $this->assertSame('MAIN', $main->code);
        $this->assertSame('Main Warehouse', $main->name);
        $this->assertTrue($main->is_default);
        $this->assertTrue($main->is_active);
    }

    public function test_setting_a_new_default_turns_the_old_default_off(): void
    {
        $company = $this->company('Default Co');
        $main = Warehouse::query()->where('company_id', $company->getKey())->sole();

        $second = Warehouse::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Second Warehouse',
            'code' => 'SECOND',
            'is_default' => true,
            'is_active' => true,
        ]);

        $this->assertTrue($second->fresh()->is_default);
        $this->assertFalse($main->fresh()->is_default);
    }

    public function test_the_default_warehouse_cannot_be_deleted(): void
    {
        $company = $this->company('Guard Co');
        $main = Warehouse::query()->where('company_id', $company->getKey())->sole();

        $this->expectException(ValidationException::class);

        $main->delete();
    }

    public function test_a_non_default_warehouse_goes_to_trash_and_can_be_restored(): void
    {
        $company = $this->company('Trash Co');
        $warehouse = Warehouse::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Spare Warehouse',
            'code' => 'SPARE',
            'is_active' => true,
        ]);

        $warehouse->delete();

        $this->assertTrue($warehouse->fresh()->trashed());

        $warehouse->restore();

        $this->assertFalse($warehouse->fresh()->trashed());
    }

    public function test_warehouses_are_company_scoped(): void
    {
        $companyA = $this->company('Scope Warehouse A');
        $companyB = $this->company('Scope Warehouse B');

        Warehouse::query()->create([
            'company_id' => $companyB->getKey(),
            'name' => 'B Only',
            'code' => 'B-ONLY',
            'is_active' => true,
        ]);

        app(CompanyContext::class)->set($companyA);

        $this->assertSame(1, Warehouse::query()->count());
        $this->assertNull(Warehouse::query()->where('code', 'B-ONLY')->first());

        // Looking across every company is asked for on purpose.
        app(CompanyContext::class)->all();

        $this->assertSame(1, Warehouse::query()->where('company_id', $companyA->getKey())->count());
        $this->assertSame(2, Warehouse::query()->where('company_id', $companyB->getKey())->count());
    }

    public function test_the_resource_page_opens_for_a_company_manager(): void
    {
        $company = $this->company('Resource Co');
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $manager->companies()->attach($company->getKey(), ['role' => 'manager', 'is_default' => true]);

        $this->actingAs($manager)
            ->withSession(['current_company_id' => $company->getKey()])
            ->get(WarehouseResource::getUrl('index'))
            ->assertOk();
    }

    public function test_the_default_warehouse_cannot_be_deleted_from_the_resource(): void
    {
        $company = $this->company('Resource Guard Co');
        $superAdmin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $main = Warehouse::query()->where('company_id', $company->getKey())->sole();

        $this->actingAs($superAdmin);

        $this->assertFalse(WarehouseResource::canDelete($main));
    }

    protected function company(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => Str::slug($name).'-'.Str::random(6),
            'invoice_prefix' => strtoupper(Str::random(4)),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        // The test goes on as this company's admin (audit SEC-18: nothing is read before a company is chosen).
        app(CompanyContext::class)->set($company);

        return $company;
    }
}
