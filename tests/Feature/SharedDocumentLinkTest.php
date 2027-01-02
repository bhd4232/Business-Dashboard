<?php

namespace Tests\Feature;

use App\Filament\Resources\SharedDocuments\Pages\CreateSharedDocument;
use App\Filament\Resources\SharedDocuments\Pages\EditSharedDocument;
use App\Filament\Resources\SharedDocuments\Pages\ListSharedDocuments;
use App\Filament\Resources\SharedDocuments\Pages\TrashedSharedDocuments;
use App\Filament\Resources\SharedDocuments\SharedDocumentResource;
use App\Models\Company;
use App\Models\SharedDocument;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Owner (2027-01-02): upload a PDF in the dashboard and send one link that never
 * changes; whoever gets the link reads the file without signing in.
 */
class SharedDocumentLinkTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private User $owner;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config(['app.url' => 'https://erp.example.test']);

        $this->company = Company::query()->create([
            'name' => 'Paper Co', 'slug' => 'paper-co', 'domain' => 'paper.example.test',
            'invoice_prefix' => 'PPR', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($this->company);
        $this->owner = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($this->owner);
        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    public function test_the_uploaded_pdf_opens_by_its_link_without_signing_in(): void
    {
        $document = $this->upload('চুক্তিপত্র', $this->pdf('চুক্তিপত্র.pdf', 'first'));

        $this->assertSame($this->company->id, $document->company_id);
        $this->assertSame('চুক্তিপত্র.pdf', $document->original_name);
        $this->assertSame('https://erp.example.test/d/'.$document->token, $document->shareUrl());
        $this->assertSame(32, strlen($document->token));
        Storage::disk('local')->assertExists($document->file_path);

        $response = $this->visit($document)->assertOk();

        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('noindex', (string) $response->headers->get('X-Robots-Tag'));
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->assertStringNotContainsString('object-src', (string) $response->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('first', $response->streamedContent());
    }

    public function test_a_new_file_is_shown_at_the_same_link(): void
    {
        $document = $this->upload('Agreement', $this->pdf('old.pdf', 'first'));
        $link = $document->shareUrl();

        $page = Livewire::test(EditSharedDocument::class, ['record' => $document->getKey()])
            ->assertFormSet(['share_link' => $link, 'title' => 'Agreement']);
        $page->set('data.file_path', [])
            ->fillForm(['title' => 'Agreement 2027', 'file_path' => $this->pdf('new.pdf', 'second')])
            ->call('save')
            ->assertHasNoFormErrors();

        $document->refresh();
        $this->assertSame($link, $document->shareUrl());
        $this->assertSame('new.pdf', $document->original_name);
        $this->assertStringContainsString('second', $this->visit($document)->assertOk()->streamedContent());
    }

    public function test_the_link_stops_while_off_or_in_trash_and_comes_back_the_same(): void
    {
        $document = $this->upload('Agreement', $this->pdf('a.pdf', 'first'));
        $link = $document->shareUrl();

        $document->update(['is_active' => false]);
        $this->visit($document)->assertNotFound();

        $document->update(['is_active' => true]);
        $this->visit($document)->assertOk();

        Livewire::test(ListSharedDocuments::class)
            ->callTableAction('edit', $document)
            ->assertHasNoErrors();
        Livewire::test(EditSharedDocument::class, ['record' => $document->getKey()])
            ->callAction('delete', data: ['confirmation' => 'Agreement']);

        $this->assertSoftDeleted($document);
        $this->visit($document)->assertNotFound();

        Livewire::test(TrashedSharedDocuments::class)->callTableAction('restore', $document->getKey());

        $this->assertSame($link, $document->fresh()->shareUrl());
        $this->visit($document)->assertOk();
        $this->get('/d/'.str_repeat('a', 32))->assertNotFound();
    }

    public function test_staff_find_a_document_and_print_it_even_while_its_link_is_off(): void
    {
        $agreement = $this->upload('চুক্তিপত্র', $this->pdf('mudaraba.pdf', 'first'));
        $other = $this->upload('Price list', $this->pdf('prices.pdf', 'second'));
        $agreement->update(['is_active' => false]);
        $file = route('shared-documents.file', ['document' => $agreement->id]);

        // Found by its title or by the name of the uploaded file, with a Print button.
        Livewire::test(ListSharedDocuments::class)
            ->searchTable('চুক্তি')->assertCanSeeTableRecords([$agreement])->assertCanNotSeeTableRecords([$other])
            ->searchTable('prices')->assertCanSeeTableRecords([$other])->assertCanNotSeeTableRecords([$agreement])
            ->searchTable(null)
            ->assertTableActionVisible('print', $agreement)
            ->assertSee('shared-documents', false);
        Livewire::test(EditSharedDocument::class, ['record' => $agreement->getKey()])->assertActionVisible('print');

        // With the company selected, as on the staff member's screen.
        $this->withSession(['current_company_id' => $this->company->id]);
        $response = $this->get($file)->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('inline', (string) $response->headers->get('Content-Disposition'));
        $this->assertStringContainsString('first', $response->streamedContent());

        // The button is written into an HTML attribute: no double quote may be in it.
        $this->assertStringNotContainsString('"', \App\Support\PdfPrint::script($file));

        // Staff of the same company, without the settings permission.
        $accountant = User::factory()->create(['role' => 'accountant', 'is_active' => true]);
        $accountant->companies()->attach($this->company->id);
        $this->actingAs($accountant)->get($file)->assertForbidden();
        auth()->logout();
        $this->assertNotSame(200, $this->get($file)->getStatusCode());
    }

    public function test_only_a_pdf_is_accepted(): void
    {
        Livewire::test(CreateSharedDocument::class)
            ->fillForm(['title' => 'Page', 'file_path' => UploadedFile::fake()->createWithContent('page.html', '<script>alert(1)</script>')])
            ->call('create')
            ->assertHasFormErrors(['file_path']);

        $this->assertSame(0, SharedDocument::query()->count());
    }

    public function test_staff_without_the_settings_permission_cannot_open_or_delete_shared_documents(): void
    {
        $document = $this->upload('Agreement', $this->pdf('a.pdf', 'first'));
        $staff = User::factory()->create(['role' => 'accountant', 'is_active' => true]);
        $this->actingAs($staff);

        $this->assertFalse(SharedDocumentResource::canViewAny());
        $this->assertFalse(SharedDocumentResource::canCreate());
        $this->assertFalse(SharedDocumentResource::canDelete($document));
        $this->assertFalse(SharedDocumentResource::canRestore($document));
    }

    private function upload(string $title, UploadedFile $file): SharedDocument
    {
        Livewire::test(CreateSharedDocument::class)
            ->fillForm(['title' => $title, 'file_path' => $file])
            ->call('create')
            ->assertHasNoFormErrors();

        return SharedDocument::query()->latest('id')->firstOrFail();
    }

    /** As a visitor: signed out, and with no company chosen. */
    private function visit(SharedDocument $document): \Illuminate\Testing\TestResponse
    {
        auth()->logout();
        app(CompanyContext::class)->clear();

        $response = $this->get('/d/'.$document->token);

        app(CompanyContext::class)->set($this->company);
        $this->actingAs($this->owner);

        return $response;
    }

    private function pdf(string $name, string $text): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n% {$text}\n1 0 obj << /Type /Catalog >> endobj\ntrailer << >>\n%%EOF\n")->mimeType('application/pdf');
    }
}
