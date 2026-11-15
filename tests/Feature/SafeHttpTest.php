<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Services\WooCommerceImportService;
use App\Support\SafeHttp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** SEC-07: an address taken from data or settings must never reach this server or the private network. */
class SafeHttpTest extends TestCase
{
    use RefreshDatabase;

    #[DataProvider('refusedAddresses')]
    public function test_a_non_public_address_is_refused(string $url): void
    {
        $this->assertFalse(SafeHttp::allows($url), $url);
    }

    public static function refusedAddresses(): array
    {
        return [
            'loopback' => ['http://127.0.0.1/admin'],
            'localhost' => ['http://localhost:8080/'],
            'cloud metadata' => ['http://169.254.169.254/latest/meta-data/'],
            'private 10' => ['https://10.0.0.5/a.jpg'],
            'private 192.168' => ['http://192.168.1.1/'],
            'ipv6 loopback' => ['http://[::1]/'],
            'decimal host' => ['http://2130706433/'],
            'hex host' => ['http://0x7f000001/'],
            'file scheme' => ['file:///etc/passwd'],
            'no scheme' => ['example.com/a.jpg'],
        ];
    }

    public function test_a_public_address_is_allowed(): void
    {
        $this->assertTrue(SafeHttp::allows('https://8.8.8.8/a.jpg'));
        $this->assertTrue(SafeHttp::allows('https://shop.example.test/a.jpg'));
    }

    public function test_the_woocommerce_import_does_not_fetch_an_image_from_a_private_address(): void
    {
        Http::fake(['*' => Http::response('secret', 200)]);

        $download = new \ReflectionMethod(WooCommerceImportService::class, 'downloadImage');
        $company = Company::query()->create(['name' => 'Safe Shop', 'slug' => 'safe-shop', 'invoice_prefix' => 'SS', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);

        $this->assertNull($download->invoke(app(WooCommerceImportService::class), 'http://169.254.169.254/latest/meta-data/x.jpg', $company, 'products'));
        Http::assertNothingSent();
    }
}
