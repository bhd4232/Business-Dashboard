<?php

namespace Tests\Feature;

use App\Http\Middleware\SetAdminLocale;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Services\CompanyContext;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Customers, Customer Payments and the Courier cluster read in Bangla when the admin is switched to Bangla
 * (owner request 2026-11-16): column and filter names Filament builds from a field name ("Tracking id"),
 * the status and type lists, page titles and headings, the page texts, and the table counters from
 * Filament's own pack. English must stay as it was.
 */
class CustomersAndCourierBanglaTest extends TestCase
{
    use RefreshDatabase;

    private Customer $customer;

    private CourierBooking $booking;

    protected function setUp(): void
    {
        parent::setUp();

        $company = Company::defaultCompany();
        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $user = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $user->companies()->sync([$company->getKey() => ['role' => 'super_admin', 'is_default' => true]]);
        app(CompanyContext::class)->set($company);
        $this->actingAs($user);

        $this->customer = Customer::query()->create(['name' => 'Rahim', 'phone' => '01712345678', 'address' => 'Dhaka']);
        $order = Order::query()->create([
            'company_id' => $company->getKey(), 'customer_id' => $this->customer->getKey(), 'order_number' => 'CB-1', 'customer_name' => 'Rahim',
            'customer_phone' => '01712345678', 'order_date' => now()->toDateString(), 'subtotal' => 500, 'discount' => 0, 'vat' => 0,
            'shipping_fee' => 0, 'total_amount' => 500, 'paid_amount' => 0, 'due_amount' => 500, 'status' => Order::STATUS_CONFIRMED, 'source' => Order::SOURCE_ADMIN,
        ]);
        $provider = CourierProvider::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Bn Courier', 'slug' => 'bn-courier', 'driver' => CourierProvider::DRIVER_MANUAL, 'is_active' => true,
        ]);
        $this->booking = CourierBooking::query()->create([
            'company_id' => $company->getKey(), 'courier_provider_id' => $provider->getKey(), 'order_id' => $order->getKey(),
            'recipient_name' => 'Rahim', 'status' => 'booked', 'cod_amount' => 500,
        ]);
    }

    /** The visible words of a page, without scripts and the sidebar. */
    private function words(string $path, string $locale = 'bn'): array
    {
        $html = $this->withSession([SetAdminLocale::SESSION_KEY => $locale])->get($path)->assertOk()->getContent();
        $html = preg_replace('#<(script|style|aside|nav)\b.*?</\1>#s', '', $html) ?? $html;
        preg_match_all('#>([^<>]+)<#', $html, $text);
        preg_match_all('#(?:placeholder|aria-label|title)="([^"]+)"#', $html, $attributes);

        return collect([...$text[1], ...$attributes[1]])
            ->map(fn (string $word): string => trim(preg_replace('/\s+/', ' ', html_entity_decode($word)) ?? ''))
            ->filter(fn (string $word): bool => preg_match('/[A-Za-z]{3,}/', $word) === 1 && preg_match('/\p{Bengali}/u', $word) === 0)
            ->values()
            ->all();
    }

    public function test_customer_pages_have_no_english_labels_left(): void
    {
        foreach ([
            '/admin/sales/customers' => ['Customer type', 'Customer source', 'Active status', 'Current balance', 'Regular', 'Retail', 'Wholesale', 'Walk-in', 'Import CSV', 'Has due'],
            '/admin/sales/customers/create' => ['Customer Information', 'Opening balance', 'Customer Source', 'Search country or code', 'Add type'],
            '/admin/sales/customer-payments' => ['Payment Number', 'Payment date', 'Mobile Banking', 'Cash'],
            '/admin/sales/customer-payments/create' => ['Payment Number', 'Payment date', 'Note'],
        ] as $path => $english) {
            $words = $this->words($path);

            foreach ($english as $word) {
                $this->assertNotContains($word, $words, "{$path} still shows \"{$word}\" in English.");
            }
        }
    }

    public function test_courier_pages_have_no_english_labels_left(): void
    {
        foreach ([
            '/admin/courier/courier-bookings' => ['Tracking id', 'Cod amount', 'Booked at', 'Consignment ID', 'Courier Bookings'],
            '/admin/courier/courier-providers' => ['Contact Person', 'Phone Number', 'Last Sync', 'Sync Failures', 'Custom'],
            '/admin/courier/courier-returns' => ['Return Reference', 'Requested at', 'Requested', 'Approved'],
            '/admin/courier/courier-status-logs' => ['From status', 'To status', 'Changed by', 'Booked', 'Delivered'],
            '/admin/courier/courier-webhook-logs' => ['Event ID', 'Attempts', 'Processed at', 'Pending', 'Failed'],
            '/admin/courier/customer-blacklists' => ['Scope', 'IP address', 'Is active', 'Added By'],
            '/admin/courier/customer-risk-profiles' => ['Courier Orders', 'Success ratio', 'Return ratio', 'Low Risk', 'High Risk'],
            '/admin/courier/customer-risk-reviews' => ['Approval type', 'Manager Approval', 'Reviewed By', 'Pending'],
            '/admin/courier/customer-risk-settings' => ['Risk Rule Settings', 'High return ratio deduction', 'Save risk settings'],
            '/admin/courier/courier-merchant-dashboard' => ['Courier Balances', 'Delivery Performance', 'Booking Status Summary', 'All Bookings', 'In Progress', 'Recent Returns', 'Webhook Logs'],
            '/admin/courier/courier-payment-history' => ['Payment / Settlement History', 'No active Steadfast provider'],
            '/admin/courier/courier-bookings/'.$this->booking->getKey() => ['Delivery Economics', 'Delivery Fee', 'Courier Cost', 'Status logs'],
        ] as $path => $english) {
            $words = $this->words($path);

            foreach ($english as $word) {
                $this->assertNotContains($word, $words, "{$path} still shows \"{$word}\" in English.");
            }
        }
    }

    public function test_the_table_counter_and_upgrade_dialog_come_in_bangla(): void
    {
        $html = $this->withSession([SetAdminLocale::SESSION_KEY => 'bn'])->get('/admin/sales/customers')->assertOk()->getContent();

        $this->assertStringNotContainsString('1 result', $html);
        $this->assertStringNotContainsString('No results', $html);
        $this->assertSame('{0} কোনো ফলাফল নেই|{1} :count টি ফলাফল|[2,*] :count টি ফলাফল', trans('filament-tables::table.result_count', [], 'bn'));
    }

    public function test_english_stays_english(): void
    {
        $words = $this->words('/admin/courier/courier-bookings', 'en');

        foreach (['Tracking id', 'Cod amount', 'Booked at'] as $word) {
            $this->assertContains($word, $words);
        }
    }

    public function test_the_label_helper_translates_a_constant_map(): void
    {
        app()->setLocale('bn');

        $this->assertSame('বুক হয়েছে', \App\Support\Lang::map(CourierBooking::STATUSES)[CourierBooking::STATUS_BOOKED] ?? null);
    }
}
