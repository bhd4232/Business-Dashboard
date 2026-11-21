<?php

namespace Tests\Feature;

use App\Filament\Resources\ExchangeRates\Pages\CreateExchangeRate;
use App\Filament\Resources\ExchangeRates\Pages\ListExchangeRates;
use App\Filament\Resources\ExchangeRates\Pages\TrashedExchangeRates;
use App\Models\Company;
use App\Models\ExchangeRate;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class ExchangeRatesPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Rates Pilot Co',
            'slug' => 'rates-pilot-'.uniqid(),
            'invoice_prefix' => 'RPC'.random_int(100, 999),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
    }

    public function test_the_rate_list_uses_compact_rows_and_phone_cards(): void
    {
        $rate = $this->rate('USD', '2026-11-21', 122.5, 'Bank rate');

        Livewire::test(ListExchangeRates::class)
            ->assertOk()
            ->assertSeeHtml('zz-list-page')
            ->assertSeeHtml('zz-rate-card')
            ->assertSee('US Dollar (USD)')
            ->assertSee('122.5')
            ->assertSee('Bank rate')
            ->assertCanSeeTableRecords([$rate]);
    }

    public function test_the_create_form_uses_a_card_and_the_trash_uses_the_shared_layout(): void
    {
        Livewire::test(CreateExchangeRate::class)
            ->assertOk()
            ->assertSeeHtml('zz-pf-card')
            ->assertSee('Exchange rate');

        $rate = $this->rate('CNY', '2026-11-20', 17.1);
        $rate->delete();

        Livewire::test(TrashedExchangeRates::class)
            ->assertOk()
            ->assertSeeHtml('zz-list-page')
            ->assertSee('Moved to trash at')
            ->assertCanSeeTableRecords([$rate]);
    }

    private function rate(string $currency, string $date, float $rate, ?string $note = null): ExchangeRate
    {
        return ExchangeRate::query()->create([
            'company_id' => $this->company->id,
            'currency' => $currency,
            'rate_date' => $date,
            'rate' => $rate,
            'note' => $note,
            'created_by' => auth()->id(),
        ]);
    }
}
