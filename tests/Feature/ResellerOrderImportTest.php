<?php

namespace Tests\Feature;

use App\Filament\Reseller\Pages\Orders;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerProduct;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use App\Services\ResellerOrderImportService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

/** Many reseller orders from one CSV file (audit item, 2026-12-23): all rows are right, or none is taken. */
class ResellerOrderImportTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected Customer $reseller;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();

        $this->company = Company::query()->create([
            'name' => 'Import Co', 'slug' => 'import-co', 'domain' => 'import-co.example.test', 'domain_verified' => true,
            'invoice_prefix' => 'IMP', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        StorefrontSetting::query()->create(['company_id' => $this->company->getKey(), 'is_published' => true, 'new_customer_delivery_advance_enabled' => false]);
        app(CompanyContext::class)->set($this->company);
        $this->reseller = Customer::query()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Import Reseller', 'phone' => '01711000001',
            'reseller_status' => 'approved', 'reseller_slug' => 'import-shop', 'is_active' => true,
        ]);
        foreach ([['LAMP', 'Lamp', 500], ['FAN', 'Fan', 900]] as [$sku, $name, $price]) {
            $product = Product::query()->create([
                'company_id' => $this->company->getKey(), 'name' => $name, 'sku' => $sku, 'price' => $price, 'sale_price' => $price, 'cost_price' => 300,
                'stock' => 5, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
            ]);
            ResellerProduct::query()->create(['customer_id' => $this->reseller->getKey(), 'product_id' => $product->getKey(), 'is_active' => true]);
        }
        Filament::setCurrentPanel(Filament::getPanel('reseller'));
        $this->actingAs($this->reseller, 'customer');
    }

    public function test_rows_with_one_phone_number_become_one_order(): void
    {
        $file = "\xEF\xBB\xBFname,phone,address,sku,quantity,price,note\n"
            ."Karim,01800000001,\"House 1, Mirpur, Dhaka\",lamp,2,,Call first\n"
            ."Karim,+8801800000001,\"House 1, Mirpur, Dhaka\",FAN,1,950,\n"
            ."\n"
            ."Rahim,01800000002,\"Uttara, Dhaka\",FAN,1,,\n";

        $this->assertSame(2, app(ResellerOrderImportService::class)->import($this->reseller, $file));
        $this->assertSame(2, Order::query()->where('reseller_customer_id', $this->reseller->getKey())->count());
        $first = Order::query()->whereHas('customer', fn ($query) => $query->where('phone', '01800000001'))->with('items')->sole();
        $this->assertCount(2, $first->items);
        $this->assertSame([2, 1], $first->items->map(fn ($item): int => (int) $item->quantity)->all());
        $this->assertSame(950.0, (float) $first->items->last()->unit_price);

        // The same file sent again straight away is refused, so no order is doubled.
        $this->assertProblems($file, ['just imported']);
        $this->assertSame(2, Order::query()->count());
    }

    public function test_one_wrong_row_creates_nothing_and_names_each_wrong_row(): void
    {
        $file = "name,phone,address,sku,quantity\n"
            ."Karim,01800000001,Mirpur,LAMP,1\n"
            .",01800000002,Uttara,LAMP,1\n"
            ."Rahim,12345,Uttara,LAMP,1\n"
            ."Jamal,01800000004,Bogura,NOPE,1\n"
            ."Kamal,01800000005,Sylhet,FAN,99\n";

        $this->assertProblems($file, ['Row 3: The customer name', 'Row 4: The phone number', 'Row 5: No product with this SKU', 'Row 6: Fan does not have enough stock']);
        $this->assertSame(0, Order::query()->count());
    }

    public function test_the_orders_page_takes_the_file(): void
    {
        $file = UploadedFile::fake()->createWithContent('orders.csv', "name,phone,address,sku,quantity\nKarim,01800000001,\"Mirpur, Dhaka\",LAMP,1\n");

        Livewire::test(Orders::class)
            ->callAction('importOrders', ['file' => $file])
            ->assertHasNoActionErrors();

        $this->assertSame(1, Order::query()->count());
    }

    /** @param  list<string>  $expected */
    protected function assertProblems(string $file, array $expected): void
    {
        try {
            app(ResellerOrderImportService::class)->import($this->reseller, $file);
            $this->fail('The file was taken.');
        } catch (ValidationException $exception) {
            $messages = implode(' | ', $exception->errors()['file']);

            foreach ($expected as $text) {
                $this->assertStringContainsString($text, $messages);
            }
        }
    }
}
