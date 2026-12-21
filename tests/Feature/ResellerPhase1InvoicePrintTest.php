<?php

namespace Tests\Feature;

use App\Http\Controllers\Reseller\ResellerOrderPrintController;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\TestCase;

/**
 * Phase 1 invoice print: a reseller can print only their own order's
 * invoice; another reseller of the SAME company gets a 404.
 */
class ResellerPhase1InvoicePrintTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_own_order_invoice_can_be_printed(): void
    {
        $company = Company::query()->create([
            'name' => 'Phase1 Co',
            'slug' => 'phase1-'.Str::random(6),
            'domain' => 'phase1-'.Str::random(6).'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => 'P1',
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'reseller_module_enabled' => true,
        ])->fresh();

        $makeReseller = fn (string $tag): Customer => Customer::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Reseller '.$tag,
            'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved',
            'reseller_slug' => 'reseller-'.$tag.'-'.Str::random(6),
            'business_name' => 'Shop '.$tag,
            'password' => Hash::make('secret-password'),
            'is_active' => true,
        ]);

        $a = $makeReseller('a');
        $b = $makeReseller('b');
        $buyer = Customer::query()->create([
            'company_id' => $company->getKey(),
            'name' => 'Buyer',
            'phone' => '018'.random_int(10000000, 99999999),
            'address' => 'Dhaka',
            'is_active' => true,
        ]);

        app(CompanyContext::class)->set($company);

        $order = Order::query()->create([
            'company_id' => $company->getKey(),
            'order_number' => 'A-INV-1',
            'customer_id' => $buyer->getKey(),
            'reseller_customer_id' => $a->getKey(),
            'customer_name' => $buyer->name,
            'order_date' => now(),
            'subtotal' => 500,
            'discount' => 0,
            'vat' => 0,
            'shipping_fee' => 0,
            'total_amount' => 500,
            'paid_amount' => 0,
            'due_amount' => 500,
            'status' => Order::STATUS_CONFIRMED,
            'source' => Order::SOURCE_STOREFRONT,
        ]);

        $controller = new ResellerOrderPrintController;

        $this->actingAs($a, 'customer');
        $view = $controller(Request::create('/portal/orders/'.$order->getKey().'/print'), (string) $order->getKey());
        $this->assertSame($order->getKey(), $view->getData()['order']->getKey());

        $this->actingAs($b, 'customer');
        $this->expectException(NotFoundHttpException::class);
        $controller(Request::create('/portal/orders/'.$order->getKey().'/print'), (string) $order->getKey());
    }
}
