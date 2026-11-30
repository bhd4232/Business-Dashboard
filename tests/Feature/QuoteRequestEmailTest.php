<?php

namespace Tests\Feature;

use App\Filament\Pages\EmailTemplates;
use App\Filament\Resources\Leads\LeadResource;
use App\Filament\Resources\StorefrontSettings\Pages\EditStorefrontSetting;
use App\Jobs\SendQuoteRequestEmailJob;
use App\Mail\ImsMessage;
use App\Mail\TemplatedEmail;
use App\Models\Company;
use App\Models\CompanyApiKey;
use App\Models\EmailLog;
use App\Models\Lead;
use App\Models\StorefrontSetting;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\EmailLogService;
use App\Services\EmailTemplateService;
use App\Services\QuoteRequestEmailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Step 4d: a new quotation request from the website mails the buyer an acknowledgment (only with wording the owner
 * wrote) and tells the staff addresses listed on the Next.js site row (only when there are some). The request is
 * saved first, whatever happens to the mail.
 */
class QuoteRequestEmailTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    protected StorefrontSetting $site;

    protected string $apiToken;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();
        [$this->company, $this->site, $this->apiToken] = $this->makeCompany('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);
    }

    // ------------------------------------------------------ nothing set up

    public function test_with_no_wording_and_no_staff_addresses_nothing_is_queued_or_sent_or_logged(): void
    {
        Queue::fake();

        $this->quote(['email' => 'rahim@example.test'])->assertCreated();

        Queue::assertNotPushed(SendQuoteRequestEmailJob::class);
        Mail::assertNothingSent();
        $this->assertSame(0, EmailLog::query()->count());
    }

    public function test_a_written_wording_or_a_staff_address_is_enough_to_queue_the_mails(): void
    {
        Queue::fake();
        $this->write('Thanks :name', 'Hi :name, :reference');

        $this->quote()->assertCreated();
        Queue::assertPushed(SendQuoteRequestEmailJob::class, 1);

        $this->write('', '');
        $this->site->forceFill(['quote_alert_emails' => 'boss@shop.test'])->save();

        $this->quote(['name' => 'Karim'])->assertCreated();
        Queue::assertPushed(SendQuoteRequestEmailJob::class, 2);
    }

    // ------------------------------------------------------ the buyer's mail

    public function test_the_buyer_gets_the_owners_wording_filled_in_and_it_is_logged(): void
    {
        $this->write('We received :reference', "Dear :name,\n\nItems: :items\n\n:company");

        $response = $this->quote([
            'name' => 'Rahim Uddin',
            'email' => 'rahim@example.test',
            'items' => [['name' => 'Jinko Panel', 'quantity' => '500 pcs']],
        ])->assertCreated();

        $reference = (string) $response->json('data.reference');

        Mail::assertSent(TemplatedEmail::class, 1);
        Mail::assertSent(TemplatedEmail::class, fn (TemplatedEmail $mail): bool => $mail->hasTo('rahim@example.test')
            && $mail->mailSubject === 'We received '.$reference
            && str_contains($mail->textBody, 'Dear Rahim Uddin')
            && str_contains($mail->textBody, 'Items: Jinko Panel × 500 pcs')
            && str_contains($mail->textBody, 'Noor Solar Energy')
            && str_contains($mail->htmlBody, 'Jinko Panel'));

        $log = EmailLog::query()->sole();
        $this->assertSame(EmailLog::KIND_QUOTE_REQUEST, $log->kind);
        $this->assertSame(EmailLog::STATUS_SENT, $log->status);
        $this->assertSame('rahim@example.test', $log->recipient);
    }

    public function test_a_buyer_without_an_email_address_is_skipped_and_the_log_says_why(): void
    {
        $this->write('We received :reference', 'Hi :name');

        $this->quote(['name' => 'No Mail'])->assertCreated();

        Mail::assertNothingSent();
        $log = EmailLog::query()->sole();
        $this->assertSame(EmailLog::KIND_QUOTE_REQUEST, $log->kind);
        $this->assertSame(EmailLog::STATUS_SKIPPED, $log->status);
        $this->assertSame(EmailLogService::REASON_NO_EMAIL, $log->reason);
    }

    public function test_a_buyer_who_asked_not_to_be_contacted_is_skipped(): void
    {
        $this->write('We received :reference', 'Hi :name');
        $lead = $this->lead(['email' => 'rahim@example.test', 'opted_out_at' => now()]);

        $this->assertSame(['customer' => false, 'staff' => 0], $this->service()->send($lead->id));

        Mail::assertNothingSent();
        $this->assertSame(EmailLogService::REASON_OPTED_OUT, EmailLog::query()->sole()->reason);
    }

    public function test_the_same_request_is_never_acknowledged_twice(): void
    {
        $this->write('We received :reference', 'Hi :name');
        $lead = $this->lead(['email' => 'rahim@example.test']);

        $this->assertTrue($this->service()->send($lead->id)['customer']);
        $this->assertFalse($this->service()->send($lead->id)['customer'], 'a retried job must not mail it again');

        Mail::assertSent(TemplatedEmail::class, 1);
        $this->assertContains(EmailLogService::REASON_DUPLICATE, EmailLog::query()->pluck('reason')->all());
    }

    public function test_sending_the_same_form_again_does_not_mail_again(): void
    {
        $this->write('We received :reference', 'Hi :name');
        $payload = ['email' => 'rahim@example.test', 'external_reference' => 'form-1'];

        $this->quote($payload)->assertCreated();
        $this->quote($payload)->assertOk();

        Mail::assertSent(TemplatedEmail::class, 1);
    }

    public function test_only_the_wording_is_needed_for_the_buyer_and_staff_addresses_alone_do_not_mail_the_buyer(): void
    {
        $this->site->forceFill(['quote_alert_emails' => 'boss@shop.test'])->save();

        $this->quote(['email' => 'rahim@example.test'])->assertCreated();

        Mail::assertNotSent(TemplatedEmail::class);
        Mail::assertSent(ImsMessage::class, 1);
    }

    // -------------------------------------------------------- the staff alert

    public function test_each_listed_staff_address_gets_the_alert_with_the_request_and_a_link(): void
    {
        $this->site->forceFill(['quote_alert_emails' => 'boss@shop.test, sales@shop.test;  Boss@Shop.test'])->save();

        $response = $this->quote([
            'name' => 'Rahim Uddin',
            'phone' => '01712345678',
            'email' => 'rahim@example.test',
            'company' => 'Rahim Ltd',
            'location' => 'Gazipur',
            'quantity' => '2 containers',
            'message' => 'Need it by March',
            'items' => [['name' => 'Jinko Panel', 'quantity' => '500 pcs']],
        ])->assertCreated();

        $lead = Lead::query()->where('reference', $response->json('data.reference'))->sole();

        Mail::assertSent(ImsMessage::class, 2);

        foreach (['boss@shop.test', 'sales@shop.test'] as $address) {
            Mail::assertSent(ImsMessage::class, function (ImsMessage $mail) use ($address, $lead): bool {
                $text = implode("\n", $mail->lines);

                return $mail->hasTo($address)
                    && $mail->heading === 'New quotation request '.$lead->reference
                    && $mail->companyName === 'Noor Solar Energy'
                    && str_contains($text, 'Request: '.$lead->reference)
                    && str_contains($text, 'Name: Rahim Uddin')
                    && str_contains($text, 'Phone: 01712345678')
                    && str_contains($text, 'Email: rahim@example.test')
                    && str_contains($text, 'Company: Rahim Ltd')
                    && str_contains($text, 'Location: Gazipur')
                    && str_contains($text, 'Quantity: 2 containers')
                    && str_contains($text, 'Items: Jinko Panel × 500 pcs')
                    && str_contains($text, 'Message: Need it by March')
                    && $mail->link === LeadResource::getUrl('view', ['record' => $lead], panel: 'admin');
            });
        }

        $this->assertSame(2, EmailLog::query()->where('kind', EmailLog::KIND_QUOTE_ALERT)->where('status', EmailLog::STATUS_SENT)->count());
    }

    public function test_the_alert_leaves_out_what_the_buyer_did_not_write(): void
    {
        $this->site->forceFill(['quote_alert_emails' => 'boss@shop.test'])->save();

        $this->quote(['name' => 'Rahim', 'phone' => '01712345678'])->assertCreated();

        Mail::assertSent(ImsMessage::class, function (ImsMessage $mail): bool {
            $text = implode("\n", $mail->lines);

            foreach (['Email:', 'Company:', 'Location:', 'Quantity:', 'Items:', 'Message:'] as $absent) {
                if (str_contains($text, $absent)) {
                    return false;
                }
            }

            return true;
        });
    }

    public function test_a_long_message_is_cut_in_the_alert(): void
    {
        $this->site->forceFill(['quote_alert_emails' => 'boss@shop.test'])->save();

        $this->quote(['message' => str_repeat('x', 3000)])->assertCreated();

        Mail::assertSent(ImsMessage::class, function (ImsMessage $mail): bool {
            $line = collect($mail->lines)->first(fn (string $line): bool => str_starts_with($line, 'Message: '));

            return $line !== null && mb_strlen($line) < 600;
        });
    }

    public function test_the_alert_and_the_buyers_mail_both_go_out_when_both_are_set_up(): void
    {
        $this->write('We received :reference', 'Hi :name');
        $this->site->forceFill(['quote_alert_emails' => 'boss@shop.test'])->save();

        $this->quote(['email' => 'rahim@example.test'])->assertCreated();

        Mail::assertSent(TemplatedEmail::class, 1);
        Mail::assertSent(ImsMessage::class, 1);
        $this->assertEqualsCanonicalizing(
            [EmailLog::KIND_QUOTE_REQUEST, EmailLog::KIND_QUOTE_ALERT],
            EmailLog::query()->pluck('kind')->all(),
        );
    }

    public function test_the_same_alert_is_never_sent_twice(): void
    {
        $this->site->forceFill(['quote_alert_emails' => 'boss@shop.test'])->save();
        $lead = $this->lead();

        $this->assertSame(1, $this->service()->send($lead->id)['staff']);
        $this->assertSame(0, $this->service()->send($lead->id)['staff']);

        Mail::assertSent(ImsMessage::class, 1);
        $this->assertContains(EmailLogService::REASON_DUPLICATE, EmailLog::query()->pluck('reason')->all());
    }

    public function test_the_alert_goes_only_to_the_addresses_of_the_requests_own_company(): void
    {
        [$other, $otherSite] = $this->makeCompany('Retail Co', 'retail-co');
        $otherSite->forceFill(['quote_alert_emails' => 'retail-boss@shop.test'])->save();
        $this->site->forceFill(['quote_alert_emails' => 'boss@shop.test'])->save();

        $this->quote()->assertCreated();

        Mail::assertSent(ImsMessage::class, 1);
        Mail::assertSent(ImsMessage::class, fn (ImsMessage $mail): bool => $mail->hasTo('boss@shop.test') && ! $mail->hasTo('retail-boss@shop.test'));
        $this->assertNotSame($other->getKey(), $this->company->getKey());
    }

    public function test_only_valid_addresses_are_used_and_at_most_five(): void
    {
        $this->site->forceFill(['quote_alert_emails' => 'a@x.test, not-an-address, b@x.test b@x.test c@x.test;d@x.test,e@x.test,f@x.test,g@x.test'])->save();

        $this->assertSame(
            ['a@x.test', 'b@x.test', 'c@x.test', 'd@x.test', 'e@x.test'],
            $this->site->fresh()->quoteAlertAddresses(),
        );

        $this->site->forceFill(['quote_alert_emails' => '  ,; '])->save();
        $this->assertSame([], $this->site->fresh()->quoteAlertAddresses());
    }

    // ----------------------------------------------------- when mail cannot go

    public function test_with_no_email_account_the_mails_are_logged_as_not_sent_and_the_request_is_kept(): void
    {
        $this->site->forceFill(['notification_credentials' => [], 'quote_alert_emails' => 'boss@shop.test'])->save();
        config(['mail.default' => 'log']);
        $this->write('We received :reference', 'Hi :name');

        $this->quote(['email' => 'rahim@example.test'])->assertCreated();

        Mail::assertNothingSent();
        $this->assertSame(1, Lead::query()->count());
        $logs = EmailLog::query()->get();
        $this->assertCount(2, $logs);
        $this->assertSame([EmailLogService::REASON_NOT_CONFIGURED], $logs->pluck('reason')->unique()->values()->all());
    }

    public function test_a_problem_queueing_the_mails_never_loses_the_request(): void
    {
        $this->mock(QuoteRequestEmailService::class, function ($mock): void {
            $mock->shouldReceive('dispatchFor')->once()->andThrow(new \RuntimeException('queue is down'));
        });

        $this->quote()->assertCreated();

        $this->assertSame(1, Lead::query()->count());
    }

    public function test_a_lead_from_another_source_or_in_trash_is_not_mailed(): void
    {
        $this->write('We received :reference', 'Hi :name');
        $this->site->forceFill(['quote_alert_emails' => 'boss@shop.test'])->save();

        $manual = $this->lead(['source' => 'facebook', 'reference' => null, 'email' => 'x@example.test']);
        $this->assertSame(['customer' => false, 'staff' => 0], $this->service()->send($manual->id));

        $trashed = $this->lead(['email' => 'y@example.test']);
        $trashed->delete();
        $this->assertSame(['customer' => false, 'staff' => 0], $this->service()->send($trashed->id));

        $this->assertSame(['customer' => false, 'staff' => 0], $this->service()->send(999999));
        Mail::assertNothingSent();
    }

    public function test_the_job_runs_in_the_requests_company_and_puts_the_previous_one_back(): void
    {
        $this->write('We received :reference', 'Hi :name');
        $lead = $this->lead(['email' => 'rahim@example.test']);
        [$other] = $this->makeCompany('Retail Co', 'retail-co');
        app(CompanyContext::class)->set($other);

        SendQuoteRequestEmailJob::dispatchSync($lead->id);

        Mail::assertSent(TemplatedEmail::class, 1);
        $this->assertSame($other->getKey(), app(CompanyContext::class)->id());
    }

    // ----------------------------------------------- the screens that set it up

    public function test_the_site_row_saves_valid_addresses_and_refuses_a_bad_one_or_more_than_five(): void
    {
        Auth::login(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        Livewire::test(EditStorefrontSetting::class, ['record' => $this->site->getKey()])
            ->set('data.quote_alert_emails', 'boss@shop.test, sales@shop.test')
            ->call('save')
            ->assertHasNoFormErrors();
        $this->assertSame('boss@shop.test, sales@shop.test', $this->site->fresh()->quote_alert_emails);

        Livewire::test(EditStorefrontSetting::class, ['record' => $this->site->getKey()])
            ->set('data.quote_alert_emails', 'boss@shop.test, nonsense')
            ->call('save')
            ->assertHasFormErrors(['quote_alert_emails']);

        Livewire::test(EditStorefrontSetting::class, ['record' => $this->site->getKey()])
            ->set('data.quote_alert_emails', 'a@x.test, b@x.test, c@x.test, d@x.test, e@x.test, f@x.test')
            ->call('save')
            ->assertHasFormErrors(['quote_alert_emails']);

        $this->assertSame('boss@shop.test, sales@shop.test', $this->site->fresh()->quote_alert_emails, 'a refused save changes nothing');
    }

    public function test_the_template_page_has_a_quotation_tab_and_saves_its_wording(): void
    {
        Auth::login(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $field = fn (string $part): string => EmailTemplates::field(EmailTemplateService::QUOTE_RECEIVED, $part);

        Livewire::test(EmailTemplates::class)
            ->assertSee(__('Quotation emails'))
            ->assertSee(__('Quotation request received'))
            ->fillForm([$field('subject') => 'We got :reference', $field('body') => 'Hi :name, thanks.'])
            ->call('save')
            ->assertHasNoFormErrors();

        $row = app(EmailTemplateService::class)->row($this->company->id, EmailTemplateService::QUOTE_RECEIVED);
        $this->assertSame('We got :reference', $row->subject);
        $this->assertSame(['name', 'reference', 'items', 'company'], array_keys(app(EmailTemplateService::class)->definitions()[EmailTemplateService::QUOTE_RECEIVED]['placeholders']));
    }

    // --------------------------------------------------------------- helpers

    protected function service(): QuoteRequestEmailService
    {
        return app(QuoteRequestEmailService::class);
    }

    protected function write(string $subject, string $body): void
    {
        app(EmailTemplateService::class)->save($this->company->id, [EmailTemplateService::QUOTE_RECEIVED => ['subject' => $subject, 'body' => $body]]);
        Cache::flush();
    }

    /** A website request made straight in the database (no mail is queued for it). */
    protected function lead(array $attributes = []): Lead
    {
        return Lead::query()->create($attributes + [
            'name' => 'Rahim',
            'phone' => '01712345678',
            'source' => 'website',
            'status' => 'new',
        ]);
    }

    protected function quote(array $data = []): TestResponse
    {
        $response = $this->postJson(
            '/api/v1/storefront/quote-requests',
            array_merge(['name' => 'Rahim', 'phone' => '01712345678'], $data),
            ['Authorization' => 'Bearer '.$this->apiToken],
        );

        // The API clears its company when the call ends; the test goes on as that company's admin.
        app(CompanyContext::class)->set($this->company);

        return $response;
    }

    /** @return array{0: Company, 1: StorefrontSetting, 2: string} */
    protected function makeCompany(string $name, string $slug): array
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
            'customer_accounts_enabled' => true,
            'notification_credentials' => [
                'mail_host' => 'smtp.example.test', 'mail_port' => 587, 'mail_encryption' => 'tls',
                'mail_username' => 'user', 'mail_password' => 'secret', 'mail_from_address' => 'hello@shop.test',
            ],
        ]);

        [, $token] = CompanyApiKey::generate($company);

        return [$company->fresh(), $site, $token];
    }
}
