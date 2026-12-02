<?php

namespace Tests\Feature;

use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Models\AttentionItem;
use App\Models\Company;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Crm\AttentionQueueService;
use App\Services\Crm\LeadContactService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * "Reached out" tracking of a lead (Noor Solar move: the website staff app's "did you talk to them?"): the last contact,
 * who made it, the count of tries with no answer, the follow-up date and a history line for each.
 */
class LeadContactTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true, 'name' => 'Sales Sultana']);
        $this->company = $this->admin->defaultCompany();
        app(CompanyContext::class)->set($this->company->fresh());
        $this->session(['current_company_id' => $this->company->getKey()]);
    }

    private function lead(array $attributes = []): Lead
    {
        return Lead::query()->create($attributes + ['name' => 'Rahim Uddin', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new']);
    }

    public function test_reaching_the_person_moves_a_new_lead_to_contacted_and_stamps_the_contact(): void
    {
        $lead = $this->lead(['contact_attempts' => 2]);

        $lead = app(LeadContactService::class)->record($lead, 'reached', 'whatsapp', 'Wants the price list', null, $this->admin);

        $this->assertSame('contacted', $lead->status);
        $this->assertNotNull($lead->last_contacted_at);
        $this->assertSame('Sales Sultana', $lead->last_contacted_by);
        $this->assertSame(0, $lead->contact_attempts, 'the count of tries with no answer starts again');

        $line = LeadActivity::query()->where('lead_id', $lead->getKey())->sole();
        $this->assertSame('message', $line->type);
        $this->assertSame('Reached (whatsapp): Wants the price list', $line->note);
        $this->assertSame($this->admin->getKey(), $line->user_id);
    }

    public function test_no_answer_only_counts_the_try(): void
    {
        $lead = $this->lead();

        $lead = app(LeadContactService::class)->record($lead, 'no_answer', 'call', null, null, $this->admin);
        $lead = app(LeadContactService::class)->record($lead, 'no_answer', 'call', 'Phone off', null, $this->admin);

        $this->assertSame('new', $lead->status);
        $this->assertSame(2, $lead->contact_attempts);
        $this->assertNull($lead->last_contacted_at);
        $this->assertSame(['No answer (call)', 'No answer (call): Phone off'], LeadActivity::query()->orderBy('id')->pluck('note')->all());
        $this->assertSame('call', LeadActivity::query()->first()->type);
    }

    public function test_a_follow_up_date_can_be_set_and_makes_the_reminder_fire_again(): void
    {
        $lead = $this->lead(['next_follow_up_at' => now()->subDay(), 'follow_up_reminded_at' => now()->subHours(2)]);
        $when = Carbon::parse('2030-01-15 10:30');

        $lead = app(LeadContactService::class)->record($lead, 'no_answer', 'call', null, $when, $this->admin);

        $this->assertTrue($lead->next_follow_up_at->equalTo($when));
        $this->assertNull($lead->follow_up_reminded_at, 'a new date means "remind me again"');
        $line = LeadActivity::query()->sole();
        $this->assertStringContainsString('follow-up set for 2030-01-15 10:30', $line->note);
        $this->assertTrue($line->next_action_at->equalTo($when));

        // Without a date the old one stays.
        $lead = app(LeadContactService::class)->record($lead, 'no_answer', 'call', null, null, $this->admin);
        $this->assertTrue($lead->next_follow_up_at->equalTo($when));
    }

    public function test_reaching_a_lead_that_is_already_further_on_keeps_its_status(): void
    {
        $lead = $this->lead(['status' => 'quoted']);

        $lead = app(LeadContactService::class)->record($lead, 'reached', 'visit', null, null, $this->admin);

        $this->assertSame('quoted', $lead->status);
        $this->assertSame('meeting', LeadActivity::query()->sole()->type);
    }

    public function test_an_unknown_result_is_refused_and_nothing_is_written(): void
    {
        $lead = $this->lead();

        try {
            app(LeadContactService::class)->record($lead, 'maybe', 'call', null, null, $this->admin);
            $this->fail('A result that is not "reached" or "no answer" must be refused.');
        } catch (ValidationException) {
            // expected
        }

        $this->assertSame(0, LeadActivity::query()->count());
        $this->assertSame('new', $lead->fresh()->status);
    }

    public function test_the_lead_page_records_a_contact_and_shows_it(): void
    {
        $lead = $this->lead();

        Livewire::actingAs($this->admin)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->callAction('recordContact', ['outcome' => 'no_answer', 'channel' => 'whatsapp', 'note' => 'Busy', 'follow_up_at' => '2030-02-01 09:00'])
            ->assertNotified(__('Contact recorded'));

        $lead->refresh();
        $this->assertSame(1, $lead->contact_attempts);
        $this->assertSame('new', $lead->status);
        $this->assertSame('2030-02-01 09:00', $lead->next_follow_up_at->format('Y-m-d H:i'));

        Livewire::actingAs($this->admin)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->assertSee(__('Tries with no answer'))
            ->assertSee(__('Last contacted'));
    }

    public function test_a_website_request_leaves_needs_attention_once_the_person_is_reached(): void
    {
        $lead = $this->lead();
        app(AttentionQueueService::class)->openedForLead($lead);

        Livewire::actingAs($this->admin)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->callAction('recordContact', ['outcome' => 'reached', 'channel' => 'call']);

        $item = AttentionItem::query()->where('lead_id', $lead->getKey())->sole();
        $this->assertSame('contacted', $lead->fresh()->status);
        $this->assertNotNull($item->resolved_at, 'the first reply stops the response timer');
        $this->assertNotNull($item->first_response_at);
    }

    public function test_the_action_is_not_offered_on_a_won_or_lost_lead(): void
    {
        foreach (['won', 'lost'] as $status) {
            $lead = $this->lead(['status' => $status, 'name' => 'Closed '.$status]);

            Livewire::actingAs($this->admin)
                ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
                ->assertActionHidden('recordContact');
        }
    }
}
