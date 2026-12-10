<?php

namespace Tests\Feature;

use App\Filament\Pages\AiInboxReport;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Crm\AiSettingsService;
use App\Services\Crm\ConversationModeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** AI Inbox Report pilot: compact period/KPI surface and phone channel cards. */
class AiInboxReportPilotTest extends TestCase
{
    use RefreshDatabase;

    private function companyWithChat(): Company
    {
        $company = Company::query()->create([
            'name' => 'Report Pilot Co',
            'slug' => 'report-pilot-co',
            'invoice_prefix' => 'RPT',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        app(AiSettingsService::class)->save($company, 'messaging', [...AiSettingsService::DEFAULTS, 'enabled' => true, 'api_key' => 'test']);
        $company->refresh();

        $channel = ConversationChannel::query()->create([
            'provider' => 'messenger',
            'external_id' => 'report-pilot-page',
            'display_name' => 'Report Pilot Page',
            'access_token' => 'test',
            'is_active' => true,
        ]);
        $conversation = Conversation::query()->create([
            'channel_id' => $channel->getKey(),
            'provider' => 'messenger',
            'external_contact_id' => 'psid-report-pilot',
            'status' => 'open',
            'ai_enabled' => true,
        ]);
        $conversation->messages()->create(['direction' => 'incoming', 'type' => 'text', 'body' => 'Price?', 'sent_at' => now()]);
        app(ConversationModeService::class)->toHuman($conversation, 'ai', null, null, false, 'complaint');

        return $company;
    }

    public function test_ai_inbox_report_uses_compact_kpis_and_channel_cards(): void
    {
        $this->companyWithChat();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Livewire::test(AiInboxReport::class)
            ->assertOk()
            ->assertSeeHtml('zz-air-page')
            ->assertSeeHtml('zz-air-kpis')
            ->assertSeeHtml('zz-air-kpi')
            ->assertSeeHtml('zz-air-list-row')
            ->assertSeeHtml('zz-air-channel-table')
            ->assertSeeHtml('zz-air-channel-card')
            ->assertSee('Report Pilot Page');
    }

    public function test_ai_inbox_report_periods_and_labels_work_in_bangla(): void
    {
        $this->companyWithChat();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->app->setLocale('bn');

        Livewire::test(AiInboxReport::class)
            ->assertOk()
            ->assertSee(__('AI Inbox Report'))
            ->assertSee(__('Last 7 days'))
            ->assertSee(__('Why the AI handed over'))
            ->assertSee(__('By channel'))
            ->assertSee(__('Chats with customer messages'));

        $this->app->setLocale('en');
    }

    public function test_ai_inbox_report_layout_is_scoped_to_the_page(): void
    {
        $view = File::get(resource_path('views/filament/pages/ai-inbox-report.blade.php'));
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('class="zz-air-page"', $view);
        $this->assertStringContainsString('zz-air-kpi', $view);
        $this->assertStringContainsString('zz-air-channel-card', $view);
        $this->assertStringContainsString('.zz-air-kpis {', $theme);
        $this->assertStringContainsString('grid-template-columns: repeat(3, minmax(0, 1fr));', $theme);
        $this->assertStringContainsString('.zz-air-channel-cards {', $theme);
    }
}
