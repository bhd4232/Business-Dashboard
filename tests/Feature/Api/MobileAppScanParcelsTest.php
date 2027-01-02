<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\CourierProvider;
use App\Models\Customer;
use App\Models\MobileAppToken;
use App\Models\Order;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/** Orders → scan parcels (ERP audit A5): the website's Scan parcels lookup and batch move, in the app. */
class MobileAppScanParcelsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'a-strong-password-1';

    private static int $prefix = 9970;

    private Company $company;

    /** @var array<string, string> */
    private array $headers;

    protected function setUp(): void
    {
        parent::setUp();

        config(['login_protection.enabled' => false, 'security.staff_two_factor_required' => false]);
        $this->company = $this->company('Tasneem Trading');
        $this->headers = $this->bearer($this->tokenFor($this->staff([$this->company], ['ims.office.access', 'sales.view', 'sales.update'], 'packer')));
    }

    public function test_a_scanned_code_finds_the_order_and_one_press_moves_the_batch_forward(): void
    {
        $first = $this->order();
        $second = $this->order(Order::STATUS_PROCESSING);
        $draft = $this->order(Order::STATUS_DRAFT);
        $this->in($this->company, function () use ($second): void {
            $provider = CourierProvider::query()->create(['company_id' => $this->company->id, 'name' => 'Steadfast', 'slug' => 'steadfast', 'driver' => CourierProvider::DRIVER_STEADFAST, 'credentials' => [], 'settings' => [], 'is_active' => true]);
            CourierBooking::query()->create(['company_id' => $this->company->id, 'courier_provider_id' => $provider->id, 'order_id' => $second->id, 'tracking_id' => 'TRK-2', 'provider_reference' => '1424108', 'recipient_name' => 'Rina', 'cod_amount' => 0, 'status' => CourierBooking::STATUS_BOOKED]);
        });
        $id = $this->company->id;

        // The stages offered leave out the ones that need a reason, as on the website.
        $stages = $this->getJson("/api/v1/app/office/orders/{$id}/scan", $this->headers)->assertOk()->assertJsonPath('order', null)->json('stages');
        $keys = array_column($stages, 'key');
        $this->assertContains(Order::STAGE_SHIPPING, $keys);
        foreach (Order::REASON_REQUIRED_STAGES as $needsReason) {
            $this->assertNotContains($needsReason, $keys);
        }

        // Invoice number (any case), or the courier's parcel ID / tracking code on the slip.
        $this->getJson("/api/v1/app/office/orders/{$id}/scan?code=".strtolower($first->order_number), $this->headers)->assertOk()
            ->assertJsonPath('order.id', $first->id)->assertJsonPath('order.customer_name', 'Rina');
        $this->getJson("/api/v1/app/office/orders/{$id}/scan?code=1424108", $this->headers)->assertOk()->assertJsonPath('order.id', $second->id);
        $this->getJson("/api/v1/app/office/orders/{$id}/scan?code=TRK-2", $this->headers)->assertOk()->assertJsonPath('order.id', $second->id);
        $this->getJson("/api/v1/app/office/orders/{$id}/scan?code=NO-SUCH", $this->headers)->assertNotFound()
            ->assertJsonPath('message', 'No order has the number NO-SUCH.');

        $moved = $this->postJson("/api/v1/app/office/orders/{$id}/scan/move", ['order_ids' => [$first->id, $second->id, $draft->id], 'stage' => Order::STAGE_SHIPPING], $this->headers)
            ->assertOk()
            ->assertJsonPath('message', '2 order(s) moved to '.Order::WORKFLOW_STAGES[Order::STAGE_SHIPPING])
            ->assertJsonCount(1, 'skipped')
            ->json();
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $moved['moved']);
        $this->assertStringStartsWith($draft->order_number.': ', $moved['skipped'][0]);
        $this->assertSame('shipping', $first->fresh()->workflowStage());
        $this->assertSame('shipping', $second->fresh()->workflowStage());
        $this->assertSame('draft', $draft->fresh()->status);

        // A stage that needs a reason is not accepted.
        $this->postJson("/api/v1/app/office/orders/{$id}/scan/move", ['order_ids' => [$first->id], 'stage' => Order::REASON_REQUIRED_STAGES[0]], $this->headers)->assertStatus(422);
    }

    public function test_it_needs_the_sales_update_permission_and_keeps_to_the_company(): void
    {
        $other = $this->company('Other Trading');
        $theirs = $this->order(Order::STATUS_CONFIRMED, $other);
        $id = $this->company->id;

        // Another company's invoice number is not found here.
        $this->getJson("/api/v1/app/office/orders/{$id}/scan?code={$theirs->order_number}", $this->headers)->assertNotFound();
        $this->postJson("/api/v1/app/office/orders/{$id}/scan/move", ['order_ids' => [$theirs->id], 'stage' => Order::STAGE_SHIPPING], $this->headers)
            ->assertOk()->assertJsonPath('moved', []);
        $this->assertNotSame('shipping', $theirs->fresh()->workflowStage());
        $this->getJson("/api/v1/app/office/orders/{$other->id}/scan", $this->headers)->assertNotFound();

        $viewer = $this->bearer($this->tokenFor($this->staff([$this->company], ['ims.office.access', 'sales.view'], 'viewer')));
        $this->getJson("/api/v1/app/office/orders/{$id}/scan", $viewer)->assertForbidden();
        $this->postJson("/api/v1/app/office/orders/{$id}/scan/move", ['order_ids' => [1], 'stage' => Order::STAGE_SHIPPING], $viewer)->assertForbidden();
    }

    // ---- helpers

    private function order(string $status = Order::STATUS_CONFIRMED, ?Company $company = null): Order
    {
        return $this->in($company ?? $this->company, function () use ($status): Order {
            $customer = Customer::query()->create(['name' => 'Rina', 'phone' => '0171'.random_int(1000000, 9999999), 'opening_balance' => 0, 'is_active' => true]);

            return Order::query()->create(['customer_id' => $customer->id, 'customer_name' => 'Rina', 'status' => $status, 'source' => Order::SOURCE_ADMIN]);
        });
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
