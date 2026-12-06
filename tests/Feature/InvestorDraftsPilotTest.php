<?php

namespace Tests\Feature;

use App\Filament\Resources\InvestorDrafts\Pages\EditInvestorDraft;
use App\Filament\Resources\InvestorDrafts\Pages\ListInvestorDrafts;
use App\Filament\Resources\InvestorDrafts\Pages\TrashedInvestorDrafts;
use App\Models\Company;
use App\Models\InvestmentProject;
use App\Models\InvestorDraft;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class InvestorDraftsPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Draft Pilot Co',
            'slug' => 'draft-pilot-'.uniqid(),
            'invoice_prefix' => 'DPC'.random_int(100, 999),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->admin);
    }

    public function test_the_draft_list_uses_compact_rows_and_phone_cards(): void
    {
        $draft = $this->draft([
            'name' => 'Shahana Akter',
            'phone' => '01887654321',
            'nid_number' => '1989123456789',
        ]);

        Livewire::test(ListInvestorDrafts::class)
            ->assertOk()
            ->assertSeeHtml('zz-list-page')
            ->assertSeeHtml('zz-draft-card')
            ->assertSee('Shahana Akter')
            ->assertSee('Ready to confirm')
            ->searchTable('01887654321')
            ->assertCanSeeTableRecords([$draft]);
    }

    public function test_the_review_page_uses_the_compact_form_and_save_actions(): void
    {
        $draft = $this->draft([
            'name' => 'Shahana Akter',
            'phone' => '01887654321',
            'nid_number' => '1989123456789',
            'guardian_name' => 'Abdul Malek',
        ]);

        Livewire::test(EditInvestorDraft::class, ['record' => $draft->getRouteKey()])
            ->assertOk()
            ->assertSeeHtml('zz-draft-page')
            ->assertSeeHtml('zz-pf-card')
            ->assertSee('Review investor draft')
            ->assertSee('Investor Identity')
            ->assertSee('Save &amp; confirm', false);
    }

    public function test_the_trash_page_uses_the_shared_list_layout(): void
    {
        $draft = $this->draft([
            'name' => 'Discarded Draft',
            'phone' => '01987654321',
        ]);
        $draft->delete();

        Livewire::test(TrashedInvestorDrafts::class)
            ->assertOk()
            ->assertSeeHtml('zz-list-page')
            ->assertSee('Moved to trash at')
            ->assertCanSeeTableRecords([$draft]);
    }

    public function test_the_header_save_draft_action_saves_the_review_changes(): void
    {
        $draft = $this->draft([
            'name' => 'Shahana Akter',
            'phone' => '01887654321',
            'nid_number' => '1989123456789',
        ]);

        Livewire::test(EditInvestorDraft::class, ['record' => $draft->getRouteKey()])
            ->fillForm(['guardian_name' => 'Abdul Malek'])
            ->callAction('saveDraftHeader')
            ->assertHasNoActionErrors();

        $this->assertSame('Abdul Malek', $draft->fresh()->guardian_name);
    }

    private function draft(array $attributes): InvestorDraft
    {
        $project = InvestmentProject::query()->create([
            'company_id' => $this->company->id,
            'project_code' => 'DRAFT-P-1',
            'name' => 'Draft Pilot Project',
            'duration_type' => 'custom_days',
            'trade_cycle_days' => 60,
            'start_date' => now()->toDateString(),
            'status' => 'open',
            'target_amount' => 1000000,
            'investor_share_percent' => 40,
            'channel_partner_share_percent' => 10,
            'company_share_percent' => 50,
        ]);

        return InvestorDraft::query()->create([
            'company_id' => $this->company->id,
            'batch_id' => 'pilot',
            'source' => InvestorDraft::SOURCE_TEXT,
            'project_id' => $project->id,
            'investment_amount' => 100000,
            'payment_method' => 'cash',
            'invested_at' => now()->toDateString(),
            ...$attributes,
        ]);
    }
}
