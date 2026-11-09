<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Customer;
use App\Services\CompanyContext;
use App\Support\ResellerReturningVisitor;
use Filament\Facades\Filament;
use Illuminate\Auth\Events\Login;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Tests\TestCase;

/**
 * Owner request 2026-11-06: the reseller portal host's front page ("/") sends a signed-in reseller to
 * the dashboard, a reseller who signed in before (signed out, or the session ended) to the sign-in page,
 * and only a new visitor to the landing page.
 */
class ResellerPortalFrontPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_new_visitor_sees_the_landing_page(): void
    {
        [, $host] = $this->portal('front-new.example.test');

        $this->get("https://{$host}/")->assertOk()->assertSee('data-reseller-guide', false);
    }

    public function test_a_signed_in_reseller_goes_straight_to_the_dashboard(): void
    {
        [$reseller, $host] = $this->portal('front-in.example.test');

        $response = $this->actingAs($reseller, 'customer')->get("https://{$host}/");

        $response->assertRedirect(Filament::getPanel('reseller')->getUrl());
        $this->assertStringContainsString('/portal', (string) $response->headers->get('Location'));
        $response->assertCookie(ResellerReturningVisitor::COOKIE);
    }

    public function test_a_pending_applicant_who_is_signed_in_is_sent_to_the_portal_too(): void
    {
        [$reseller, $host] = $this->portal('front-pending.example.test');
        $reseller->forceFill(['reseller_status' => 'pending'])->save();

        $this->actingAs($reseller->fresh(), 'customer')->get("https://{$host}/")
            ->assertRedirect(Filament::getPanel('reseller')->getUrl());
    }

    public function test_a_reseller_who_signed_in_before_but_is_signed_out_gets_the_sign_in_page(): void
    {
        [, $host] = $this->portal('front-back.example.test');

        $this->withCookie(ResellerReturningVisitor::COOKIE, '1')->get("https://{$host}/")
            ->assertRedirect(Filament::getPanel('reseller')->getLoginUrl());
    }

    public function test_an_account_that_can_no_longer_use_the_portal_is_not_sent_to_the_dashboard(): void
    {
        [$reseller, $host] = $this->portal('front-off.example.test');
        $reseller->forceFill(['is_active' => false])->save();

        // Signed in, but not allowed in any more: treated like a signed-out returning visitor, never a dashboard loop.
        $this->withCookie(ResellerReturningVisitor::COOKIE, '1')->actingAs($reseller->fresh(), 'customer')->get("https://{$host}/")
            ->assertRedirect(Filament::getPanel('reseller')->getLoginUrl());
    }

    public function test_the_guide_address_is_always_the_landing_page(): void
    {
        [$reseller, $host] = $this->portal('front-guide.example.test');

        $this->actingAs($reseller, 'customer')->withCookie(ResellerReturningVisitor::COOKIE, '1')
            ->get("https://{$host}/portal/guide")->assertOk()->assertSee('data-reseller-guide', false);
    }

    public function test_every_portal_sign_in_marks_the_browser(): void
    {
        [$reseller] = $this->portal('front-mark.example.test');

        Cookie::flushQueuedCookies();
        event(new Login('customer', $reseller, false));

        $this->assertTrue(Cookie::hasQueued(ResellerReturningVisitor::COOKIE));
    }

    public function test_a_sign_in_that_is_not_a_reseller_does_not_mark_the_browser(): void
    {
        [$reseller] = $this->portal('front-shopper.example.test');
        $reseller->forceFill(['reseller_status' => 'none'])->save();

        Cookie::flushQueuedCookies();
        event(new Login('customer', $reseller->fresh(), false));

        $this->assertFalse(Cookie::hasQueued(ResellerReturningVisitor::COOKIE));
    }

    /** @return array{0: Customer, 1: string} */
    protected function portal(string $domain): array
    {
        $company = Company::query()->create([
            'name' => 'Portal '.$domain, 'slug' => Str::slug($domain), 'domain' => $domain, 'domain_verified' => true,
            'invoice_prefix' => strtoupper(Str::random(4)), 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka',
            'is_active' => true, 'reseller_module_enabled' => true,
        ])->fresh();
        app(CompanyContext::class)->set($company);
        Filament::setCurrentPanel(Filament::getPanel('reseller'));

        $reseller = Customer::query()->create([
            'company_id' => $company->getKey(), 'name' => 'Front Reseller', 'phone' => '019'.random_int(10000000, 99999999),
            'reseller_status' => 'approved', 'reseller_slug' => 'shop-'.Str::lower(Str::random(6)), 'business_name' => 'Front Shop',
            'password' => Hash::make('secret-password'), 'is_active' => true,
        ]);

        return [$reseller, 'reseller.'.$domain];
    }
}
