<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Investor;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InvestorsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Investors Pilot Co', 'slug' => 'investors-pilot-co', 'invoice_prefix' => 'IVP',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function investor(): Investor
    {
        return Investor::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Investor',
            'phone' => '01711000099',
            'nid_number' => '1479939603',
            'nominee_name' => 'Pilot Nominee',
            'nominee_relation' => 'Wife',
            'nominee_phone' => '01711000098',
            'address' => 'Pilot address',
        ]);
    }

    public function test_investors_list_uses_compact_rows_and_phone_cards(): void
    {
        $investor = $this->investor();

        $this->get('/admin/investments/investors')
            ->assertOk()
            ->assertSee($investor->name)
            ->assertSee('investor-list-toolbar', false)
            ->assertSee('zz-list-page')
            ->assertSee('zz-investor-card', false);
    }

    public function test_investor_view_create_and_edit_use_the_shared_cards(): void
    {
        $investor = $this->investor();

        $this->get('/admin/investments/investors/'.$investor->getKey())
            ->assertOk()
            ->assertSee('View '.$investor->name)
            ->assertSee('Lifetime invested')
            ->assertSee('Investor details')
            ->assertSee('Pilot Nominee')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);

        $this->get('/admin/investments/investors/create')
            ->assertOk()
            ->assertSee('Investor Identity')
            ->assertSee('Nominee')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/investments/investors/'.$investor->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);
    }
}
