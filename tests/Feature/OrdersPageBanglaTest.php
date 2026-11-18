<?php

namespace Tests\Feature;

use App\Http\Middleware\SetAdminLocale;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The Orders list, an order's page and the order form read in Bangla when the admin is switched to Bangla:
 * statuses, delivery states, sources, column and filter names, section headings, the history lines (owner
 * request 2026-11-15, after a screenshot of Sales -> Orders that mixed both languages).
 */
class OrdersPageBanglaTest extends TestCase
{
    use RefreshDatabase;

    private Order $order;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::query()->create([
            'name' => 'Orders Bn Co', 'slug' => 'orders-bn-co', 'domain' => 'orders-bn.example.test',
            'domain_verified' => true, 'invoice_prefix' => 'OBN', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true,
        ])->fresh();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))
            ->withSession(['current_company_id' => $company->getKey(), SetAdminLocale::SESSION_KEY => 'bn']);
        app(CompanyContext::class)->set($company);

        $customer = Customer::query()->create(['name' => 'Rahim', 'phone' => '01712345678']);
        $this->order = Order::query()->create([
            'company_id' => $company->getKey(), 'customer_id' => $customer->getKey(), 'order_number' => 'OBN-1', 'customer_name' => 'Rahim',
            'customer_phone' => '01712345678', 'order_date' => now()->toDateString(), 'subtotal' => 500, 'discount' => 0, 'vat' => 0,
            'shipping_fee' => 0, 'total_amount' => 500, 'paid_amount' => 0, 'due_amount' => 500,
            'status' => Order::STATUS_CONFIRMED, 'source' => Order::SOURCE_RESELLER_PORTAL,
        ]);
    }

    /** The visible words of a page, without scripts, the sidebar and the top bar (shared by every page). */
    private function words(string $html): array
    {
        $html = preg_replace('#<(script|style|aside|nav)\b.*?</\1>#s', '', $html) ?? $html;
        preg_match_all('#>([^<>]+)<#', $html, $text);
        preg_match_all('#(?:placeholder|aria-label|title)="([^"]+)"#', $html, $attributes);

        return collect([...$text[1], ...$attributes[1]])
            ->map(fn (string $word): string => trim(preg_replace('/\s+/', ' ', html_entity_decode($word)) ?? ''))
            ->filter(fn (string $word): bool => preg_match('/[A-Za-z]{3,}/', $word) === 1 && preg_match('/\p{Bengali}/u', $word) === 0)
            ->reject(fn (string $word): bool => str_starts_with($word, '$'))
            ->values()
            ->all();
    }

    public function test_the_orders_list_has_no_english_labels_left(): void
    {
        $words = $this->words($this->get('/admin/sales/orders')->assertOk()->getContent());

        foreach (['Status', 'Source', 'Confirmed', 'Reseller portal', 'Orders', 'Draft', 'Delivered', 'Not Booked'] as $english) {
            $this->assertNotContains($english, $words, "The Orders list still shows \"{$english}\" in English.");
        }
    }

    public function test_an_orders_page_has_no_english_labels_left(): void
    {
        $words = $this->words($this->get('/admin/sales/orders/'.$this->order->getKey())->assertOk()->getContent());

        foreach (['Confirmed', 'Regular', 'Admin', 'Reseller portal', 'Payments History', 'Status History', 'Associated Costs', 'Type', 'Amount', 'Reason'] as $english) {
            $this->assertNotContains($english, $words, "The order page still shows \"{$english}\" in English.");
        }

    }

    public function test_the_order_form_has_no_english_labels_left(): void
    {
        foreach (['/admin/sales/orders/'.$this->order->getKey().'/edit', '/admin/sales/orders/create'] as $path) {
            $words = $this->words($this->get($path)->assertOk()->getContent());

            foreach (['Items', 'Note', 'Totals', 'Discount', 'VAT', 'Invoice Details', 'Add item'] as $english) {
                $this->assertNotContains($english, $words, "{$path} still shows \"{$english}\" in English.");
            }
        }
    }

    public function test_the_helpers_translate_the_order_label_maps(): void
    {
        app()->setLocale('bn');

        $this->assertSame('নিশ্চিত', Order::translated(Order::STATUSES)[Order::STATUS_CONFIRMED]);
        $this->assertSame('রিসেলার পোর্টাল', Order::translated(Order::SOURCES)[Order::SOURCE_RESELLER_PORTAL]);
        $this->assertSame('বুকিং অপেক্ষমাণ', Order::translated(Order::DELIVERY_STATUSES)['booking_pending']);
    }

    public function test_english_stays_english_by_default(): void
    {
        app()->setLocale('en');

        $this->assertSame('Confirmed', Order::translated(Order::STATUSES)[Order::STATUS_CONFIRMED]);
    }
}
