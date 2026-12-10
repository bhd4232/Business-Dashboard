<?php

namespace Tests\Feature;

use App\Filament\Pages\SalesAutomation;
use App\Filament\Pages\SalesFollowUps;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Models\CrmAiRun;
use App\Models\CrmSalesFollowUp;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** Sales automation and follow-ups pilots: compact tables/cards. */
class SalesOperationsPilotTest extends TestCase
{
    use RefreshDatabase;

    private function setupData(): array
    {
        $company = Company::query()->create([
            'name' => 'Sales Ops Pilot Co',
            'slug' => 'sales-ops-pilot-co',
            'invoice_prefix' => 'SOP',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $channel = ConversationChannel::query()->create([
            'provider' => 'messenger',
            'external_id' => 'sales-ops-pilot',
            'display_name' => 'Sales Ops Page',
            'access_token' => 'test',
            'is_active' => true,
        ]);
        $conversation = Conversation::query()->create([
            'channel_id' => $channel->getKey(),
            'provider' => 'messenger',
            'external_contact_id' => 'psid-sales-ops',
            'contact_name' => 'Pilot Sales Customer',
            'status' => 'open',
            'ai_enabled' => true,
        ]);
        $run = CrmAiRun::query()->create([
            'company_id' => $company->getKey(),
            'conversation_id' => $conversation->getKey(),
            'status' => 'suggested',
            'reason' => 'Customer asked for a discount.',
            'model' => 'pilot-model',
            'input_tokens' => 100,
            'output_tokens' => 20,
            'estimated_cost_usd' => 0.001,
            'duration_ms' => 300,
            'suggested_reply' => 'A suggested reply.',
            'is_test' => false,
        ]);
        $followUp = CrmSalesFollowUp::query()->create([
            'company_id' => $company->getKey(),
            'conversation_id' => $conversation->getKey(),
            'event_key' => 'cart_abandoned',
            'due_at' => now()->addHour(),
            'status' => 'pending',
            'reason' => 'Waiting for the next reminder.',
            'attempts' => 0,
            'step' => 0,
        ]);

        return [$company, $run, $followUp];
    }

    public function test_sales_automation_uses_compact_kpis_and_phone_cards(): void
    {
        [, $run] = $this->setupData();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Livewire::test(SalesAutomation::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$run])
            ->assertSee('Pilot Sales Customer')
            ->assertSeeHtml('zz-list-page')
            ->assertSeeHtml('zz-sales-automation-page')
            ->assertSeeHtml('zz-sales-run-card')
            ->assertSeeHtml('zz-sales-run-head')
            ->assertDontSee('Draft orders included; revenue requires completed orders')
            ->assertDontSee('Company currency; excludes draft orders')
            ->assertDontSee('Period ratio, not causal attribution')
            ->assertTableActionVisible('review', $run);
    }

    public function test_sales_automation_labels_work_in_bangla(): void
    {
        $this->setupData();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $this->app->setLocale('bn');

        Livewire::test(SalesAutomation::class)
            ->assertOk()
            ->assertSee(__('Sales automation'))
            ->assertSee(__('Customer'))
            ->assertSee(__('Status'))
            ->assertSee(__('Review suggestion'));

        $this->app->setLocale('en');
    }

    public function test_sales_followups_use_compact_rows_and_phone_cards(): void
    {
        [, , $followUp] = $this->setupData();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Livewire::test(SalesFollowUps::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$followUp])
            ->assertSee('Pilot Sales Customer')
            ->assertSeeHtml('zz-list-page')
            ->assertSeeHtml('zz-sales-followups-page')
            ->assertSeeHtml('zz-sales-followup-card')
            ->assertSeeHtml('zz-sales-followup-head')
            ->assertTableActionVisible('inbox', $followUp);
    }

    public function test_sales_followups_labels_work_in_bangla(): void
    {
        $this->setupData();
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $this->app->setLocale('bn');

        Livewire::test(SalesFollowUps::class)
            ->assertOk()
            ->assertSee(__('Sales follow-ups'))
            ->assertSee(__('Customer'))
            ->assertSee(__('Due'))
            ->assertSee(__('Status'));

        $this->app->setLocale('en');
    }

    public function test_sales_ops_layout_is_scoped_to_the_pages(): void
    {
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        foreach (['.zz-sales-automation-page', '.zz-sales-followups-page', '.zz-sales-run-card', '.zz-sales-followup-card'] as $selector) {
            $this->assertStringContainsString($selector, $theme);
        }

        $this->assertMatchesRegularExpression(
            '/\.zz-sales-automation-page \.fi-wi-stats-overview \.fi-section-content\.fi-grid\s*\{[^}]*repeat\(2,/s',
            $theme,
        );
        $this->assertMatchesRegularExpression(
            '/@media \(min-width: 64rem\)\s*\{\s*\.zz-sales-automation-page \.fi-wi-stats-overview \.fi-section-content\.fi-grid\s*\{[^}]*repeat\(5,/s',
            $theme,
        );
        $this->assertMatchesRegularExpression(
            '/\.zz-sales-automation-page \.fi-wi-stats-overview \.fi-section-content\.fi-grid\s*\{[^}]*gap: 0\.5rem !important/s',
            $theme,
        );
    }
}
