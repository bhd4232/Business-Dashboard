<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class CloudflareClientIpTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Route::get('/_test/client-ip', fn (\Illuminate\Http\Request $request) => $request->ip());
    }

    /** Traefik writes the address it saw (Cloudflare's edge) into X-Forwarded-For. */
    private function viaCloudflare(string $edge, ?string $visitor, array $extra = [])
    {
        $headers = $visitor === null ? [] : ['CF-Connecting-IP' => $visitor];

        return $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.10', 'HTTP_X_FORWARDED_FOR' => $edge] + $extra)
            ->withHeaders($headers)
            ->get('/_test/client-ip');
    }

    public function test_the_switch_is_off_by_default_and_the_header_is_ignored(): void
    {
        $this->assertFalse(config('security.cloudflare_proxy'));

        $this->viaCloudflare('172.64.10.1', '198.51.100.7')->assertOk()->assertSeeText('172.64.10.1');
    }

    public function test_with_the_switch_on_a_request_from_cloudflare_gets_the_visitor_ip(): void
    {
        config(['security.cloudflare_proxy' => true]);

        $this->viaCloudflare('172.64.10.1', '198.51.100.7')->assertOk()->assertSeeText('198.51.100.7');
    }

    public function test_an_ipv6_cloudflare_edge_and_an_ipv6_visitor_work(): void
    {
        config(['security.cloudflare_proxy' => true]);

        $this->viaCloudflare('2606:4700::1234', '2001:db8::7')->assertOk()->assertSeeText('2001:db8::7');
    }

    public function test_a_request_that_did_not_come_from_cloudflare_cannot_fake_the_header(): void
    {
        config(['security.cloudflare_proxy' => true]);

        // The proxy saw an ordinary address (someone skipping Cloudflare).
        $this->viaCloudflare('203.0.113.50', '198.51.100.7')->assertOk()->assertSeeText('203.0.113.50');
    }

    public function test_a_faked_cloudflare_address_earlier_in_the_chain_does_not_count(): void
    {
        config(['security.cloudflare_proxy' => true]);

        // Only the last entry, the hop our proxy really saw, is checked.
        $this->viaCloudflare('172.64.10.1, 203.0.113.50', '198.51.100.7')->assertOk()->assertDontSeeText('198.51.100.7');
    }

    public function test_a_missing_or_invalid_header_changes_nothing(): void
    {
        config(['security.cloudflare_proxy' => true]);

        $this->viaCloudflare('172.64.10.1', null)->assertOk()->assertSeeText('172.64.10.1');
        $this->viaCloudflare('172.64.10.1', 'not-an-ip')->assertOk()->assertSeeText('172.64.10.1');
    }
}
