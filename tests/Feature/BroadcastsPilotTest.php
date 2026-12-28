<?php

namespace Tests\Feature;

use App\Filament\Resources\Broadcasts\BroadcastResource;
use App\Filament\Resources\Broadcasts\Pages\EditBroadcast;
use App\Filament\Resources\Broadcasts\Pages\ListBroadcasts;
use App\Models\Broadcast;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BroadcastsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Broadcast Pilot Co', 'slug' => 'broadcast-pilot-co', 'invoice_prefix' => 'BPC',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->user)->withSession(['current_company_id' => $this->company->getKey()]);
    }

    private function broadcast(string $status = 'draft'): Broadcast
    {
        return Broadcast::query()->create([
            'company_id' => $this->company->getKey(),
            'name' => 'Pilot Broadcast',
            'audience_type' => 'leads',
            'channel' => 'sms',
            'status' => $status,
            'sms_body' => 'Hi {{name}}, pilot text.',
            'recipients_count' => 12,
            'sent_count' => 10,
            'failed_count' => 2,
            'created_by' => $this->user->getKey(),
        ]);
    }

    public function test_broadcasts_list_has_compact_rows_and_phone_cards(): void
    {
        $broadcast = $this->broadcast();

        $this->get('/admin/crm/broadcasts')
            ->assertOk()
            ->assertSee($broadcast->name)
            ->assertSee('Leads')
            ->assertSee('SMS')
            ->assertSee('Recipients')
            ->assertSee('zz-list-page')
            ->assertSee('zz-broadcast-card', false);
    }

    public function test_broadcast_create_and_edit_pages_use_the_shared_cards(): void
    {
        $broadcast = $this->broadcast();

        $this->get('/admin/crm/broadcasts/create')
            ->assertOk()
            ->assertSee('Broadcast')
            ->assertSee('Message')
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get('/admin/crm/broadcasts/'.$broadcast->getKey().'/edit')
            ->assertOk()
            ->assertSee('Save changes')
            ->assertSee('Recipients')
            ->assertSee('zz-pv zz-pf-card', false);
    }

    public function test_a_sent_broadcast_has_nothing_to_save_and_opens_its_recipients(): void
    {
        $sent = $this->broadcast('completed');
        $draft = $this->broadcast();

        Livewire::test(ListBroadcasts::class)
            ->assertTableActionVisible('edit', $draft)
            ->assertTableActionHidden('recipients', $draft)
            ->assertTableActionHidden('edit', $sent)
            ->assertTableActionHasUrl('recipients', BroadcastResource::getUrl('edit', ['record' => $sent]), $sent);

        Livewire::test(EditBroadcast::class, ['record' => $sent->getKey()])->assertActionHidden('saveChanges');
        Livewire::test(EditBroadcast::class, ['record' => $draft->getKey()])->assertActionVisible('saveChanges');
    }

    public function test_the_list_counts_in_bangla(): void
    {
        $this->broadcast('completed');
        $this->app->setLocale('bn');

        Livewire::test(ListBroadcasts::class)
            ->assertSee('১২')
            ->assertSee(__(':sent sent', ['sent' => '১০']))
            ->assertSee(__(':failed failed', ['failed' => '২']));

        $this->app->setLocale('en');
    }
}
