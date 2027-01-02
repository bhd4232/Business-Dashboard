<?php

namespace Tests\Feature\Api;

use App\Jobs\ProcessCourierWebhook;
use App\Models\Category;
use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\CourierReturn;
use App\Models\CourierWebhookLog;
use App\Models\Customer;
use App\Models\MobileAppToken;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\CourierManager;
use App\Services\CourierService;
use App\Services\OrderStatusWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Orders → scan → Returned (ERP audit A5, part 2): the website's Scan returns, through the app's API. */
class MobileAppScanReturnsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private const CHECKER = ['ims.office.access', 'sales.view', 'sales.update', 'inventory.view', 'inventory.create'];

    private static int $prefix = 9990;

    private Company $company;

    private Product $cap;

    private CourierProvider $provider;

    /** @var array<string, string> */
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        Http::fake();
        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
        $this->company = $this->company('Tasneem Trading');
        $this->headers = $this->bearer($this->tokenFor($this->staff([$this->company], self::CHECKER, 'checker')));
        [$this->cap, $this->provider] = $this->in($this->company, function (): array {
            $category = Category::query()->create(['name' => 'Things', 'slug' => 'things', 'is_active' => true]);
            $cap = Product::query()->create([
                'category_id' => $category->getKey(), 'name' => 'Cap', 'sku' => 'CAP-1', 'price' => 300, 'sale_price' => 300, 'cost_price' => 90,
                'stock' => 0, 'unit' => 'pcs', 'reorder_level' => 1, 'vat_rate' => 0, 'has_variants' => false, 'is_active' => true, 'status' => Product::STATUS_AVAILABLE,
            ]);
            StockMovement::query()->create(['product_id' => $cap->getKey(), 'type' => 'opening', 'quantity' => 10]);
            $provider = CourierProvider::query()->create([
                'company_id' => $this->company->getKey(), 'name' => 'Steadfast', 'slug' => 'steadfast', 'driver' => CourierProvider::DRIVER_STEADFAST,
                'credentials' => ['api_key' => 'k', 'secret_key' => 's'], 'is_active' => true,
            ]);

            return [$cap->fresh(), $provider];
        });
    }

    public function test_the_pieces_counted_go_back_to_stock_and_the_parcel_closes(): void
    {
        $order = $this->order(5);
        $this->webhook($order, 'cancelled_return_received');
        $itemId = (int) $order->items()->value('id');
        $id = $this->company->id;

        $this->getJson("/api/v1/app/office/orders/{$id}/returns-scan?code=TRK-{$order->id}", $this->headers)->assertOk()
            ->assertJsonPath('order.id', $order->id)
            ->assertJsonPath('state', 'check')
            ->assertJsonPath('lines.0.item_id', $itemId)
            ->assertJsonPath('lines.0.remaining', 5)
            ->assertJsonPath('expected_parcels', 1)
            ->assertJsonPath('can_stock', true);

        // More than was sold is refused, nothing moves.
        $this->postJson("/api/v1/app/office/orders/{$id}/returns-scan/{$order->id}/count", ['lines' => [['item_id' => $itemId, 'good' => 4, 'damaged' => 3]]], $this->headers)
            ->assertStatus(422)->assertJsonPath('message', 'Good and damaged pieces together cannot be more than 5. Cap');
        $this->assertSame(5, $this->stock());

        $this->postJson("/api/v1/app/office/orders/{$id}/returns-scan/{$order->id}/count", ['lines' => [['item_id' => $itemId, 'good' => 2, 'damaged' => 1]]], $this->headers)
            ->assertOk()
            ->assertJsonPath('message', '2 pieces were added back to stock. 1 pieces were counted as customer-return damage.')
            ->assertJsonPath('lines.0.remaining', 2);
        $this->assertSame(7, $this->stock());
        $this->assertSame(CourierReturn::STATUS_EXPECTED, $this->in($this->company, fn () => CourierReturn::query()->first()->status));

        $this->postJson("/api/v1/app/office/orders/{$id}/returns-scan/{$order->id}/count", ['lines' => [['item_id' => $itemId, 'good' => 2, 'damaged' => 0]]], $this->headers)
            ->assertOk()->assertJsonPath('state', 'checked')->assertJsonPath('lines', []);
        $this->assertSame(9, $this->stock());
        $this->assertSame(CourierReturn::STATUS_RECEIVED, $this->in($this->company, fn () => CourierReturn::query()->first()->status));
    }

    public function test_a_delivered_order_brought_back_is_marked_returned_with_a_reason_first(): void
    {
        $order = $this->order(5, CourierBooking::STATUS_DELIVERED);
        $this->in($this->company, fn () => app(OrderStatusWorkflowService::class)->transition($order, Order::STAGE_DELIVERED));
        $id = $this->company->id;

        $this->getJson("/api/v1/app/office/orders/{$id}/returns-scan?code={$order->order_number}", $this->headers)->assertOk()->assertJsonPath('state', 'mark');
        $this->postJson("/api/v1/app/office/orders/{$id}/returns-scan/{$order->id}/count", ['lines' => []], $this->headers)->assertStatus(422);
        $this->postJson("/api/v1/app/office/orders/{$id}/returns-scan/{$order->id}/mark", [], $this->headers)->assertStatus(422)
            ->assertJsonPath('message', 'The reason must be written.');
        $this->postJson("/api/v1/app/office/orders/{$id}/returns-scan/{$order->id}/mark", ['reason' => 'Customer brought it to the shop'], $this->headers)->assertOk()
            ->assertJsonPath('state', 'check')
            ->assertJsonPath('message', $order->order_number.' is now marked Returned. Count the pieces that came back.');
        $this->assertSame(Order::STATUS_RETURNED, $order->fresh()->status);
    }

    public function test_a_cancelled_orders_parcel_is_only_marked_received(): void
    {
        $order = $this->order(5);
        $this->webhook($order, 'cancelled');
        $id = $this->company->id;

        $this->getJson("/api/v1/app/office/orders/{$id}/returns-scan?code={$order->order_number}", $this->headers)->assertOk()->assertJsonPath('state', 'cancelled');
        $this->postJson("/api/v1/app/office/orders/{$id}/returns-scan/{$order->id}/parcel", [], $this->headers)->assertOk()
            ->assertJsonPath('message', 'The parcel is marked as received.');
        $this->assertSame(CourierReturn::STATUS_RECEIVED, $this->in($this->company, fn () => CourierReturn::query()->first()->status));
        $this->assertSame(10, $this->stock());
    }

    public function test_counting_needs_the_stock_right_and_the_page_needs_sales_update(): void
    {
        $order = $this->order(5);
        $this->webhook($order, 'cancelled_return_received');
        $itemId = (int) $order->items()->value('id');
        $id = $this->company->id;

        $noStock = $this->bearer($this->tokenFor($this->staff([$this->company], ['ims.office.access', 'sales.view', 'sales.update'], 'no_stock')));
        $this->getJson("/api/v1/app/office/orders/{$id}/returns-scan?code={$order->order_number}", $noStock)->assertOk()->assertJsonPath('can_stock', false);
        $this->postJson("/api/v1/app/office/orders/{$id}/returns-scan/{$order->id}/count", ['lines' => [['item_id' => $itemId, 'good' => 5, 'damaged' => 0]]], $noStock)->assertForbidden();
        $this->assertSame(5, $this->stock());

        $viewer = $this->bearer($this->tokenFor($this->staff([$this->company], ['ims.office.access', 'sales.view'], 'viewer')));
        $this->getJson("/api/v1/app/office/orders/{$id}/returns-scan?code={$order->order_number}", $viewer)->assertForbidden();
        $this->getJson("/api/v1/app/office/orders/{$id}/returns-scan?code=NO-SUCH", $this->headers)->assertNotFound();
    }

    // ---- helpers

    /** A confirmed order of $quantity caps (stock is taken out), with a courier parcel in the given state. */
    private function order(int $quantity = 5, string $parcel = CourierBooking::STATUS_IN_TRANSIT): Order
    {
        return $this->in($this->company, function () use ($quantity, $parcel): Order {
            $customer = Customer::query()->create(['name' => 'Buyer', 'phone' => '01700000001']);
            $order = Order::query()->create([
                'customer_id' => $customer->getKey(), 'customer_name' => 'Buyer', 'order_date' => now()->toDateString(), 'status' => 'draft',
                'source' => Order::SOURCE_ADMIN, 'discount' => 0, 'vat' => 0, 'shipping_fee' => 0, 'paid_amount' => 0,
            ]);
            OrderItem::query()->create(['order_id' => $order->getKey(), 'product_id' => $this->cap->getKey(), 'quantity' => $quantity, 'unit_price' => 300, 'unit_cost' => 90]);
            app(OrderStatusWorkflowService::class)->transition($order->refresh(), Order::STAGE_CONFIRMED);
            $order->refresh();
            CourierBooking::query()->create([
                'company_id' => $this->company->getKey(), 'courier_provider_id' => $this->provider->getKey(), 'order_id' => $order->getKey(),
                'tracking_id' => 'TRK-'.$order->getKey(), 'provider_reference' => '9'.$order->getKey(), 'recipient_name' => 'Buyer', 'recipient_phone' => '01700000001',
                'recipient_address' => 'Dhaka', 'cod_amount' => 1500, 'status' => $parcel, 'booked_at' => now(),
            ]);
            $order->forceFill(['delivery_status' => $parcel])->saveQuietly();

            return $order->fresh();
        });
    }

    private function webhook(Order $order, string $status): void
    {
        $booking = $this->in($this->company, fn () => $order->latestCourierBooking()->first());
        $log = CourierWebhookLog::query()->create([
            'company_id' => $this->company->getKey(), 'courier_provider_id' => $this->provider->getKey(), 'event' => 'delivery_status',
            'delivery_id' => 'whk-'.$status.'-'.$order->getKey().'-'.uniqid(),
            'payload' => ['notification_type' => 'delivery_status', 'tracking_code' => $booking->tracking_id, 'status' => $status],
            'status' => 'queued',
        ]);
        app(CompanyContext::class)->clear();
        (new ProcessCourierWebhook($log->getKey()))->handle(app(CourierManager::class), app(CourierService::class), app(CompanyContext::class));
    }

    private function stock(): int
    {
        return (int) $this->in($this->company, fn () => $this->cap->fresh()->stock);
    }

    private function in(Company $company, callable $work): mixed
    {
        return app(CompanyContext::class)->within($company, $work);
    }

    private function staff(array $companies, array $permissions, string $slug): User
    {
        if (! UserRole::query()->where('slug', $slug)->exists()) {
            UserRole::query()->create(['name' => 'Role '.$slug, 'slug' => $slug, 'permissions' => $permissions, 'is_active' => true]);
        }

        $user = User::factory()->create(['role' => $slug, 'is_active' => true, 'password' => self::PASSWORD]);
        $sync = [];

        foreach ($companies as $i => $company) {
            $sync[$company->getKey()] = ['role' => $slug, 'is_default' => $i === 0];
        }

        $user->companies()->sync($sync);

        return $user->fresh();
    }

    private function company(string $name): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => 'co-'.uniqid(),
            'invoice_prefix' => 'AC'.(++self::$prefix),
            'currency' => 'BDT',
            'is_active' => true,
            'ims_enabled' => true,
            'ims_domain' => 'ims-'.self::$prefix.'.test',
            'investor_portal_enabled' => true,
            'investor_portal_domain' => 'investor-'.self::$prefix.'.test',
        ]);

        StorefrontSetting::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'site_type' => StorefrontSetting::SITE_BLADE,
            'notification_credentials' => [],
        ]);

        return $company;
    }

    private function tokenFor(User $owner): string
    {
        return MobileAppToken::issue($owner, 'test phone')[1];
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
