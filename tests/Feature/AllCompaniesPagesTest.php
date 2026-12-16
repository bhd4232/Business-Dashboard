<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * QA matrix: All Companies (super admin). Pages tied to one company must
 * render a clear "select a company first" state instead of a server error
 * or an unusable form.
 */
class AllCompaniesPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_agent_desk_and_support_chat_settings_prompt_for_a_company_in_all_companies(): void
    {
        Company::query()->create([
            'name' => 'All Companies QA Co',
            'slug' => 'all-companies-qa-co',
            'invoice_prefix' => 'ACQ',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $session = [
            'current_company_id' => 'all',
            'current_company_selection_explicit' => true,
        ];

        $this->actingAs($admin)->withSession($session)
            ->get('/admin/crm/agent-desk')
            ->assertOk()
            ->assertSee('Select a company first')
            ->assertSee('Choose a company first: the sales agent belongs to one company.')
            ->assertDontSee('Save draft')
            ->assertDontSee('Publish these instructions?');

        $this->actingAs($admin)->withSession($session)
            ->get('/admin/crm/support-chat-settings')
            ->assertOk()
            ->assertSee('Select a company first')
            ->assertSee('Choose a company first: support chat settings belong to one company.')
            ->assertDontSee('Show the support chat button here');
    }
}
