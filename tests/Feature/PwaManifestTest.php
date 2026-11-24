<?php

namespace Tests\Feature;

use App\Models\Company;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Each panel (ERP, reseller portal, investor portal) installs as its own phone
 * app: a manifest per panel with the host company's name, the panel's own
 * start page / scope, and the head tags that point at it.
 */
class PwaManifestTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_reseller_manifest_names_the_host_company_and_scopes_to_the_portal(): void
    {
        $this->company('Alpha Trading', 'alpha.example.test');

        $response = $this->get('http://reseller.alpha.example.test/portal/manifest.webmanifest')->assertOk();

        $this->assertStringStartsWith('application/manifest+json', (string) $response->headers->get('Content-Type'));
        $response->assertJson([
            'name' => 'Alpha Trading Reseller',
            'start_url' => '/portal',
            'scope' => '/portal/',
            'display' => 'standalone',
        ]);
    }

    public function test_the_investor_manifest_names_the_host_company_and_scopes_to_the_investor_portal(): void
    {
        $this->company('Beta Capital', 'beta.example.test');

        $this->get('http://investor.beta.example.test/investor/manifest.webmanifest')
            ->assertOk()
            ->assertJson([
                'name' => 'Beta Capital Investor',
                'start_url' => '/investor',
                'scope' => '/investor/',
            ]);
    }

    public function test_the_admin_manifest_is_public_and_scopes_to_the_erp(): void
    {
        $this->company('Gamma ERP Co', 'gamma.example.test');

        $this->get('http://gamma.example.test/admin/manifest.webmanifest')
            ->assertOk()
            ->assertJson(['start_url' => '/admin', 'scope' => '/admin/']);
    }

    public function test_a_portal_manifest_is_a_404_on_a_host_that_is_not_that_portal(): void
    {
        $this->company('Delta Co', 'delta.example.test');

        $this->get('http://delta.example.test/portal/manifest.webmanifest')->assertNotFound();
        $this->get('http://delta.example.test/investor/manifest.webmanifest')->assertNotFound();
    }

    public function test_the_manifest_never_shows_another_companys_name(): void
    {
        $this->company('First Co', 'first.example.test');
        $this->company('Second Co', 'second.example.test');

        $this->get('http://reseller.second.example.test/portal/manifest.webmanifest')
            ->assertOk()
            ->assertJsonPath('name', 'Second Co Reseller');
    }

    public function test_the_login_page_links_the_manifest_and_shows_the_install_note(): void
    {
        $this->company('Epsilon Co', 'epsilon.example.test');

        $this->followingRedirects()
            ->get('http://investor.epsilon.example.test/investor')
            ->assertOk()
            ->assertSee('rel="manifest"', false)
            ->assertSee('/investor/manifest.webmanifest', false)
            ->assertSee('apple-mobile-web-app-capable', false)
            ->assertSee(__('Install this app on your phone'));
    }

    private function company(string $name, string $domain): Company
    {
        return Company::query()->create([
            'name' => $name,
            'slug' => Str::slug($domain),
            'domain' => $domain,
            'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
            'investor_portal_enabled' => true,
            'reseller_module_enabled' => true,
        ]);
    }
}
