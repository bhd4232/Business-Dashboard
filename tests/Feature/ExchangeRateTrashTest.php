<?php

namespace Tests\Feature;

use App\Filament\Resources\ExchangeRates\Pages\ListExchangeRates;
use App\Filament\Resources\ExchangeRates\Pages\TrashedExchangeRates;
use App\Models\ExchangeRate;
use App\Models\ProjectCostItem;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner answer 2026-11-07 (docs/delete-and-trash-plan.md, phase T8): an exchange
 * rate that is deleted goes to Trash first and can be restored.
 */
class ExchangeRateTrashTest extends TestCase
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

    public function test_a_deleted_rate_goes_to_trash_stops_applying_and_comes_back_on_restore(): void
    {
        $rate = ExchangeRate::query()->create(['currency' => 'USD', 'rate_date' => '2026-11-01', 'rate' => 122]);

        $this->assertSame(122.0, ExchangeRate::rateOn('USD', '2026-11-05'));

        Livewire::actingAs($this->admin)
            ->test(ListExchangeRates::class)
            ->callTableAction('delete', $rate, data: ['confirmation' => 'USD'])
            ->assertHasNoTableActionErrors();

        $this->assertSoftDeleted($rate);
        $this->assertNull(ExchangeRate::rateOn('USD', '2026-11-05'));

        Livewire::actingAs($this->admin)
            ->test(TrashedExchangeRates::class)
            ->assertCanSeeTableRecords([$rate])
            ->callTableAction('restore', $rate)
            ->assertHasNoTableActionErrors();

        $this->assertNotSoftDeleted($rate);
        $this->assertSame(122.0, ExchangeRate::rateOn('USD', '2026-11-05'));
    }

    public function test_a_cost_already_entered_keeps_the_rate_it_was_saved_with(): void
    {
        $rate = ExchangeRate::query()->create(['currency' => 'USD', 'rate_date' => '2026-11-01', 'rate' => 120]);
        $cost = ProjectCostItem::query()->make(['currency' => 'USD', 'foreign_amount' => 10, 'exchange_rate' => 120]);

        $rate->delete();

        $this->assertEquals(120, $cost->exchange_rate);
    }

    public function test_a_rate_in_trash_still_holds_its_day(): void
    {
        $rate = ExchangeRate::query()->create(['currency' => 'CNY', 'rate_date' => '2026-11-02', 'rate' => 17]);
        $rate->delete();

        $this->assertTrue(ExchangeRate::withTrashed()->where('currency', 'CNY')->whereDate('rate_date', '2026-11-02')->exists());
    }

    public function test_someone_who_may_not_manage_investments_sees_no_trash(): void
    {
        $staff = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);

        $this->actingAs($staff);

        $this->assertFalse(TrashedExchangeRates::canAccess());
    }
}
