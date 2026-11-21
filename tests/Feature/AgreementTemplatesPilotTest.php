<?php

namespace Tests\Feature;

use App\Filament\Resources\AgreementTemplates\Pages\CreateAgreementTemplate;
use App\Filament\Resources\AgreementTemplates\Pages\ListAgreementTemplates;
use App\Filament\Resources\AgreementTemplates\Pages\TrashedAgreementTemplates;
use App\Models\AgreementTemplate;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class AgreementTemplatesPilotTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = Company::query()->create([
            'name' => 'Agreement Pilot Co',
            'slug' => 'agreement-pilot-'.uniqid(),
            'invoice_prefix' => 'APC'.random_int(100, 999),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
    }

    public function test_the_agreement_list_uses_compact_rows_and_phone_cards(): void
    {
        $draft = $this->template('Investor agreement', 'Mudarabah deed');

        Livewire::test(ListAgreementTemplates::class)
            ->assertOk()
            ->assertSeeHtml('zz-list-page')
            ->assertSeeHtml('zz-agreement-card')
            ->assertSee('Investor agreement')
            ->assertSee('Version 1')
            ->assertSee('Draft')
            ->assertCanSeeTableRecords([$draft]);
    }

    public function test_the_create_form_and_publish_action_use_the_compact_layer(): void
    {
        Livewire::test(CreateAgreementTemplate::class)
            ->assertOk()
            ->assertSeeHtml('zz-pf-card')
            ->assertSee('Agreement text');

        $draft = $this->template('Investor deed', 'Terms');

        Livewire::test(ListAgreementTemplates::class)
            ->callTableAction('publish', $draft)
            ->assertHasNoTableActionErrors();

        $this->assertTrue($draft->fresh()->isPublished());
    }

    public function test_the_trash_card_shows_when_the_draft_was_discarded(): void
    {
        $draft = $this->template('Investor deed', 'Terms');
        $draft->delete();

        Livewire::test(TrashedAgreementTemplates::class)
            ->assertOk()
            ->assertSeeHtml('zz-list-page')
            ->assertSee('Moved to trash at')
            ->assertCanSeeTableRecords([$draft]);
    }

    private function template(string $title, string $body): AgreementTemplate
    {
        return AgreementTemplate::query()->create([
            'company_id' => $this->company->id,
            'kind' => AgreementTemplate::KIND_INVESTOR,
            'title' => $title,
            'body' => $body,
            'created_by' => auth()->id(),
        ]);
    }
}
