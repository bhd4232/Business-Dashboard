<?php

namespace Tests\Feature;

use App\Filament\Pages\AgentDesk;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Livewire\Livewire;
use Tests\TestCase;

/** Agent Desk pilot: compact instruction/test/version cards without changing the AI workflow. */
class AgentDeskPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_desk_uses_the_compact_editor_test_and_version_cards(): void
    {
        $company = Company::query()->create([
            'name' => 'Agent Desk Pilot Co',
            'slug' => 'agent-desk-pilot-co',
            'invoice_prefix' => 'ADP',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Livewire::test(AgentDesk::class)
            ->assertOk()
            ->assertSee(__('Instructions for the sales agent'))
            ->assertSee(__('Test chat'))
            ->assertSee(__('Versions'))
            ->assertSee(__('Save draft'))
            ->assertSeeHtml('zz-agent-page')
            ->assertSeeHtml('zz-agent-grid')
            ->assertSeeHtml('zz-agent-fields')
            ->assertSeeHtml('zz-agent-test-chat')
            ->assertSeeHtml('zz-agent-version')
            ->assertSeeHtml('zz-agent-version-actions')
            ->assertSeeHtml('fi-info-tip');
    }

    public function test_agent_desk_labels_and_hints_follow_the_bangla_language_and_info_icons(): void
    {
        $company = Company::query()->create([
            'name' => 'Agent Desk Bangla Co',
            'slug' => 'agent-desk-bangla-co',
            'invoice_prefix' => 'ADB',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $this->app->setLocale('bn');

        Livewire::test(AgentDesk::class)
            ->assertOk()
            ->assertSee(__('Agent Desk'))
            ->assertSee(__('Instructions for the sales agent'))
            ->assertSee(__('Test chat'))
            ->assertSee(__('Versions'))
            ->assertSee(__('Save draft'));

        $this->app->setLocale('en');
    }

    public function test_agent_desk_layout_and_hint_markup_stay_scoped_to_the_page(): void
    {
        $view = File::get(resource_path('views/filament/pages/agent-desk.blade.php'));
        $theme = File::get(resource_path('css/filament/admin/theme.css'));

        $this->assertStringContainsString('class="zz-agent-page"', $view);
        $this->assertStringNotContainsString('<p class="mb-1 text-xs text-gray-500 dark:text-gray-400">{{ $block[\'hint\'] }}</p>', $view);
        $this->assertStringContainsString('<x-info-tip :text="$block[\'hint\']" />', $view);
        $this->assertStringContainsString('.zz-agent-grid {', $theme);
        $this->assertStringContainsString('grid-template-columns: minmax(0, 7fr) minmax(21rem, 5fr);', $theme);
        $this->assertStringContainsString('.zz-agent-transcript {', $theme);
        $this->assertStringContainsString('.zz-agent-version {', $theme);
        $this->assertStringContainsString('.zz-agent-test-controls > .fi-btn {', $theme);
    }
}
