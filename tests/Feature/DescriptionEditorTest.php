<?php

namespace Tests\Feature;

use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\Category;
use App\Models\Company;
use App\Models\Product;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * A description field shows as the visual editor, as HTML and as Markdown, and takes a .md or .html file
 * (owner request 2026-11-28). What is saved is always the editor's HTML.
 */
class DescriptionEditorTest extends TestCase
{
    use RefreshDatabase;

    private const ACTIONS = 'zz-editor-description-actions';

    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create([
            'name' => 'Editor Co', 'slug' => 'editor-co', 'invoice_prefix' => 'EDT',
            'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ]);
        app(CompanyContext::class)->set($company);
        $this->withSession(['current_company_id' => $company->getKey()]);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $category = Category::query()->create(['name' => 'Cases', 'slug' => 'cases', 'is_active' => true]);
        $this->product = Product::query()->create([
            'name' => 'Desc Thing', 'category_id' => $category->getKey(), 'sku' => 'DESC-1', 'price' => 100, 'sale_price' => 100,
            'cost_price' => 60, 'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
        ]);
    }

    private function page()
    {
        return Livewire::test(EditProduct::class, ['record' => $this->product->getKey()]);
    }

    public function test_the_description_offers_the_three_views_and_the_import(): void
    {
        $this->page()
            ->assertSee('Visual')
            ->assertSee('HTML')
            ->assertSee('Markdown')
            ->assertSee(__('Import a file'));
    }

    public function test_switching_to_html_shows_the_text_as_html_and_typing_there_changes_the_field(): void
    {
        $this->page()
            ->set('data.description', '<p>Light <strong>case</strong></p>')
            ->callFormComponentAction(self::ACTIONS, 'showDescriptionHtml')
            ->assertSet('data.zz_editor.description.view', 'html')
            ->assertSet('data.zz_editor.description.html', '<p>Light <strong>case</strong></p>')
            ->set('data.zz_editor.description.html', '<h2>New</h2><p>Text</p><script>alert(1)</script>')
            ->call('save')
            ->assertHasNoFormErrors();

        $saved = (string) $this->product->fresh()->description;
        $this->assertStringContainsString('<h2>New</h2>', $saved);
        $this->assertStringContainsString('Text', $saved);
        $this->assertStringNotContainsString('<script', $saved);
        $this->assertStringNotContainsString('alert(1)', $saved);
    }

    public function test_switching_to_markdown_shows_the_text_as_markdown_and_typing_there_changes_the_field(): void
    {
        $this->page()
            ->set('data.description', '<h2>Specs</h2><p>Very <strong>light</strong></p>')
            ->callFormComponentAction(self::ACTIONS, 'showDescriptionMarkdown')
            ->assertSet('data.zz_editor.description.view', 'markdown')
            ->assertSet('data.zz_editor.description.markdown', "## Specs\n\nVery **light**")
            ->set('data.zz_editor.description.markdown', "# Title\n\n- one\n- two")
            ->call('save')
            ->assertHasNoFormErrors();

        $saved = (string) $this->product->fresh()->description;
        $this->assertStringContainsString('<h1>Title</h1>', $saved);
        $this->assertStringContainsString('<li>', $saved);
        $this->assertStringContainsString('one', $saved);
    }

    public function test_the_source_views_are_not_saved_as_fields_of_the_record(): void
    {
        $this->page()
            ->set('data.description', '<p>Plain</p>')
            ->callFormComponentAction(self::ACTIONS, 'showDescriptionMarkdown')
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNotNull($this->product->fresh());
        $this->assertArrayNotHasKey('zz_editor', $this->product->fresh()->getAttributes());
    }

    public function test_a_markdown_file_fills_the_field_and_keeps_its_own_text_in_the_markdown_view(): void
    {
        $markdown = "# Waterproof Case\n\nA **tough** case.\n\n- IP68\n- Slim";

        $this->page()
            ->callFormComponentAction(self::ACTIONS, 'importDescriptionFile', data: [
                'file' => UploadedFile::fake()->createWithContent('spec.md', $markdown),
            ])
            ->assertHasNoFormComponentActionErrors()
            ->assertSet('data.zz_editor.description.view', 'visual')
            ->assertSet('data.zz_editor.description.markdown', $markdown)
            ->call('save')
            ->assertHasNoFormErrors();

        $saved = (string) $this->product->fresh()->description;
        $this->assertStringContainsString('<h1>Waterproof Case</h1>', $saved);
        $this->assertStringContainsString('<strong>tough</strong>', $saved);
        $this->assertStringContainsString('IP68', $saved);
    }

    public function test_an_html_file_fills_the_field_without_its_scripts_and_styles(): void
    {
        $html = '<html><head><style>p{color:red}</style></head><body><h2>Specs</h2><p>Light and <strong>strong</strong>.</p><script>alert(1)</script></body></html>';

        $this->page()
            ->callFormComponentAction(self::ACTIONS, 'importDescriptionFile', data: [
                'file' => UploadedFile::fake()->createWithContent('spec.html', $html),
            ])
            ->assertHasNoFormComponentActionErrors()
            ->call('save')
            ->assertHasNoFormErrors();

        $saved = (string) $this->product->fresh()->description;
        $this->assertStringContainsString('<h2>Specs</h2>', $saved);
        $this->assertStringNotContainsString('<script', $saved);
        $this->assertStringNotContainsString('color:red', $saved);
    }

    public function test_a_file_that_is_not_markdown_or_html_is_refused(): void
    {
        $this->page()
            ->callFormComponentAction(self::ACTIONS, 'importDescriptionFile', data: [
                'file' => UploadedFile::fake()->createWithContent('payload.php', '<?php echo 1;'),
            ])
            ->assertHasFormComponentActionErrors(['file']);

        $this->assertSame('', trim((string) $this->product->fresh()->description));
    }
}
