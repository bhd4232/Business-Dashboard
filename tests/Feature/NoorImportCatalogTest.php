<?php

namespace Tests\Feature;

use App\Jobs\DispatchWebsiteWebhookJob;
use App\Models\Category;
use App\Models\Company;
use App\Models\ImportRecord;
use App\Models\Product;
use App\Models\ProductDocument;
use App\Models\ProductReview;
use App\Models\ProductSpec;
use App\Models\StockMovement;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\NoorImport\ExportFile;
use App\Services\NoorImport\ImportReport;
use App\Services\NoorImport\MoqText;
use App\Services\NoorImport\NoorImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Step 6b: the import of the Noor Solar website's catalogue (categories, products with pictures, specifications and
 * documents, and product reviews) from the export folder (tests/fixtures/noor-export).
 *
 * The fixture's products: Jinko 620W (real, featured, one picture, one spec, a plain datasheet address), Demo Inverter
 * (demo flag), Longi 550W (incoming, no price but "show price", unreadable MOQ, one missing picture, an outside
 * picture, a blank spec, four document addresses of which two are ignored), Growatt 10 kW (same model number as
 * Jinko, unknown stock status, hidden, inactive) and "ERP linked panel" (old ERP link ERP-100, Bangla MOQ).
 */
class NoorImportCatalogTest extends TestCase
{
    use RefreshDatabase;

    private const PARTS = ['category', 'product', 'product_review'];

    protected Company $company;

    /** @var list<string> */
    protected array $folders = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        $this->company = $this->makeCompany('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);
    }

    protected function tearDown(): void
    {
        foreach ($this->folders as $folder) {
            File::deleteDirectory($folder);
        }

        parent::tearDown();
    }

    // ------------------------------------------------------------ MOQ text

    #[DataProvider('moqTexts')]
    public function test_the_minimum_order_is_read_only_when_it_is_a_plain_quantity(?string $text, ?int $expected): void
    {
        $this->assertSame($expected, MoqText::read($text));
    }

    /** @return array<string, array{0: ?string, 1: ?int}> */
    public static function moqTexts(): array
    {
        return [
            'number and pcs' => ['10 pcs', 10],
            'number only' => ['25', 25],
            'minimum word' => ['Min. 5 sets', 5],
            'minimum order word' => ['Minimum order: 12 panels', 12],
            'bangla digits and unit' => ['১০ পিস', 10],
            'thousands comma' => ['1,000 pcs', 1000],
            'a range reads as its lower end' => ['10-50 pcs', 10],
            'a plus sign' => ['100+ pcs', 100],
            'upper case' => ['20 PCS', 20],
            'a container is not a count' => ['1 container (400 pcs)', null],
            'a size is not a count' => ['20ft container', null],
            'words only' => ['On request', null],
            'two lists of numbers' => ['10, 20', null],
            'zero' => ['0 pcs', null],
            'too large for the column' => ['99999999999 pcs', null],
            'empty' => ['', null],
            'null' => [null, null],
        ];
    }

    // ------------------------------------------------------------ dry run

    public function test_a_dry_run_writes_nothing_anywhere(): void
    {
        $report = $this->import(dryRun: true);

        $this->assertSame(0, Category::query()->count());
        $this->assertSame(0, Product::query()->count());
        $this->assertSame(0, ProductReview::query()->count());
        $this->assertSame(0, ImportRecord::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());

        // ... but it found what a real run would do.
        $this->assertSame(2, $report->total('category', ImportReport::CREATED));
        $this->assertSame(4, $report->total('product', ImportReport::CREATED));
        $this->assertSame(4, $report->total('product_review', ImportReport::CREATED));
    }

    public function test_a_dry_run_and_the_real_run_that_follows_give_the_same_numbers(): void
    {
        $dry = $this->import(dryRun: true);
        $real = $this->import(dryRun: false);

        $this->assertSame($dry->counts(), $real->counts());
        $this->assertSame($dry->filesCopied(), $real->filesCopied());
        $this->assertSame($dry->notes(), $real->notes());
        $this->assertSame($dry->reviewRows(), $real->reviewRows());
    }

    public function test_the_real_run_tells_the_website_once_and_a_dry_run_never(): void
    {
        Queue::fake();
        $this->webhookOn();

        $this->import(dryRun: true);
        Queue::assertNotPushed(DispatchWebsiteWebhookJob::class);

        $this->import(dryRun: false);
        Queue::assertPushed(DispatchWebsiteWebhookJob::class, 1);
    }

    // ----------------------------------------------------------- categories

    public function test_categories_come_in_with_bangla_picture_and_switch(): void
    {
        $this->import(dryRun: false);

        $panels = Category::query()->where('slug', 'solar-panels')->sole();
        $this->assertSame('Solar Panels', $panels->name);
        $this->assertSame('সোলার প্যানেল', $panels->translated('name', 'bn'));
        $this->assertTrue((bool) $panels->is_active);
        Storage::disk('public')->assertExists((string) $panels->image);
        $this->assertStringContainsString('/categories/', (string) $panels->image);

        $inverters = Category::query()->where('slug', 'inverters')->sole();
        $this->assertSame('Hybrid and string inverters', $inverters->description);
        $this->assertNull($inverters->image);
    }

    public function test_a_category_that_is_here_already_by_address_or_by_name_is_kept_and_not_copied(): void
    {
        Category::query()->create(['name' => 'Solar Panels', 'slug' => 'solar-panels', 'description' => 'Staff text']);
        $trashed = Category::query()->create(['name' => 'inverters', 'slug' => 'old-inverters']);
        $trashed->delete();

        $report = $this->import(dryRun: false);

        $this->assertSame(2, $report->total('category', ImportReport::EXISTING));
        $this->assertSame(0, $report->total('category', ImportReport::CREATED));
        $this->assertSame(1, Category::query()->count());
        $this->assertSame(2, Category::query()->withTrashed()->count());
        $this->assertSame('Staff text', Category::query()->where('slug', 'solar-panels')->sole()->description);
        $this->assertSame([], array_values(array_filter(Storage::disk('public')->allFiles(), fn (string $file): bool => str_contains($file, '/categories/'))), 'no picture was copied for a category that was already here');

        // The products still find their category.
        $this->assertSame(Category::query()->where('slug', 'solar-panels')->value('id'), Product::query()->where('slug', 'jinko-620w')->value('category_id'));
    }

    public function test_a_category_in_trash_at_the_same_address_is_not_made_again(): void
    {
        // A different name, so only the address can find it.
        Category::query()->create(['name' => 'Retired line', 'slug' => 'inverters'])->delete();

        $report = $this->import(dryRun: false);

        $this->assertSame(1, $report->total('category', ImportReport::EXISTING));
        $this->assertSame(1, $report->total('category', ImportReport::CREATED));
        $this->assertSame(1, Category::query()->withTrashed()->where('slug', 'inverters')->count());
        $this->assertSame(0, $report->total('category', ImportReport::FAILED));
    }

    public function test_the_old_manual_category_order_is_said_to_be_dropped(): void
    {
        $report = $this->import(dryRun: true);

        $this->assertStringContainsString('manual order', implode("\n", $report->notes()['category']));
    }

    // ------------------------------------------------------------- products

    public function test_a_product_keeps_its_text_bangla_numbers_switches_and_date(): void
    {
        $this->import(dryRun: false);

        $jinko = Product::query()->where('slug', 'jinko-620w')->sole();
        $this->assertSame('Jinko 620W', $jinko->name);
        $this->assertSame('জিঙ্কো ৬২০ ওয়াট', $jinko->translated('name', 'bn'));
        $this->assertSame('Jinko', $jinko->brand);
        $this->assertSame('JKM620N', $jinko->model_number);
        $this->assertSame('620 W N-type panel', $jinko->short_description);
        $this->assertSame('৬২০ ওয়াট প্যানেল', $jinko->translated('short_description', 'bn'));
        $this->assertSame("Tier-1 N-type module.\nTen-year product warranty.", $jinko->description);
        $this->assertSame('2 weeks', $jinko->lead_time);
        $this->assertSame('২ সপ্তাহ', $jinko->translated('lead_time', 'bn'));
        $this->assertSame('Jinko 620W', $jinko->meta_title);
        $this->assertSame('Buy Jinko 620W', $jinko->meta_description);
        // Its stock mode on the old site is AUTO (follow the real stock, "On request" when empty), whatever its label says.
        $this->assertSame(Product::AVAILABILITY_AUTO_ON_REQUEST, $jinko->availability_mode);
        $this->assertSame(10, $jinko->moq);
        $this->assertTrue($jinko->is_active);
        $this->assertSame('2025-03-01', $jinko->created_at->format('Y-m-d'));
        $this->assertSame(Category::query()->where('slug', 'solar-panels')->value('id'), $jinko->category_id);
        $this->assertSame('JKM620N', $jinko->sku);
        $this->assertSame(Product::STATUS_AVAILABLE, $jinko->status);
        $this->assertSame(12, (int) $jinko->stock, 'the stock the old site counted (its ledger is imported)');
    }

    public function test_the_one_old_price_becomes_the_list_and_the_sale_price_so_no_discount_shows(): void
    {
        $this->import(dryRun: false);

        $jinko = Product::query()->where('slug', 'jinko-620w')->sole();
        $this->assertEquals(21000, $jinko->price);
        $this->assertEquals(21000, $jinko->sale_price);
        $this->assertTrue($jinko->show_price);
    }

    public function test_show_price_is_set_for_every_product_and_a_priceless_product_never_shows_one(): void
    {
        $report = $this->import(dryRun: false);

        // "Show the price" was on, but the old row has no price: nothing is shown and the owner is told.
        $longi = Product::query()->where('slug', 'longi-550w')->sole();
        $this->assertFalse($longi->show_price);
        $this->assertEquals(0, $longi->sale_price);
        $this->assertStringContainsString('Longi 550W', collect($report->notes()['product'])->first(fn (string $note): bool => str_contains($note, 'price stays hidden')));

        // The old switch was off: it stays off even though a price exists (the ERP's own default would be on).
        $growatt = Product::query()->where('slug', 'growatt-10kw')->sole();
        $this->assertFalse($growatt->show_price);
        $this->assertEquals(150000, $growatt->sale_price);
    }

    public function test_the_stock_status_becomes_the_availability_label_and_an_unknown_one_is_on_request(): void
    {
        $report = $this->import(dryRun: false);

        $this->assertSame(Product::AVAILABILITY_INCOMING, Product::query()->where('slug', 'longi-550w')->value('availability_mode'));
        $this->assertSame(Product::AVAILABILITY_IN_STOCK, Product::query()->where('slug', 'erp-linked')->value('availability_mode'));
        $this->assertSame(Product::AVAILABILITY_ON_REQUEST, Product::query()->where('slug', 'growatt-10kw')->value('availability_mode'));
        $this->assertStringContainsString('"WEIRD"', implode("\n", $report->notes()['product']));
    }

    public function test_a_product_the_old_site_switched_off_stays_off(): void
    {
        $this->import(dryRun: false);

        $this->assertFalse(Product::query()->where('slug', 'growatt-10kw')->sole()->is_active);
    }

    // ------------------------------------------------------------ the staff app's stock fields (Noor Solar move, step 8)

    public function test_the_unit_the_buying_price_and_the_low_stock_limit_are_kept(): void
    {
        $this->import(dryRun: false);

        $jinko = Product::query()->where('slug', 'jinko-620w')->sole();
        $this->assertSame('pcs', $jinko->unit);
        $this->assertEquals(17500, $jinko->cost_price);
        $this->assertSame(5, $jinko->reorder_level);

        $growatt = Product::query()->where('slug', 'growatt-10kw')->sole();
        $this->assertSame('sets', $growatt->unit);
        $this->assertEquals(0, $growatt->cost_price, 'no buying price on the old site: the ERP default');
        $this->assertSame(0, $growatt->reorder_level);
    }

    public function test_the_old_automatic_stock_mode_and_the_out_of_stock_label_have_their_own_availability(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['tables']['Product'][3]['stockStatus'] = 'OUT_OF_STOCK'; // growatt-10kw, MANUAL
        });

        $this->import(dryRun: false, path: $path);

        $this->assertSame(Product::AVAILABILITY_AUTO_ON_REQUEST, Product::query()->where('slug', 'jinko-620w')->value('availability_mode'));
        $this->assertSame(Product::AVAILABILITY_OUT_OF_STOCK, Product::query()->where('slug', 'growatt-10kw')->value('availability_mode'));
        // PINNED is a fixed label: it follows the old status (INCOMING), not the stock.
        $this->assertSame(Product::AVAILABILITY_INCOMING, Product::query()->where('slug', 'longi-550w')->value('availability_mode'));
    }

    public function test_the_old_stock_ledger_becomes_stock_movements_and_the_stock_is_what_the_old_site_counted(): void
    {
        $report = $this->import(dryRun: false);

        $jinko = Product::query()->where('slug', 'jinko-620w')->sole();
        $movements = StockMovement::query()->where('product_id', $jinko->getKey())->orderBy('created_at')->get();

        $this->assertSame(['purchase', 'sale', 'return', 'adjustment'], $movements->pluck('type')->all());
        $this->assertSame([20, 5, 1, -4], $movements->pluck('quantity')->all());
        $this->assertSame(12, (int) $jinko->fresh()->stock, '20 - 5 + 1 - 4');
        $this->assertSame('2026-11-10', $movements[1]->created_at->format('Y-m-d'), 'each movement keeps its own date');

        // What the ERP has no column for stays readable in the note; an adjustment has its reason.
        $this->assertStringContainsString('Customer: Rahim Traders, 01711111111', $movements[1]->note);
        $this->assertStringContainsString('Unit price: BDT 21,000', $movements[1]->note);
        $this->assertStringContainsString('Recorded by staff@noorsolaren.com on the old website', $movements[1]->note);
        $this->assertSame('Four panels cracked in the warehouse', $movements[3]->reason);

        $this->assertSame(9, $report->total('stock_movement', ImportReport::CREATED), 'jinko 4, longi 3 (two and the adjustment), growatt 1 opening, plus nothing for the other products');
    }

    public function test_a_product_with_a_stock_count_but_no_ledger_gets_one_opening_movement(): void
    {
        $this->import(dryRun: false);

        $growatt = Product::query()->where('slug', 'growatt-10kw')->sole();
        $movements = StockMovement::query()->where('product_id', $growatt->getKey())->get();

        $this->assertCount(1, $movements);
        $this->assertSame('opening', $movements[0]->type);
        $this->assertSame(7, (int) $growatt->fresh()->stock);
    }

    public function test_a_ledger_that_does_not_add_up_is_matched_to_the_stock_count_and_listed(): void
    {
        $report = $this->import(dryRun: false);

        $longi = Product::query()->where('slug', 'longi-550w')->sole();

        // IN 10, SALE 3 = 7, but the old site counted 2: one adjustment of -5 closes the gap.
        $this->assertSame(2, (int) $longi->fresh()->stock);
        $adjustment = StockMovement::query()->where('product_id', $longi->getKey())->where('type', 'adjustment')->sole();
        $this->assertSame(-5, $adjustment->quantity);
        $this->assertNotEmpty($adjustment->reason);
        $this->assertStringContainsString('added up to 7 but the old stock count was 2', implode("\n", $report->notes()['product']));
    }

    public function test_the_stock_of_a_product_that_was_already_here_is_never_touched(): void
    {
        $erp = Product::query()->create(['name' => 'ERP original', 'sku' => 'ERP-100', 'price' => 5, 'sale_price' => 5, 'stock' => 3]);

        $this->import(dryRun: false);

        $this->assertSame(3, (int) $erp->fresh()->stock, 'the old count of 9 is not added');
        $this->assertSame(0, StockMovement::query()->where('product_id', $erp->getKey())->count());
    }

    public function test_a_second_run_makes_no_stock_movement_twice(): void
    {
        $this->import(dryRun: false);
        $count = StockMovement::query()->count();
        $stock = (int) Product::query()->where('slug', 'jinko-620w')->value('stock');

        $this->import(dryRun: false);

        $this->assertGreaterThan(0, $count);
        $this->assertSame($count, StockMovement::query()->count());
        $this->assertSame($stock, (int) Product::query()->where('slug', 'jinko-620w')->value('stock'));
    }

    public function test_an_export_from_before_the_stock_fields_still_imports_without_stock(): void
    {
        $path = $this->export(function (array &$document): void {
            foreach ($document['tables']['Product'] as &$product) {
                unset($product['stockQty'], $product['stockUnit'], $product['lowStockAt'], $product['costPriceBdt'], $product['websiteStockMode']);
            }
            unset($product);
            unset($document['tables']['StockMovement']);
        });

        $this->import(dryRun: false, path: $path);

        $this->assertSame(0, StockMovement::query()->count());
        $this->assertSame(0, (int) Product::query()->where('slug', 'jinko-620w')->value('stock'));
        $this->assertSame(Product::AVAILABILITY_IN_STOCK, Product::query()->where('slug', 'jinko-620w')->value('availability_mode'));
    }

    public function test_a_dry_run_writes_no_stock_movement(): void
    {
        $report = $this->import(dryRun: true);

        $this->assertSame(0, StockMovement::query()->count());
        $this->assertSame(9, $report->total('stock_movement', ImportReport::CREATED));
    }

    public function test_the_minimum_order_is_read_and_the_ones_that_cannot_be_read_are_listed(): void
    {
        $report = $this->import(dryRun: false);

        $this->assertSame(5, Product::query()->where('slug', 'growatt-10kw')->value('moq'));
        $this->assertSame(10, Product::query()->where('slug', 'erp-linked')->value('moq'), 'Bangla digits and unit');
        $this->assertNull(Product::query()->where('slug', 'longi-550w')->value('moq'));
        $this->assertStringContainsString('1 container (400 pcs)', implode("\n", $report->notes()['product']));
    }

    public function test_the_minimum_order_text_is_kept_word_for_word_even_where_the_number_cannot_be_read(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['tables']['Product'][0]['moq'] = '31 pcs (1 Pallet)';
            $document['tables']['Product'][0]['moqBn'] = '৩১ টি (১ প্যালেট)';
        });

        $report = $this->import(dryRun: false, path: $path);

        $jinko = Product::query()->where('slug', 'jinko-620w')->sole();
        $this->assertSame('31 pcs (1 Pallet)', $jinko->moq_text);
        $this->assertSame('৩১ টি (১ প্যালেট)', $jinko->translationFor('moq_text', 'bn'));
        $this->assertNull($jinko->moq, '"(1 Pallet)" is packing, not a count: the number is not guessed');
        $this->assertStringContainsString('the text itself is kept for the website', implode("\n", $report->notes()['product']));

        // The text of a product whose number was read is kept too, as typed.
        $this->assertSame('Min. 5 sets', Product::query()->where('slug', 'growatt-10kw')->value('moq_text'));
        $this->assertSame('1 container (400 pcs)', Product::query()->where('slug', 'longi-550w')->value('moq_text'));
        $this->assertNull(Product::query()->where('slug', 'demo-inverter')->value('moq_text'), 'no text typed, none made up');
    }

    public function test_the_bangla_minimum_order_is_used_when_the_english_one_is_empty(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['tables']['Product'][0]['moq'] = null;
            $document['tables']['Product'][0]['moqBn'] = '২৫ পিস';
        });

        $this->import(dryRun: false, path: $path);

        $this->assertSame(25, Product::query()->where('slug', 'jinko-620w')->value('moq'));
    }

    public function test_a_product_gets_a_free_sku_from_its_model_number_with_a_suffix_on_a_clash(): void
    {
        // A product in Trash holds the plain SKU too.
        Product::query()->create(['name' => 'Old', 'sku' => 'LR5-550', 'price' => 1, 'sale_price' => 1, 'stock' => 0])->delete();

        $this->import(dryRun: false);

        $this->assertSame('JKM620N', Product::query()->where('slug', 'jinko-620w')->value('sku'));
        $this->assertSame('JKM620N-2', Product::query()->where('slug', 'growatt-10kw')->value('sku'), 'same model number as the Jinko');
        $this->assertSame('LR5-550-2', Product::query()->where('slug', 'longi-550w')->value('sku'), 'the trashed product still holds LR5-550');
    }

    public function test_a_product_without_a_model_number_takes_its_address_as_sku(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['tables']['Product'][0]['model'] = null;
        });

        $this->import(dryRun: false, path: $path);

        $this->assertSame('JINKO-620W', Product::query()->where('slug', 'jinko-620w')->value('sku'));
        $this->assertNull(Product::query()->where('slug', 'jinko-620w')->value('model_number'));
    }

    public function test_featured_products_are_listed_because_the_erp_takes_them_from_offers(): void
    {
        $report = $this->import(dryRun: false);

        $note = collect($report->notes()['product'])->first(fn (string $text): bool => str_contains($text, 'featured'));
        $this->assertNotNull($note);
        $this->assertStringContainsString('Jinko 620W', $note);
        $this->assertStringContainsString('Longi 550W', $note);
        $this->assertStringNotContainsString('Growatt', $note);
    }

    // -------------------------------------------------- demo products (yes)

    public function test_a_demo_product_waits_for_the_owners_yes_and_is_listed_for_review(): void
    {
        $report = $this->import(dryRun: false);

        $this->assertNull(Product::query()->where('slug', 'demo-inverter')->first());
        $this->assertSame(1, $report->total('product', ImportReport::UNCONFIRMED));

        $rows = collect($report->reviewRows()['product']);
        $this->assertCount(1, $rows);
        $this->assertStringContainsString('Demo Inverter', $rows->first()['label']);
        $this->assertStringContainsString('demo flag ON', $rows->first()['label']);
        $this->assertFalse($rows->first()['confirm']);
    }

    public function test_a_confirmed_demo_product_comes_in_and_so_do_its_reviews(): void
    {
        $id = $this->rowId('Product', 'slug', 'demo-inverter');

        $report = $this->import(dryRun: false, confirmations: ['product' => [$id => true]]);

        $this->assertNotNull(Product::query()->where('slug', 'demo-inverter')->first());
        $this->assertSame(5, $report->total('product_review', ImportReport::CREATED));
        $this->assertSame(0, $report->total('product_review', ImportReport::SKIPPED));
        $this->assertTrue($report->reviewRows()['product'][$id]['confirm']);
    }

    public function test_a_star_confirms_every_demo_product(): void
    {
        $this->import(dryRun: false, confirmations: ['product' => ['*' => true]]);

        $this->assertSame(5, Product::query()->count());
    }

    public function test_a_confirmation_that_is_false_or_for_another_kind_confirms_no_demo_product(): void
    {
        $id = $this->rowId('Product', 'slug', 'demo-inverter');

        $this->import(dryRun: false, confirmations: ['product' => [$id => false], 'faq' => [$id => true]]);

        $this->assertNull(Product::query()->where('slug', 'demo-inverter')->first());
    }

    // --------------------------------------------------------------- pictures

    public function test_the_first_picture_is_the_main_image_and_the_others_the_gallery(): void
    {
        $report = $this->import(dryRun: false);

        $longi = Product::query()->where('slug', 'longi-550w')->sole();
        Storage::disk('public')->assertExists((string) $longi->image);
        $this->assertStringContainsString('/products/', (string) $longi->image);
        $this->assertSame('longi-pic-1', Storage::disk('public')->get((string) $longi->image));

        // The second picture is not in the export (left out and said so); the third is an outside address and stays one.
        $this->assertSame(['https://cdn.example.org/longi-3.jpg'], $longi->gallery_images);
        $this->assertStringContainsString('/uploads/products/longi-2.jpg', implode("\n", $report->notes()['product']));

        $jinko = Product::query()->where('slug', 'jinko-620w')->sole();
        Storage::disk('public')->assertExists((string) $jinko->image);
        $this->assertNull($jinko->gallery_images);
    }

    public function test_when_the_first_picture_is_missing_the_next_one_becomes_the_main_image(): void
    {
        $path = $this->export(function (array &$document): void {
            unset($document['files']['/uploads/products/longi-1.jpg']);
        });

        $this->import(dryRun: false, path: $path);

        $longi = Product::query()->where('slug', 'longi-550w')->sole();
        $this->assertSame('https://cdn.example.org/longi-3.jpg', $longi->image);
        $this->assertNull($longi->gallery_images);
    }

    // ------------------------------------------------------------------ specs

    public function test_specification_rows_keep_their_order_and_bangla_and_a_blank_one_is_dropped(): void
    {
        $report = $this->import(dryRun: false);

        $longi = Product::query()->where('slug', 'longi-550w')->sole();
        $specs = $longi->specs()->get();
        $this->assertSame(['Power', 'Efficiency'], $specs->pluck('label')->all());
        $this->assertSame('550 W', $specs[0]->value);
        $this->assertSame('ক্ষমতা', $specs[0]->translated('label', 'bn'));
        $this->assertSame('৫৫০ ওয়াট', $specs[0]->translated('value', 'bn'));
        $this->assertSame([0, 1], $specs->pluck('sort_order')->all());

        $this->assertSame(3, $report->total('product_spec', ImportReport::CREATED));
        $this->assertSame(3, ProductSpec::query()->count());
    }

    // -------------------------------------------------------------- documents

    public function test_a_plain_datasheet_address_becomes_one_datasheet_document(): void
    {
        $this->import(dryRun: false);

        $document = Product::query()->where('slug', 'jinko-620w')->sole()->documents()->sole();
        $this->assertSame(ProductDocument::KIND_DATASHEET, $document->kind);
        Storage::disk('public')->assertExists($document->path);
        $this->assertSame('%PDF jkm620', Storage::disk('public')->get($document->path));
        $this->assertStringContainsString('/products/documents/', $document->path);
    }

    public function test_the_six_document_json_becomes_documents_in_the_old_order_and_unusable_addresses_are_ignored(): void
    {
        $report = $this->import(dryRun: false);

        $documents = Product::query()->where('slug', 'longi-550w')->sole()->documents()->get();

        // datasheet, warranty and the packing sheet; the "#" manual and the example.com test report are ignored.
        $this->assertSame([ProductDocument::KIND_DATASHEET, ProductDocument::KIND_WARRANTY, ProductDocument::KIND_PACKING_SHEET], $documents->pluck('kind')->all());
        $this->assertSame([0, 1, 2], $documents->pluck('sort_order')->all());
        $this->assertSame('%PDF longi warranty', Storage::disk('public')->get($documents[1]->path));
        $this->assertSame('https://files.example.org/pack.pdf', $documents[2]->path, 'an outside address stays an address');
        $this->assertSame(4, $report->total('product_document', ImportReport::CREATED));
        $this->assertSame(3, $report->total('product_image', ImportReport::CREATED));
    }

    public function test_a_document_file_the_export_does_not_hold_is_noted_and_left_out(): void
    {
        $path = $this->export(function (array &$document): void {
            unset($document['files']['/uploads/docs/longi-w.pdf']);
        });

        $report = $this->import(dryRun: false, path: $path);

        $kinds = Product::query()->where('slug', 'longi-550w')->sole()->documents()->pluck('kind')->all();
        $this->assertSame([ProductDocument::KIND_DATASHEET, ProductDocument::KIND_PACKING_SHEET], $kinds);
        $this->assertStringContainsString('/uploads/docs/longi-w.pdf', implode("\n", $report->notes()['product']));
    }

    public function test_a_broken_document_json_is_read_as_a_single_address_and_dropped_when_it_is_not_one(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['tables']['Product'][0]['datasheetUrl'] = '{not json}';
            $document['tables']['Product'][2]['datasheetUrl'] = 'see the supplier';
        });

        $this->import(dryRun: false, path: $path);

        $this->assertSame(0, ProductDocument::query()->where('product_id', Product::query()->where('slug', 'jinko-620w')->value('id'))->count());
        $this->assertSame(0, ProductDocument::query()->where('product_id', Product::query()->where('slug', 'longi-550w')->value('id'))->count());
    }

    // ------------------------------------------------ products already here

    public function test_a_product_at_the_same_address_is_kept_as_it_is_even_in_trash(): void
    {
        $mine = Product::query()->create(['name' => 'Staff Jinko', 'slug' => 'jinko-620w', 'sku' => 'STAFF-1', 'price' => 5, 'sale_price' => 5, 'stock' => 0]);
        $mine->delete();

        $report = $this->import(dryRun: false);

        $this->assertSame(1, $report->total('product', ImportReport::EXISTING));
        $this->assertSame(3, $report->total('product', ImportReport::CREATED));
        $this->assertSame(1, Product::query()->withTrashed()->where('slug', 'jinko-620w')->count());
        $this->assertSame('Staff Jinko', Product::query()->withTrashed()->where('slug', 'jinko-620w')->sole()->name);
        $this->assertSame(0, $mine->specs()->count(), 'nothing is copied into it');
        $this->assertStringContainsString('same address "jinko-620w"', implode("\n", $report->notes()['product']));
    }

    public function test_the_old_erp_link_finds_the_product_the_erp_already_has_so_no_duplicate_is_made(): void
    {
        $erp = Product::query()->create(['name' => 'ERP original', 'sku' => 'ERP-100', 'price' => 5, 'sale_price' => 5, 'stock' => 3]);

        $report = $this->import(dryRun: false);

        $this->assertSame(1, $report->total('product', ImportReport::EXISTING));
        $this->assertSame(1, Product::query()->where('sku', 'ERP-100')->count());
        $this->assertNull(Product::query()->where('slug', 'erp-linked')->first());
        $this->assertStringContainsString('matches SKU ERP-100', implode("\n", $report->notes()['product']));

        // The review of the old row goes to the ERP's own product.
        $this->assertSame('Works well.', $erp->reviews()->sole()->comment);
    }

    public function test_an_erp_product_in_trash_still_counts_as_the_one_the_old_link_points_to(): void
    {
        $erp = Product::query()->create(['name' => 'ERP original', 'sku' => 'ERP-100', 'price' => 5, 'sale_price' => 5, 'stock' => 3]);
        $erp->delete();

        $report = $this->import(dryRun: false);

        $this->assertSame(1, $report->total('product', ImportReport::EXISTING));
        $this->assertSame(1, Product::query()->withTrashed()->where('sku', 'ERP-100')->count());
        $this->assertNull(Product::query()->where('slug', 'erp-linked')->first());
    }

    public function test_the_old_erp_link_can_also_be_the_erp_product_id(): void
    {
        $erp = Product::query()->create(['name' => 'ERP original', 'sku' => 'OTHER', 'price' => 5, 'sale_price' => 5, 'stock' => 3]);

        $path = $this->export(function (array &$document) use ($erp): void {
            $document['tables']['Product'][4]['erpProductId'] = (string) $erp->getKey();
        });

        $this->import(dryRun: false, path: $path);

        $this->assertNull(Product::query()->where('slug', 'erp-linked')->first());
        $this->assertSame(1, $erp->reviews()->count());
    }

    // ---------------------------------------------------------------- reviews

    public function test_reviews_keep_status_rating_author_text_and_date(): void
    {
        $report = $this->import(dryRun: false);

        $jinko = Product::query()->where('slug', 'jinko-620w')->sole();
        $rejected = $jinko->reviews()->where('customer_name', 'Dina Rahman')->sole();
        $this->assertSame(ProductReview::STATUS_REJECTED, $rejected->status);
        $this->assertSame(2, $rejected->rating);
        $this->assertSame('Slow delivery', $rejected->title);
        $this->assertSame('Engineer', $rejected->author_role);
        $this->assertSame('Rahman Solar', $rejected->company_name);
        $this->assertSame('Took a month to arrive.', $rejected->comment);
        $this->assertSame('2026-03-05', $rejected->created_at->format('Y-m-d'));

        $approved = $jinko->reviews()->where('customer_name', 'Karim')->sole();
        $this->assertSame(ProductReview::STATUS_APPROVED, $approved->status);
        $this->assertSame('2026-02-01', $approved->created_at->format('Y-m-d'));
        $this->assertNull($approved->customer_id);
        $this->assertNull($approved->order_id);

        $pending = Product::query()->where('slug', 'longi-550w')->sole()->reviews()->sole();
        $this->assertSame(ProductReview::STATUS_PENDING, $pending->status);

        $this->assertSame(4, $report->total('product_review', ImportReport::CREATED));
    }

    public function test_only_approved_reviews_count_for_the_website(): void
    {
        $this->import(dryRun: false);

        $jinko = Product::query()->where('slug', 'jinko-620w')->sole();
        $this->assertSame(1, $jinko->reviews()->approved()->count());
        $this->assertSame(2, $jinko->reviews()->count());
    }

    public function test_a_review_of_a_product_that_was_not_imported_is_skipped_and_counted(): void
    {
        $report = $this->import(dryRun: false);

        $this->assertSame(1, $report->total('product_review', ImportReport::SKIPPED));
        $this->assertSame(4, ProductReview::query()->count());
        $this->assertStringContainsString('1 reviews were skipped', implode("\n", $report->notes()['product_review']));
    }

    public function test_an_unknown_review_status_waits_as_pending_and_a_wild_rating_is_held_to_one_to_five(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['tables']['ProductReview'][0]['status'] = 'SOMETHING';
            $document['tables']['ProductReview'][1]['rating'] = 9;
            $document['tables']['ProductReview'][2]['rating'] = 0;
        });

        $this->import(dryRun: false, path: $path);

        $this->assertSame(ProductReview::STATUS_PENDING, ProductReview::query()->where('customer_name', 'Karim')->value('status'));
        $this->assertSame(5, ProductReview::query()->where('customer_name', 'Selim')->value('rating'));
        $this->assertSame(1, ProductReview::query()->where('customer_name', 'Dina Rahman')->value('rating'));
    }

    // ------------------------------------------------- re-runs and failures

    public function test_running_it_again_makes_no_copies_and_keeps_what_staff_changed(): void
    {
        $this->import(dryRun: false);

        Product::query()->where('slug', 'jinko-620w')->sole()->update(['name' => 'Jinko 620W (renamed by staff)', 'is_active' => false]);
        Product::query()->where('slug', 'growatt-10kw')->sole()->delete();
        ProductReview::query()->where('customer_name', 'Selim')->sole()->delete();
        $files = Storage::disk('public')->allFiles();

        $report = $this->import(dryRun: false);

        $this->assertSame(0, $report->total('product', ImportReport::CREATED));
        $this->assertSame(4, $report->total('product', ImportReport::EXISTING));
        $this->assertSame(0, $report->total('product_review', ImportReport::CREATED));
        $this->assertSame(0, $report->total('category', ImportReport::CREATED));
        $this->assertSame(3, Product::query()->count());
        $this->assertSame(1, Product::query()->withTrashed()->where('slug', 'growatt-10kw')->count(), 'a product staff trashed does not come back');
        $this->assertSame('Jinko 620W (renamed by staff)', Product::query()->where('slug', 'jinko-620w')->value('name'));
        $this->assertSame(0, ProductReview::query()->where('customer_name', 'Selim')->count(), 'a review staff deleted does not come back');
        $this->assertSame($files, Storage::disk('public')->allFiles(), 'no file was copied twice');
    }

    public function test_one_bad_product_is_reported_and_the_others_still_come_in(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['tables']['Product'][2]['createdAt'] = 'not a date';
        });

        $report = $this->import(dryRun: false, path: $path);

        $this->assertSame(1, $report->total('product', ImportReport::FAILED));
        $this->assertSame(3, $report->total('product', ImportReport::CREATED));
        $this->assertNull(Product::query()->where('slug', 'longi-550w')->first());
        $this->assertSame(0, ProductSpec::query()->where('label', 'Efficiency')->count(), 'nothing of the failed product stays');
        $this->assertTrue($report->hasFailures());
        $this->assertStringContainsString('was not imported', implode("\n", $report->notes()['product']));
    }

    public function test_each_company_gets_its_own_products_and_the_same_sku_in_two_companies_is_fine(): void
    {
        $this->import(dryRun: false);
        $other = $this->makeCompany('Retail Co', 'retail-co');

        $this->import(dryRun: false, company: $other);

        $this->assertSame(4, Product::query()->withoutGlobalScopes()->where('company_id', $this->company->getKey())->count());
        $this->assertSame(4, Product::query()->withoutGlobalScopes()->where('company_id', $other->getKey())->count());
        $this->assertSame(2, Product::query()->withoutGlobalScopes()->where('sku', 'JKM620N')->count());
        $this->assertSame(2, Category::query()->withoutGlobalScopes()->where('company_id', $other->getKey())->count());
        $this->assertSame(8, ProductReview::query()->withoutGlobalScopes()->count());
    }

    public function test_only_limits_the_run_to_the_catalogue_parts_asked_for(): void
    {
        $this->import(dryRun: false, only: ['category']);

        $this->assertSame(2, Category::query()->count());
        $this->assertSame(0, Product::query()->count());

        // Products without their categories imported first still come in, with a note.
        $report = $this->import(dryRun: false, only: ['product']);
        $this->assertSame(4, Product::query()->count());
        $this->assertNotNull(Product::query()->where('slug', 'jinko-620w')->value('category_id'), 'the categories of the first run are found');
        $this->assertSame(4, $report->total('product', ImportReport::CREATED));
    }

    public function test_a_product_whose_category_was_not_imported_comes_in_without_one_and_says_so(): void
    {
        $report = $this->import(dryRun: false, only: ['product']);

        $this->assertNull(Product::query()->where('slug', 'jinko-620w')->value('category_id'));
        $this->assertStringContainsString('has no category here', implode("\n", $report->notes()['product']));
    }

    // ---------------------------------------------------------------- the command

    public function test_the_command_writes_the_demo_products_to_the_review_file_and_imports_the_confirmed_ones(): void
    {
        $folder = $this->exportFolder();

        $this->artisan('noorsolar:import', ['path' => $folder, '--company' => 'noor-solar', '--only' => self::PARTS])
            ->expectsOutputToContain('product')
            ->assertSuccessful();

        $review = json_decode((string) file_get_contents($folder.'/noor-import-review.json'), true);
        $this->assertCount(1, $review['product']);
        $this->assertSame(0, Product::query()->count(), 'a dry run writes nothing');

        foreach ($review['product'] as $id => $row) {
            $review['product'][$id]['confirm'] = true;
        }
        file_put_contents($folder.'/confirmed.json', json_encode($review));

        $this->artisan('noorsolar:import', ['path' => $folder, '--company' => 'noor-solar', '--apply' => true, '--confirm' => $folder.'/confirmed.json', '--only' => self::PARTS])
            ->assertSuccessful();

        $this->assertSame(5, Product::query()->count());
        $this->assertNotNull(Product::query()->where('slug', 'demo-inverter')->first());
    }

    // ---------------------------------------------------------------- helpers

    /**
     * @param  array<string, array<string, mixed>>  $confirmations
     * @param  list<string>|null  $only
     */
    protected function import(bool $dryRun, ?string $path = null, array $confirmations = [], ?array $only = null, ?Company $company = null): ImportReport
    {
        $report = app(NoorImportService::class)->run($company ?? $this->company, ExportFile::open($path ?? $this->fixture()), $dryRun, $confirmations, $only ?? self::PARTS);
        app(CompanyContext::class)->set($company ?? $this->company);

        return $report;
    }

    protected function fixture(): string
    {
        return base_path('tests/fixtures/noor-export');
    }

    /** A private copy of the fixture folder, so a test can change it and the command can write beside it. */
    protected function exportFolder(): string
    {
        $folder = sys_get_temp_dir().'/noor-catalog-test-'.uniqid();
        mkdir($folder, 0777, true);
        $this->folders[] = $folder;
        File::copyDirectory($this->fixture(), $folder);

        return $folder;
    }

    /** @param callable(array<string, mixed>&): void $change */
    protected function export(callable $change): string
    {
        $folder = $this->exportFolder();
        $document = json_decode((string) file_get_contents($folder.'/noor-export.json'), true);
        $change($document);
        file_put_contents($folder.'/noor-export.json', json_encode($document, JSON_UNESCAPED_UNICODE));

        return $folder;
    }

    protected function rowId(string $table, string $column, string $value): string
    {
        $rows = ExportFile::open($this->fixture())->rows($table);

        return (string) collect($rows)->firstWhere($column, $value)['id'];
    }

    protected function webhookOn(): void
    {
        $setting = StorefrontSetting::query()->withoutGlobalScopes()->where('company_id', $this->company->getKey())->firstOrFail();
        $setting->website_api_credentials = ['webhook_url' => 'https://site.example.test/hook', 'webhook_secret' => 'secret', 'is_enabled' => true];
        $setting->save();

        // Saving the setting itself just told the website once; the website is told at most once every few seconds.
        Cache::flush();
    }

    protected function makeCompany(string $name, string $slug): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => $slug,
            'domain' => $slug.'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => strtoupper(substr($slug, 0, 3)),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
        ]);

        return $company->fresh();
    }
}
