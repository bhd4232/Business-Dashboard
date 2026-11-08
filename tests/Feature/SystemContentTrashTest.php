<?php

namespace Tests\Feature;

use App\Filament\Resources\AgreementTemplates\AgreementTemplateResource;
use App\Filament\Resources\AgreementTemplates\Pages\EditAgreementTemplate;
use App\Filament\Resources\AgreementTemplates\Pages\TrashedAgreementTemplates;
use App\Filament\Resources\DocumentationArticles\DocumentationArticleResource;
use App\Filament\Resources\DocumentationArticles\Pages\CreateDocumentationArticle;
use App\Filament\Resources\DocumentationArticles\Pages\EditDocumentationArticle;
use App\Filament\Resources\DocumentationArticles\Pages\TrashedDocumentationArticles;
use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use App\Filament\Resources\KnowledgeDocuments\Pages\EditKnowledgeDocument;
use App\Filament\Resources\KnowledgeDocuments\Pages\TrashedKnowledgeDocuments;
use App\Filament\Resources\MetaAdAccounts\MetaAdAccountResource;
use App\Filament\Resources\MetaAdAccounts\Pages\ListMetaAdAccounts;
use App\Filament\Resources\MetaAdAccounts\Pages\TrashedMetaAdAccounts;
use App\Models\AgreementTemplate;
use App\Models\DocumentationArticle;
use App\Models\DocumentationCategory;
use App\Models\KnowledgeDocument;
use App\Models\MetaAdAccount;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\Crm\KnowledgeBaseService;
use App\Support\TypeToConfirmDelete;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Owner request 2026-11-01, phase T7a of docs/delete-and-trash-plan.md:
 * documentation articles, knowledge-base documents, Meta ad accounts and draft
 * agreement templates go to Trash when deleted and can be restored or deleted
 * permanently.
 */
class SystemContentTrashTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $company = $this->admin->defaultCompany();
        app(CompanyContext::class)->set($company);
        $this->session(['current_company_id' => $company->getKey()]);
    }

    /** @return array<string, array{0: class-string, 1: class-string, 2: string}> */
    public static function trashedResources(): array
    {
        return [
            'articles' => [DocumentationArticleResource::class, DocumentationArticle::class, 'documentation_articles'],
            'knowledge documents' => [KnowledgeDocumentResource::class, KnowledgeDocument::class, 'knowledge_documents'],
            'meta ad accounts' => [MetaAdAccountResource::class, MetaAdAccount::class, 'meta_ad_accounts'],
            'agreement templates' => [AgreementTemplateResource::class, AgreementTemplate::class, 'agreement_templates'],
        ];
    }

    #[DataProvider('trashedResources')]
    public function test_every_system_content_model_has_a_trash(string $resource, string $model, string $table): void
    {
        $this->actingAs($this->admin);

        $this->assertTrue(Schema::hasColumn($table, 'deleted_at'));
        $this->assertTrue(TypeToConfirmDelete::usesSoftDeletes($model));
        $this->assertTrue($resource::hasPage('trash'));
        $this->assertTrue($resource::canRestoreAny());
        $this->assertTrue($resource::canForceDeleteAny());
    }

    /** @return array<string, array{0: class-string}> */
    public static function resourcesOnlyManagersMayDeleteFrom(): array
    {
        return [
            'articles' => [DocumentationArticleResource::class],
            'meta ad accounts' => [MetaAdAccountResource::class],
            'agreement templates' => [AgreementTemplateResource::class],
            'knowledge documents' => [KnowledgeDocumentResource::class],
        ];
    }

    #[DataProvider('resourcesOnlyManagersMayDeleteFrom')]
    public function test_someone_without_the_permission_cannot_use_the_trash(string $resource): void
    {
        // Sales staff may manage the CRM (so the knowledge base) but not settings, marketing or investments.
        $staff = User::factory()->create(['role' => $resource === KnowledgeDocumentResource::class ? 'inventory_staff' : 'sales_staff', 'is_active' => true]);

        $this->actingAs($staff);

        if ($resource === KnowledgeDocumentResource::class) {
            // The knowledge base is for people who may manage the CRM; the screen itself, and so its Trash, is closed to others.
            $this->assertFalse($resource::canAccess());
            $this->assertFalse(TrashedKnowledgeDocuments::canAccess());

            return;
        }

        $this->assertFalse($resource::canDeleteAny());
        $this->assertFalse($resource::canRestoreAny());
        $this->assertFalse($resource::canForceDeleteAny());
    }

    public function test_an_article_in_trash_leaves_the_documentation_and_the_public_guide_and_comes_back_on_restore(): void
    {
        $category = DocumentationCategory::query()->create(['name' => 'Orders', 'slug' => 'orders', 'sort_order' => 1]);
        $article = DocumentationArticle::query()->create([
            'documentation_category_id' => $category->getKey(),
            'title' => 'Place an order',
            'slug' => 'place-an-order',
            'content' => '<p>Step 1</p>',
            'is_published' => true,
            'is_public' => true,
        ]);

        $this->get(route('guides.show', ['orders', 'place-an-order']))->assertOk();

        Livewire::actingAs($this->admin)
            ->test(EditDocumentationArticle::class, ['record' => $article->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'Wrong name'])
            ->assertHasActionErrors(['confirmation']);

        $this->assertNotSoftDeleted($article);

        Livewire::actingAs($this->admin)
            ->test(EditDocumentationArticle::class, ['record' => $article->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'Place an order'])
            ->assertHasNoActionErrors();

        $this->assertSoftDeleted($article);
        $this->get(route('guides.show', ['orders', 'place-an-order']))->assertNotFound();
        $this->assertSame(0, $category->fresh()->articles()->count());

        Livewire::actingAs($this->admin)
            ->test(TrashedDocumentationArticles::class)
            ->assertCanSeeTableRecords([$article])
            ->callTableAction('restore', $article)
            ->assertHasNoTableActionErrors();

        $this->assertNotSoftDeleted($article);
        $this->get(route('guides.show', ['orders', 'place-an-order']))->assertOk();
    }

    public function test_an_article_in_trash_keeps_its_slug_and_is_deleted_permanently_only_by_name(): void
    {
        $category = DocumentationCategory::query()->create(['name' => 'Orders', 'slug' => 'orders', 'sort_order' => 1]);
        $article = DocumentationArticle::query()->create([
            'documentation_category_id' => $category->getKey(),
            'title' => 'Place an order',
            'slug' => 'place-an-order',
            'content' => '<p>Step 1</p>',
        ]);
        $article->delete();

        Livewire::actingAs($this->admin)
            ->test(CreateDocumentationArticle::class)
            ->fillForm([
                'documentation_category_id' => $category->getKey(),
                'title' => 'Place an order again',
                'slug' => 'place-an-order',
                'content' => '<p>Step 1</p>',
            ])
            ->call('create')
            ->assertHasFormErrors(['slug']);

        Livewire::actingAs($this->admin)
            ->test(TrashedDocumentationArticles::class)
            ->callTableAction('forceDelete', $article, data: ['confirmation' => 'wrong'])
            ->assertHasTableActionErrors(['confirmation']);

        $this->assertSoftDeleted($article);

        Livewire::actingAs($this->admin)
            ->test(TrashedDocumentationArticles::class)
            ->callTableAction('forceDelete', $article, data: ['confirmation' => 'Place an order'])
            ->assertHasNoTableActionErrors();

        $this->assertModelMissing($article);
    }

    public function test_a_knowledge_document_in_trash_is_not_found_by_the_ai_and_is_found_again_after_restore(): void
    {
        $company = $this->admin->defaultCompany();
        $document = KnowledgeDocument::query()->create([
            'title' => 'Warranty policy',
            'content' => 'Every phone has a warranty of twelve months from the day of delivery.',
            'is_active' => true,
        ]);
        $search = fn (): array => app(KnowledgeBaseService::class)->search((int) $company->getKey(), 'How long is the warranty of a phone?');

        $this->assertNotSame([], $search());

        Livewire::actingAs($this->admin)
            ->test(EditKnowledgeDocument::class, ['record' => $document->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'Warranty policy'])
            ->assertHasNoActionErrors();

        $this->assertSoftDeleted($document);
        $this->assertSame([], $search());

        Livewire::actingAs($this->admin)
            ->test(TrashedKnowledgeDocuments::class)
            ->assertCanSeeTableRecords([$document])
            ->callTableAction('restore', $document)
            ->assertHasNoTableActionErrors();

        $this->assertNotSoftDeleted($document);
        $this->assertNotSame([], $search());
    }

    public function test_a_meta_ad_account_in_trash_is_not_synced_and_a_restore_never_makes_a_second_default(): void
    {
        $first = $this->metaAccount('Main account', true);

        // Ad accounts are deleted from the list (bulk), which asks for the word DELETE.
        Livewire::actingAs($this->admin)
            ->test(ListMetaAdAccounts::class)
            ->callTableBulkAction('delete', [$first], data: ['confirmation' => 'DELETE'])
            ->assertHasNoTableActionErrors();

        $this->assertSoftDeleted($first);
        $this->assertSame(0, MetaAdAccount::query()->count());

        // The nightly sync skips an account in Trash: nothing is sent to Meta.
        Http::fake();
        $this->artisan('meta-ads:sync')->assertSuccessful();
        Http::assertNothingSent();

        // Another account becomes the default while the first is in Trash...
        $second = $this->metaAccount('Second account', true);
        $this->assertTrue($second->fresh()->is_default);

        // ...so the restored one comes back as an ordinary account.
        Livewire::actingAs($this->admin)
            ->test(TrashedMetaAdAccounts::class)
            ->assertCanSeeTableRecords([$first])
            ->callTableAction('restore', $first)
            ->assertHasNoTableActionErrors();

        $this->assertNotSoftDeleted($first);
        $this->assertSame(1, MetaAdAccount::query()->where('is_default', true)->count());
        $this->assertTrue($second->fresh()->is_default);
        $this->assertFalse($first->fresh()->is_default);
    }

    public function test_a_draft_agreement_goes_to_trash_and_its_version_number_stays_reserved(): void
    {
        $company = $this->admin->defaultCompany();
        $draft = AgreementTemplate::query()->create([
            'company_id' => $company->getKey(),
            'kind' => AgreementTemplate::KIND_INVESTOR,
            'title' => 'Investor deed',
            'body' => 'Terms',
            'created_by' => $this->admin->getKey(),
        ]);
        $this->assertSame(1, $draft->version);

        Livewire::actingAs($this->admin)
            ->test(EditAgreementTemplate::class, ['record' => $draft->getRouteKey()])
            ->callAction('delete', data: ['confirmation' => 'Investor deed'])
            ->assertHasNoActionErrors();

        $this->assertSoftDeleted($draft);

        // A new draft does not reuse version 1.
        $next = AgreementTemplate::query()->create([
            'company_id' => $company->getKey(),
            'kind' => AgreementTemplate::KIND_INVESTOR,
            'title' => 'Investor deed',
            'body' => 'Terms v2',
            'created_by' => $this->admin->getKey(),
        ]);
        $this->assertSame(2, $next->version);

        Livewire::actingAs($this->admin)
            ->test(TrashedAgreementTemplates::class)
            ->assertCanSeeTableRecords([$draft])
            ->assertCanNotSeeTableRecords([$next])
            ->callTableAction('restore', $draft)
            ->assertHasNoTableActionErrors();

        $this->assertNotSoftDeleted($draft);
        $this->assertSame(1, $draft->fresh()->version);
    }

    public function test_a_published_agreement_can_neither_be_deleted_nor_reach_trash(): void
    {
        $company = $this->admin->defaultCompany();
        $published = AgreementTemplate::query()->create([
            'company_id' => $company->getKey(),
            'kind' => AgreementTemplate::KIND_INVESTOR,
            'title' => 'Investor deed',
            'body' => 'Terms',
            'created_by' => $this->admin->getKey(),
        ]);
        $published->forceFill(['published_at' => now(), 'published_by' => $this->admin->getKey()])->saveQuietly();

        $this->actingAs($this->admin);
        $this->assertFalse(AgreementTemplateResource::canDelete($published->fresh()));

        $this->expectException(ValidationException::class);
        $published->fresh()->delete();
    }

    public function test_knowledge_documents_and_articles_need_the_content_delete_permission(): void
    {
        $this->assertArrayHasKey('content.delete', User::CUSTOM_PERMISSION_OPTIONS);

        foreach (User::ROLE_PERMISSIONS as $role => $permissions) {
            $this->assertSame($role === 'super_admin', in_array('content.delete', $permissions, true) || in_array('*', $permissions, true), $role);
        }

        $document = KnowledgeDocument::query()->create(['title' => 'Returns', 'content' => 'Seven days.']);
        $category = DocumentationCategory::query()->create(['name' => 'Perm', 'slug' => 'perm', 'sort_order' => 1]);
        $article = DocumentationArticle::query()->create(['documentation_category_id' => $category->getKey(), 'title' => 'Perm article', 'slug' => 'perm-article', 'content' => 'x']);

        // A manager runs the CRM (so the knowledge base) but was never given content.delete.
        $manager = User::factory()->create(['role' => 'manager', 'is_active' => true]);
        $this->actingAs($manager);
        $this->assertTrue(KnowledgeDocumentResource::canAccess());
        $this->assertFalse($manager->can('delete', $document));
        $this->assertFalse(KnowledgeDocumentResource::canDeleteAny());
        $this->assertFalse(TrashedKnowledgeDocuments::canAccess());

        // Someone who manages Settings (and so the articles) is not given it either.
        UserRole::query()->create(['name' => 'Settings only', 'slug' => 'settings_only', 'permissions' => ['settings.manage'], 'is_active' => true]);
        $settings = User::factory()->create(['role' => 'settings_only', 'is_active' => true]);
        $this->actingAs($settings);
        $this->assertTrue(DocumentationArticleResource::canViewAny());
        $this->assertFalse($settings->can('delete', $article));
        $this->assertFalse(DocumentationArticleResource::canDeleteAny());
        $this->assertFalse(TrashedDocumentationArticles::canAccess());

        // Ticked on a role, the permission opens delete, restore, delete permanently and the Trash.
        UserRole::query()->create(['name' => 'Content cleaner', 'slug' => 'content_cleaner', 'permissions' => ['crm.manage', 'settings.manage', 'content.delete'], 'is_active' => true]);
        $cleaner = User::factory()->create(['role' => 'content_cleaner', 'is_active' => true]);
        $this->actingAs($cleaner);

        foreach (['delete', 'restore', 'forceDelete'] as $ability) {
            $this->assertTrue($cleaner->can($ability, $document), "{$ability} document");
            $this->assertTrue($cleaner->can($ability, $article), "{$ability} article");
        }

        $this->assertTrue($cleaner->canDeleteContentRecords());
        $this->assertTrue(TrashedKnowledgeDocuments::canAccess());
        $this->assertTrue(TrashedDocumentationArticles::canAccess());
    }

    private function metaAccount(string $name, bool $default): MetaAdAccount
    {
        return MetaAdAccount::query()->create([
            'name' => $name,
            'credentials' => ['access_token' => 'token', 'ad_account_id' => '123456789'],
            'is_active' => true,
            'is_default' => $default,
        ]);
    }
}
