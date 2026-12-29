<?php

namespace Tests\Feature;

use App\Models\CompanyApiKey;
use App\Models\Customer;
use App\Models\StorefrontCustomerToken;
use App\Services\ResellerDomainDnsChecker;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\BuildsResellerTeam;
use Tests\TestCase;

/**
 * A reseller's own domain on StorX (docs/api/store-api.md "Own domains"): off unless the company allows own domains,
 * the portal's rules for which domain may be saved, live only once it points at the store's StorX address, and the
 * server's certificate question answers only for such a domain.
 */
class StorxOwnDomainApiTest extends TestCase
{
    use BuildsResellerTeam;
    use RefreshDatabase;

    protected string $key;

    protected function setUp(): void
    {
        parent::setUp();
        Queue::fake();
        $this->buildTeam();
        [, $this->key] = CompanyApiKey::generate($this->company, 'StorX', null, CompanyApiKey::SCOPE_RESELLER_PORTAL);
        $this->leader->forceFill(['storx_label' => 'lima'])->save();
        $this->member->forceFill(['storx_label' => 'mitu', 'reseller_custom_domain' => 'mitu-shop.com'])->save();
        $this->dns(false);
    }

    public function test_it_is_off_until_the_company_allows_own_domains(): void
    {
        $this->send('GET', 'store/domain')->assertOk()->assertJsonPath('data.enabled', false)->assertJsonPath('data.domain', null);
        $this->send('PATCH', 'store/domain', ['domain' => 'myshop.com'])->assertNotFound()->assertJsonPath('error', 'domains_off');
        $this->send('POST', 'store/domain/check')->assertNotFound();

        // Even a domain saved and checked before does nothing while it is off.
        $this->leader->forceFill(['reseller_custom_domain' => 'myshop.com', 'reseller_custom_domain_verified_at' => now()])->save();
        $this->lookup('myshop.com')->assertNotFound();
        $this->get('/api/v1/storx/tls-ask?domain=myshop.com')->assertNotFound();
        $this->store()->assertJsonPath('data.domain', null);
    }

    public function test_a_domain_is_saved_by_the_portals_rules_and_goes_live_once_it_points_at_the_store(): void
    {
        $this->company->forceFill(['reseller_custom_domains_enabled' => true])->save();

        foreach (['not a domain', 'team.example.test', 'mitu-shop.com'] as $bad) {
            $this->send('PATCH', 'store/domain', ['domain' => $bad])->assertStatus(422)->assertJsonValidationErrors('domain');
        }

        $this->send('PATCH', 'store/domain', ['domain' => 'https://www.MyShop.com/'])->assertOk()
            ->assertJsonPath('data.domain', 'myshop.com')->assertJsonPath('data.verified', false)->assertJsonPath('data.target', 'lima.storx.cc');

        // Not pointing at us yet: nothing is live.
        $this->send('POST', 'store/domain/check')->assertOk()->assertJsonPath('data.points', false)->assertJsonPath('data.live', false);
        $this->lookup('myshop.com')->assertNotFound();
        $this->get('/api/v1/storx/tls-ask?domain=myshop.com')->assertNotFound();

        $this->dns(true);
        $this->send('POST', 'store/domain/check')->assertOk()->assertJsonPath('data.points', true)->assertJsonPath('data.live', true);
        $this->lookup('myshop.com')->assertOk()->assertJsonPath('data.label', 'lima');
        $this->lookup('WWW.myshop.com')->assertOk()->assertJsonPath('data.label', 'lima');
        $this->get('/api/v1/storx/tls-ask?domain=myshop.com')->assertOk();
        $this->get('/api/v1/storx/tls-ask?domain=www.myshop.com')->assertOk();
        $this->get('/api/v1/storx/tls-ask?domain=random.example')->assertNotFound();
        $this->store()->assertJsonPath('data.domain', 'myshop.com');

        // A new domain must be checked again; the old one stops at once.
        $this->dns(false);
        $this->send('PATCH', 'store/domain', ['domain' => 'other-shop.com'])->assertOk()->assertJsonPath('data.verified', false);
        $this->lookup('myshop.com')->assertNotFound();
        $this->send('PATCH', 'store/domain', ['domain' => null])->assertOk()->assertJsonPath('data.domain', null);
    }

    public function test_the_server_can_name_another_host_to_point_domains_at(): void
    {
        $this->company->forceFill(['reseller_custom_domains_enabled' => true])->save();
        config(['services.storx.domain_target' => 'domains.storx.cc']);
        $this->app->instance(ResellerDomainDnsChecker::class, new class extends ResellerDomainDnsChecker
        {
            public function pointsToHost(string $domain, string $host): bool
            {
                return $host === 'domains.storx.cc';
            }
        });

        $this->send('PATCH', 'store/domain', ['domain' => 'myshop.com'])->assertOk()->assertJsonPath('data.target', 'domains.storx.cc');
        $this->send('POST', 'store/domain/check')->assertOk()->assertJsonPath('data.live', true);
    }

    public function test_a_switched_off_company_or_reseller_takes_the_domain_down(): void
    {
        $this->company->forceFill(['reseller_custom_domains_enabled' => true])->save();
        $this->leader->forceFill(['reseller_custom_domain' => 'myshop.com', 'reseller_custom_domain_verified_at' => now()])->save();
        $this->lookup('myshop.com')->assertOk();

        $this->leader->forceFill(['is_active' => false])->save();
        $this->lookup('myshop.com')->assertNotFound();
        $this->get('/api/v1/storx/tls-ask?domain=myshop.com')->assertNotFound();

        $this->leader->forceFill(['is_active' => true])->save();
        $this->company->forceFill(['reseller_custom_domains_enabled' => false])->save();
        $this->lookup('myshop.com')->assertNotFound();
    }

    protected function dns(bool $points): void
    {
        $this->app->instance(ResellerDomainDnsChecker::class, new class($points) extends ResellerDomainDnsChecker
        {
            public function __construct(protected bool $points) {}

            public function pointsToHost(string $domain, string $host): bool
            {
                return $this->points && $host === 'lima.storx.cc';
            }
        });
    }

    protected function lookup(string $host): TestResponse
    {
        return $this->getJson('/api/v1/storx/by-domain/'.$host, ['Authorization' => 'Bearer '.$this->key]);
    }

    protected function store(): TestResponse
    {
        return $this->getJson('/api/v1/stores/lima', ['Authorization' => 'Bearer '.$this->key]);
    }

    protected function send(string $method, string $path, array $body = [], ?Customer $as = null): TestResponse
    {
        return $this->json($method, '/api/v1/reseller/'.$path, $body, [
            'Authorization' => 'Bearer '.$this->key, 'X-Customer-Token' => StorefrontCustomerToken::issue($as ?? $this->leader)[1], 'X-Locale' => 'en',
        ]);
    }
}
