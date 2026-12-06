<?php

namespace Tests\Feature;

use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use App\Models\Company;
use App\Models\KnowledgeDocument;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class KnowledgeDocumentsPilotTest extends TestCase
{
    use RefreshDatabase;

    public function test_knowledge_documents_list_form_and_trash_use_the_compact_cards(): void
    {
        $this->withoutVite();

        $company = Company::query()->create([
            'name' => 'Knowledge Pilot Co',
            'slug' => 'knowledge-pilot-co',
            'invoice_prefix' => 'KPC',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);

        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin)->withSession(['current_company_id' => $company->getKey()]);

        $document = KnowledgeDocument::query()->create([
            'company_id' => $company->getKey(),
            'title' => 'Return policy',
            'content' => "# Returns\nProducts can be returned within seven days.",
            'source_file' => 'return-policy.md',
            'is_active' => true,
        ]);

        $this->get(KnowledgeDocumentResource::getUrl('index'))
            ->assertOk()
            ->assertSee(__('Knowledge base'))
            ->assertSee('Return policy')
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-knowledge-card', false)
            ->assertSee(__('New knowledge document'));

        $this->get(KnowledgeDocumentResource::getUrl('create'))
            ->assertOk()
            ->assertSee(__('New knowledge document'))
            ->assertSee('zz-pv zz-pf-card', false);

        $this->get(KnowledgeDocumentResource::getUrl('edit', ['record' => $document]))
            ->assertOk()
            ->assertSee(__('Save changes'))
            ->assertSee('zz-pv zz-pf-card', false);

        $document->delete();

        $this->get(KnowledgeDocumentResource::getUrl('trash'))
            ->assertOk()
            ->assertSee('zz-list-page', false)
            ->assertSee('zz-knowledge-card', false)
            ->assertSee(__('Restore'));
    }
}
