<?php

namespace Tests\Feature;

use App\Filament\Pages\ConversationActivity;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Models\ConversationModeEvent;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** AI / Team Activity pilot: compact switch rows and card-only phones. */
class ConversationActivityPilotTest extends TestCase
{
    use RefreshDatabase;

    private function event(): ConversationModeEvent
    {
        $company = Company::query()->create([
            'name' => 'Activity Pilot Co',
            'slug' => 'activity-pilot-co',
            'invoice_prefix' => 'ACT',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $channel = ConversationChannel::query()->create([
            'provider' => 'messenger',
            'external_id' => 'activity-pilot-page',
            'display_name' => 'Activity Page',
            'access_token' => 'test',
            'is_active' => true,
        ]);
        $conversation = Conversation::query()->create([
            'channel_id' => $channel->getKey(),
            'provider' => 'messenger',
            'external_contact_id' => 'psid-activity',
            'contact_name' => 'Pilot Customer',
            'status' => 'open',
            'ai_enabled' => true,
        ]);

        return ConversationModeEvent::query()->create([
            'company_id' => $company->getKey(),
            'conversation_id' => $conversation->getKey(),
            'from_mode' => 'ai',
            'to_mode' => 'human',
            'source' => 'ai',
            'reason' => 'refund',
            'note' => 'Customer asked for a refund.',
        ]);
    }

    public function test_activity_page_uses_compact_rows_and_phone_cards(): void
    {
        $event = $this->event();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Livewire::test(ConversationActivity::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$event])
            ->assertSee('Pilot Customer')
            ->assertSee('Refund')
            ->assertSeeHtml('zz-list-page')
            ->assertSeeHtml('zz-activity-page')
            ->assertSeeHtml('zz-activity-card')
            ->assertSeeHtml('zz-activity-change')
            ->assertSeeHtml('zz-activity-meta')
            ->assertTableActionVisible('inbox', $event);
    }

    public function test_activity_labels_work_in_bangla(): void
    {
        $this->event();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->app->setLocale('bn');

        Livewire::test(ConversationActivity::class)
            ->assertOk()
            ->assertSee(__('AI / Team Activity'))
            ->assertSee(__('Customer'))
            ->assertSee(__('Change'))
            ->assertSee(__('Source'))
            ->assertSee(__('Reason'));

        $this->app->setLocale('en');
    }

    public function test_activity_layout_is_scoped_to_the_page(): void
    {
        $view = File::get(resource_path('views/filament/pages/conversation-activity.blade.php'));
        $card = File::get(resource_path('views/filament/conversation-activity/card.blade.php'));
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('<div class="fi-grid">', $view);
        $this->assertStringContainsString('zz-activity-card', $card);
        $this->assertStringContainsString('zz-activity-change', $card);
        $this->assertStringContainsString('.zz-activity-page .fi-ta-cell-phone-card,', $theme);
        $this->assertStringContainsString('.zz-activity-card {', $theme);
    }
}
