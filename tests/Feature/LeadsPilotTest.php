<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Lead;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LeadsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Lead Pilot Co', 'slug' => 'lead-pilot-co', 'invoice_prefix' => 'LPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function lead(string $status = 'new'): Lead
    {
        return Lead::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Lead',
            'phone' => '01711110000',
            'email' => 'lead@example.test',
            'source' => 'website',
            'status' => $status,
            'temperature' => 'warm',
            'qualification_score' => 55,
            'estimated_value' => 12000,
            'assigned_to' => $this->user->getKey(),
            'created_by' => $this->user->getKey(),
            'next_follow_up_at' => now()->addDay(),
            'interest' => 'Pilot interest',
            'note' => 'Pilot note',
        ]);
    }

    public function test_leads_list_has_status_tabs_compact_rows_and_phone_cards(): void
    {
        $lead = $this->lead();

        $this->get('/admin/crm/leads')
            ->assertOk()
            ->assertSee($lead->name)
            ->assertSee('Contacted')
            ->assertSee('Won')
            ->assertSee('Lost')
            ->assertSee('zz-list-page')
            ->assertSee('zz-lead-card', false);
    }

    public function test_lead_view_create_and_edit_pages_use_the_shared_cards(): void
    {
        $lead = $this->lead();

        $this->get('/admin/crm/leads/'.$lead->getKey())
            ->assertOk()
            ->assertSee($lead->name)
            ->assertSee('Conversion')
            ->assertSee('zz-pd-head', false)
            ->assertSee('zz-pd-facts', false);

        $this->get('/admin/crm/leads/create')
            ->assertOk()
            ->assertSee('Lead Information')
            ->assertSee('Sales qualification')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/crm/leads/'.$lead->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('zz-pv zz-pf-card', false);
    }

    public function test_lead_trash_uses_the_shared_list_and_restore_action(): void
    {
        $lead = $this->lead();
        $lead->delete();

        $this->get('/admin/crm/leads/trash')
            ->assertOk()
            ->assertSee('zz-list-page')
            ->assertSee('zz-lead-card', false)
            ->assertSee($lead->name)
            ->assertSee('Restore');
    }
}
