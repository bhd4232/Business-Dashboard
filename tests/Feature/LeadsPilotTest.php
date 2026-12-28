<?php

namespace Tests\Feature;

use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Models\Company;
use App\Models\Lead;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Crm\LeadConversionService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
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
            ->assertDontSee('Converted Customer')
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

    public function test_the_conversion_card_appears_only_once_the_lead_was_converted(): void
    {
        $lead = $this->lead();
        $customer = app(LeadConversionService::class)->convertToCustomer($lead);

        $this->get('/admin/crm/leads/'.$lead->getKey())
            ->assertOk()
            ->assertSee('Converted Customer')
            ->assertSee($customer->name);
    }

    public function test_the_phone_menu_lists_what_the_more_button_holds(): void
    {
        $lead = $this->lead();

        foreach (['' => ['Log contact', 'Follow-up', 'Edit', 'Convert to Customer'], '/edit' => ['View', 'Delete']] as $page => $labels) {
            $html = $this->get('/admin/crm/leads/'.$lead->getKey().$page)->assertOk()->getContent();
            $menu = str($html)->after('data-zz-header-menu')->before('</header>')->toString();

            $this->assertStringContainsString('zz-header-more', $html);
            foreach ($labels as $label) {
                $this->assertStringContainsString($label, $menu, "{$page}: {$label}");
            }
        }
    }

    public function test_the_lead_list_speaks_bangla_down_to_the_time_of_day(): void
    {
        $this->travelTo(Carbon::parse('2026-12-20 09:00', config('app.timezone')));
        $this->lead();
        app()->setLocale('bn');

        Livewire::test(ListLeads::class)
            ->assertSee('গরম হচ্ছে')
            ->assertSee('সকাল ০৯:০০')
            ->assertDontSee('09:00 AM')
            ->assertDontSee('warm ·');
    }

    public function test_a_closed_lead_is_never_shown_as_overdue(): void
    {
        $lead = $this->lead('won');
        $lead->update(['next_follow_up_at' => now()->subDay()]);

        $this->assertFalse($lead->isFollowUpOverdue());

        $lead->update(['status' => 'contacted']);

        $this->assertTrue($lead->isFollowUpOverdue());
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
