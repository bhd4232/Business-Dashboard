<?php

namespace Tests\Feature;

use App\Jobs\SendPortalRequestEmailJob;
use App\Mail\ImsMessage;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\EmailLog;
use App\Models\StorefrontPortalRequest;
use App\Models\StorefrontSetting;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * The guest-post / backlink portal of the Next.js website (Tasneem move, step 2a): `GET /portal` shows whether it is
 * open, the site's domain rating, niches and contacts; `POST /portal/requests` saves a visitor's request with the
 * Tasneem Knit website's own rules (spam trap, closed portal, domain rating for an exchange, 5 in 15 minutes per
 * visitor) and mails the portal's contact address through the company's own e-mail account.
 */
class StorefrontApiPortalTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected StorefrontSetting $site;

    protected string $apiToken;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        [$this->company, $this->site, $this->apiToken] = $this->makeSite('Tasneem Knit Industry', 'tasneem');
        app(CompanyContext::class)->set($this->company);
    }

    public function test_a_portal_nobody_set_up_is_closed_and_empty(): void
    {
        $data = $this->show()->assertOk()->json('data');

        $this->assertFalse($data['open']);
        $this->assertNull($data['domain_rating']);
        $this->assertSame(['backlink_exchange', 'guest_post', 'page', 'ad'], $data['services']);
        $this->assertSame([], $data['niches']);
        $this->assertSame(['phone' => null, 'whatsapp' => null, 'email' => null], $data['contact']);
    }

    public function test_the_portal_shows_the_owners_settings(): void
    {
        $this->open(['portal_niches' => 'textile, garments, ,machinery', 'portal_dr_checked_at' => '2026-12-01']);

        $data = $this->show()->json('data');

        $this->assertTrue($data['open']);
        $this->assertSame(9, $data['domain_rating']);
        $this->assertSame(9, $data['min_partner_domain_rating']);
        $this->assertSame('2026-12-01', $data['domain_rating_checked_at']);
        $this->assertSame(['textile', 'garments', 'machinery'], $data['niches']);
        $this->assertSame('seo@tasneem.test', $data['contact']['email']);
    }

    public function test_a_request_is_saved_as_new_and_the_portal_email_is_told(): void
    {
        $this->open();

        $response = $this->send($this->request(['site_url' => 'partner.example.com']))->assertCreated();

        $row = StorefrontPortalRequest::query()->sole();
        $this->assertSame($row->getKey(), $response->json('data.id'));
        $this->assertSame(StorefrontPortalRequest::STATUS_NEW, $row->status);
        $this->assertSame('https://partner.example.com', $row->site_url, 'an address without http(s) is read as https');
        $this->assertSame('ali@partner.test', $row->email);
        $this->assertSame($this->company->getKey(), $row->company_id);
        $this->assertNotNull($row->ip_hash);
        $this->assertNotSame('203.0.113.9', $row->ip_hash, 'the visitor\'s address is kept only as a hash');

        Mail::assertSent(ImsMessage::class, fn (ImsMessage $mail): bool => $mail->hasTo('seo@tasneem.test')
            && collect($mail->lines)->contains(fn (string $line): bool => str_contains($line, 'https://partner.example.com')));
        $this->assertSame(EmailLog::KIND_PORTAL_ALERT, EmailLog::query()->sole()->kind);
    }

    public function test_no_contact_email_means_no_mail_job(): void
    {
        Queue::fake();
        $this->open(['portal_contact_email' => null]);

        $this->send($this->request())->assertCreated();

        Queue::assertNotPushed(SendPortalRequestEmailJob::class);
    }

    public function test_the_spam_trap_answers_as_saved_and_saves_nothing(): void
    {
        $this->open();

        $this->send($this->request(['website' => 'http://spam.test']))->assertCreated()->assertJsonPath('data.received', true);
        $this->send($this->request(['website2' => 'x']))->assertCreated();

        $this->assertSame(0, StorefrontPortalRequest::query()->count());
        Mail::assertNothingSent();
    }

    public function test_a_closed_portal_takes_nothing(): void
    {
        $this->send($this->request())->assertUnprocessable()->assertJsonPath('error', 'portal_closed');

        $this->assertSame(0, StorefrontPortalRequest::query()->count());
    }

    public function test_a_backlink_exchange_needs_a_domain_rating_at_least_the_sites_own(): void
    {
        $this->open();

        $this->send($this->request(['service' => 'backlink_exchange', 'site_dr' => null]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['site_dr']);

        $this->send($this->request(['service' => 'backlink_exchange', 'site_dr' => 8]))
            ->assertUnprocessable()
            ->assertJsonPath('error', 'domain_rating_too_low')
            ->assertJsonPath('min_domain_rating', 9);

        $this->send($this->request(['service' => 'backlink_exchange', 'site_dr' => 9]))->assertCreated();

        // A guest post needs no rating at all.
        $this->send($this->request(['service' => 'guest_post', 'site_dr' => null]))->assertCreated();

        $this->assertSame(2, StorefrontPortalRequest::query()->count());
    }

    public function test_a_request_needs_a_service_contacts_a_website_and_a_real_message(): void
    {
        $this->open();

        $this->send(['service' => 'banner', 'name' => '', 'email' => 'nope', 'phone' => '', 'site_url' => 'not a site', 'site_dr' => 101, 'message' => 'short'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['service', 'name', 'email', 'phone', 'site_url', 'site_dr', 'message']);
    }

    public function test_one_visitor_sends_at_most_five_requests_in_fifteen_minutes(): void
    {
        $this->open();

        foreach (range(1, 5) as $i) {
            $this->send($this->request(['client_ip' => '203.0.113.9']))->assertCreated();
        }

        $this->send($this->request(['client_ip' => '203.0.113.9']))->assertTooManyRequests();
        // Another visitor behind the same website server is not blocked.
        $this->send($this->request(['client_ip' => '198.51.100.4']))->assertCreated();
    }

    public function test_requests_and_settings_stay_inside_their_company(): void
    {
        [$other, $otherSite, $otherToken] = $this->makeSite('Noor Solar Energy', 'noor-solar');
        $otherSite->update(['portal_is_open' => true, 'portal_domain_rating' => 50]);
        $this->open();

        $this->send($this->request(['service' => 'backlink_exchange', 'site_dr' => 20]))->assertCreated();
        $this->assertSame(50, $this->show($otherToken)->json('data.domain_rating'));

        app(CompanyContext::class)->set($other);
        $this->assertSame(0, StorefrontPortalRequest::query()->count());
    }

    // ----------------------------------------------------------------- helpers

    protected function open(array $overrides = []): void
    {
        $this->site->update($overrides + [
            'portal_is_open' => true,
            'portal_domain_rating' => 9,
            'portal_contact_phone' => '01887683333',
            'portal_contact_whatsapp' => '+8801884611888',
            'portal_contact_email' => 'seo@tasneem.test',
        ]);
    }

    /** @return array<string, mixed> */
    protected function request(array $overrides = []): array
    {
        return $overrides + [
            'service' => 'guest_post',
            'name' => 'Ali',
            'email' => 'Ali@Partner.test',
            'phone' => '01712345678',
            'site_url' => 'https://partner.example.com',
            'site_dr' => 12,
            'niche' => 'textile',
            'message' => 'We would like to write about knitting machines.',
            'client_ip' => '203.0.113.9',
        ];
    }

    protected function show(?string $token = null): TestResponse
    {
        $response = $this->getJson('/api/v1/storefront/portal', ['Authorization' => 'Bearer '.($token ?? $this->apiToken)]);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    protected function send(array $data): TestResponse
    {
        $response = $this->postJson('/api/v1/storefront/portal/requests', $data, ['Authorization' => 'Bearer '.$this->apiToken]);
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    /** @return array{0: Company, 1: StorefrontSetting, 2: string} */
    protected function makeSite(string $name, string $slug): array
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => $slug,
            'domain' => $slug.'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => strtoupper(substr($slug, 0, 3)),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        $site = StorefrontSetting::query()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
            'notification_credentials' => [
                'mail_host' => 'smtp.example.test', 'mail_port' => 587, 'mail_encryption' => 'tls',
                'mail_username' => 'user', 'mail_password' => 'secret', 'mail_from_address' => 'hello@shop.test',
            ],
        ]);

        [, $token] = CompanyApiKey::generate($company);

        return [$company->fresh(), $site, $token];
    }
}
