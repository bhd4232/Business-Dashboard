<?php

namespace Tests\Feature;

use App\Filament\Resources\Leads\Pages\ListLeads;
use App\Filament\Resources\Leads\Pages\ViewLead;
use App\Models\AttentionItem;
use App\Models\Company;
use App\Models\Lead;
use App\Models\LeadActivity;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\Crm\AttentionQueueService;
use App\Services\Crm\LeadOutreachService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Outreach on leads (Noor Solar move, step 1b; the website's `src/lib/outreach.ts`): Log contact with the outcome
 * Reached / No answer, the attempts counter, Set / Clear follow-up on `next_follow_up_at` (and its existing reminder),
 * and the filters "Not contacted yet" and "Follow-up due".
 */
class LeadOutreachTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->company = $this->admin->defaultCompany();
        app(CompanyContext::class)->set($this->company);
        $this->session(['current_company_id' => $this->company->getKey()]);
    }

    public function test_reached_makes_a_new_lead_contacted_stamps_who_and_answers_needs_attention(): void
    {
        $sales = $this->staff('sales_staff');
        $lead = $this->lead(['contact_attempts' => 2]);
        app(AttentionQueueService::class)->openedForLead($lead);

        $this->actingAs($sales);
        app(LeadOutreachService::class)->record($lead, 'whatsapp', LeadActivity::OUTCOME_REACHED, ' Sent the price list ', null, $sales);

        $lead->refresh();
        $this->assertSame('contacted', $lead->status);
        $this->assertSame(0, $lead->contact_attempts);
        $this->assertNotNull($lead->last_contacted_at);
        $this->assertSame($sales->getKey(), $lead->last_contacted_by);
        $this->assertNotNull(AttentionItem::query()->where('lead_id', $lead->getKey())->value('first_response_at'));

        $activity = LeadActivity::query()->where('lead_id', $lead->getKey())->sole();
        $this->assertSame(['whatsapp', 'reached', 'Sent the price list', $sales->getKey()], [$activity->type, $activity->outcome, $activity->note, $activity->user_id]);
    }

    public function test_no_answer_only_counts_the_attempt_and_reached_resets_it(): void
    {
        $lead = $this->lead();
        $service = app(LeadOutreachService::class);

        $service->record($lead, 'call', LeadActivity::OUTCOME_NO_ANSWER, null, null, $this->admin);
        $service->record($lead, 'call', LeadActivity::OUTCOME_NO_ANSWER, null, null, $this->admin);

        $lead->refresh();
        $this->assertSame('new', $lead->status);
        $this->assertSame(2, $lead->contact_attempts);
        $this->assertNull($lead->last_contacted_at);

        // A lead that is already further on keeps its status when reached.
        $lead->update(['status' => 'quoted']);
        $service->record($lead, 'email', LeadActivity::OUTCOME_REACHED, null, null, $this->admin);
        $lead->refresh();
        $this->assertSame('quoted', $lead->status);
        $this->assertSame(0, $lead->contact_attempts);
        $this->assertSame(3, LeadActivity::query()->where('lead_id', $lead->getKey())->count());
    }

    public function test_an_unknown_channel_or_outcome_is_refused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        app(LeadOutreachService::class)->record($this->lead(), 'pigeon', LeadActivity::OUTCOME_REACHED);
    }

    public function test_a_follow_up_set_with_the_contact_rearms_the_existing_reminder_and_reaches_the_person_who_set_it(): void
    {
        $sales = $this->staff('sales_staff');
        $lead = $this->lead(['next_follow_up_at' => now()->subDay(), 'follow_up_reminded_at' => now()->subDay()]);

        app(LeadOutreachService::class)->record($lead, 'call', LeadActivity::OUTCOME_NO_ANSWER, 'Busy', now()->addHour(), $sales);

        $lead->refresh();
        $this->assertTrue($lead->next_follow_up_at->isFuture());
        $this->assertNull($lead->follow_up_reminded_at, 'a new date means remind again');
        $this->assertSame($sales->getKey(), $lead->assigned_to, 'nobody was assigned: the person who set the date is');
        $this->assertNotNull(LeadActivity::query()->where('lead_id', $lead->getKey())->value('next_action_at'));

        $this->travel(2)->hours();
        Artisan::call('crm:send-follow-up-reminders');
        app(CompanyContext::class)->set($this->company);

        $this->assertSame(1, $sales->notifications()->get()->filter(fn ($n): bool => ($n->data['alert_kind'] ?? null) === 'lead_follow_up_due')->count());
    }

    public function test_setting_a_follow_up_keeps_the_assignee_and_clearing_it_is_logged(): void
    {
        $owner = $this->staff('sales_staff');
        $other = $this->staff('sales_staff');
        $lead = $this->lead(['assigned_to' => $owner->getKey()]);
        $service = app(LeadOutreachService::class);

        $service->setFollowUp($lead, now()->addDays(2), $other);
        $this->assertSame($owner->getKey(), $lead->fresh()->assigned_to);
        $this->assertNotNull($lead->fresh()->next_follow_up_at);

        $service->setFollowUp($lead, null, $other);
        $this->assertNull($lead->fresh()->next_follow_up_at);

        $this->assertSame(
            [[null, true], ['Follow-up cleared', false]],
            LeadActivity::query()->where('lead_id', $lead->getKey())->where('type', 'follow_up')->orderBy('id')->get()
                ->map(fn (LeadActivity $activity): array => [$activity->note, $activity->next_action_at !== null])->all(),
        );
    }

    public function test_log_contact_and_follow_up_actions_on_the_lead_page(): void
    {
        $sales = $this->staff('sales_staff');
        $lead = $this->lead();

        Livewire::actingAs($sales)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->callAction('logContact', data: ['channel' => 'call', 'outcome' => LeadActivity::OUTCOME_REACHED, 'note' => 'Wants 20 panels'])
            ->assertHasNoActionErrors()
            ->callAction('setFollowUp', data: ['follow_up_at' => now()->addDay()->format('Y-m-d H:i:s')])
            ->assertHasNoActionErrors();

        $lead->refresh();
        $this->assertSame('contacted', $lead->status);
        $this->assertNotNull($lead->next_follow_up_at);

        Livewire::actingAs($sales)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->callAction('clearFollowUp')
            ->assertHasNoActionErrors();

        $this->assertNull($lead->fresh()->next_follow_up_at);
        $this->assertSame(['call', 'follow_up', 'follow_up'], LeadActivity::query()->where('lead_id', $lead->getKey())->orderBy('id')->pluck('type')->all());
    }

    public function test_someone_who_may_only_read_the_crm_sees_no_outreach_actions(): void
    {
        UserRole::query()->create(['name' => 'CRM Reader', 'slug' => 'crm_reader', 'permissions' => ['dashboard.view', 'crm.view'], 'is_active' => true]);
        $reader = $this->staff('crm_reader');
        $lead = $this->lead(['next_follow_up_at' => now()->addDay()]);

        Livewire::actingAs($reader)
            ->test(ViewLead::class, ['record' => $lead->getRouteKey()])
            ->assertActionHidden('logContact')
            ->assertActionHidden('setFollowUp')
            ->assertActionHidden('clearFollowUp');
    }

    public function test_the_not_contacted_and_follow_up_due_filters(): void
    {
        $fresh = $this->lead(['name' => 'Fresh']);
        $reached = $this->lead(['name' => 'Reached', 'status' => 'contacted', 'last_contacted_at' => now()->subHour()]);
        $won = $this->lead(['name' => 'Won', 'status' => 'won']);
        $dueToday = $this->lead(['name' => 'Due today', 'next_follow_up_at' => now()->startOfDay()->addMinutes(5)]);
        $overdue = $this->lead(['name' => 'Overdue', 'next_follow_up_at' => now()->subDays(3)]);
        $later = $this->lead(['name' => 'Later', 'next_follow_up_at' => now()->addDays(3)]);
        $lostDue = $this->lead(['name' => 'Lost', 'status' => 'lost', 'next_follow_up_at' => now()->subDay()]);

        Livewire::actingAs($this->admin)
            ->test(ListLeads::class)
            ->filterTable('not_contacted', true)
            ->assertCanSeeTableRecords([$fresh, $dueToday, $overdue, $later])
            ->assertCanNotSeeTableRecords([$reached, $won, $lostDue]);

        Livewire::actingAs($this->admin)
            ->test(ListLeads::class)
            ->filterTable('follow_up_due', true)
            ->assertCanSeeTableRecords([$dueToday, $overdue])
            ->assertCanNotSeeTableRecords([$fresh, $later, $lostDue]);
    }

    /** @param  array<string, mixed>  $attributes */
    protected function lead(array $attributes = []): Lead
    {
        return Lead::query()->create($attributes + ['name' => 'Rahim', 'phone' => '01712345678', 'source' => 'website', 'status' => 'new']);
    }

    protected function staff(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user;
    }
}
