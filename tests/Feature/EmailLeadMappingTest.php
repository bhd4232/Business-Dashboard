<?php

namespace Tests\Feature;

use App\Filament\Pages\EmailInbox;
use App\Models\Company;
use App\Models\EmailAttachment;
use App\Models\EmailMailbox;
use App\Models\EmailMessage;
use App\Models\FormLead;
use App\Models\Lead;
use App\Models\Quotation;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Crm\QuotationPdfService;
use App\Services\Email\Inbox\EmailThreadActions;
use App\Services\Email\Inbox\InboundEmailService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Feature\Concerns\BuildsEmailInbox;
use Tests\TestCase;

/**
 * The e-mail inbox mapped onto the Noor Solar website's (step 1b part 2): an incoming mail is tied to a lead by the
 * "Q-" reference in its subject, else by the sender's newest lead, else to the sender's unfinished website form; staff
 * link a lead by reference or phone, unlink it, and a reply can carry the lead's newest quotation as a PDF. Awaiting
 * reply and done already exist (filter "Needs reply", status Closed).
 */
class EmailLeadMappingTest extends TestCase
{
    use BuildsEmailInbox;
    use RefreshDatabase;

    private Company $company;

    private EmailMailbox $mailbox;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->company = $this->makeCompany('Mail Co', 'mail-co');
        app(CompanyContext::class)->set($this->company);
        $this->makeSite($this->company);
        $this->mailbox = $this->makeMailbox($this->company, 'info@shop.test');
        $this->user = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);
        $this->user->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => 'sales_staff', 'is_default' => true]]);
        Auth::login($this->user);
    }

    public function test_the_quotation_reference_in_the_subject_wins_over_the_senders_newest_lead(): void
    {
        $quoted = $this->lead(['email' => 'other@buyer.test', 'source' => 'website']);
        $this->lead(['email' => 'rahim@buyer.test']); // newer, same sender

        $thread = $this->receive('Re: Your quotation '.$quoted->reference.' for 20 panels', 'rahim@buyer.test');

        $this->assertNotNull($quoted->reference);
        $this->assertSame($quoted->getKey(), (int) $thread->lead_id);
        $this->assertNull($thread->form_lead_id);
    }

    public function test_without_a_reference_the_senders_newest_lead_is_used_and_trash_is_ignored(): void
    {
        $older = $this->lead(['email' => 'Rahim@Buyer.test']);
        $newer = $this->lead(['email' => 'rahim@buyer.test']);
        $newer->delete(); // in Trash

        $thread = $this->receive('Price please', 'rahim@buyer.test');

        $this->assertSame($older->getKey(), (int) $thread->lead_id);
    }

    public function test_a_sender_with_no_lead_is_tied_to_their_unfinished_form(): void
    {
        $form = FormLead::query()->create([
            'capture_key' => 'k1', 'form_id' => 'contact', 'email' => 'karim@buyer.test', 'name' => 'Karim', 'status' => FormLead::STATUS_ABANDONED,
        ]);

        $thread = $this->receive('About my message', 'karim@buyer.test');

        $this->assertNull($thread->lead_id);
        $this->assertSame($form->getKey(), (int) $thread->form_lead_id);
    }

    public function test_staff_link_a_lead_by_reference_or_phone_and_unlink_it(): void
    {
        $lead = $this->lead(['source' => 'website', 'phone' => '01712345678']);
        $thread = $this->received('Hello', from: 'nobody@buyer.test');
        $page = Livewire::test(EmailInbox::class)->call('openThread', $thread->getKey());

        $page->set('leadLinkInput', $lead->reference)->call('linkLeadByInput');
        $this->assertSame($lead->getKey(), (int) $thread->fresh()->lead_id);

        $page->call('unlinkLead');
        $this->assertNull($thread->fresh()->lead_id);

        $page->set('leadLinkInput', '+880 1712-345678')->call('linkLeadByInput');
        $this->assertSame($lead->getKey(), (int) $thread->fresh()->lead_id);
    }

    public function test_a_lead_or_form_of_another_company_cannot_be_linked(): void
    {
        $thread = $this->received('Hello');
        $other = $this->makeCompany('Other Co', 'other-co');
        $foreignLead = Lead::withoutGlobalScopes()->create(['company_id' => $other->getKey(), 'name' => 'Them', 'phone' => '01800000000', 'source' => 'manual', 'status' => 'new']);
        $foreignForm = FormLead::withoutGlobalScopes()->create(['company_id' => $other->getKey(), 'capture_key' => 'x', 'form_id' => 'quote', 'phone' => '01800000000', 'status' => FormLead::STATUS_ABANDONED]);

        foreach ([fn () => app(EmailThreadActions::class)->linkLead($thread, $foreignLead), fn () => app(EmailThreadActions::class)->linkFormLead($thread, $foreignForm)] as $link) {
            try {
                $link();
                $this->fail('A record of another company was linked.');
            } catch (AuthorizationException) {
                // expected
            }
        }

        $this->assertNull($thread->fresh()->lead_id);
        $this->assertNull($thread->fresh()->form_lead_id);
    }

    public function test_a_reply_carries_the_leads_newest_quotation_as_a_pdf(): void
    {
        $lead = $this->lead(['source' => 'website']);
        Quotation::query()->create(['lead_id' => $lead->getKey(), 'status' => 'rejected', 'total_amount' => 100]);
        $quotation = Quotation::query()->create(['lead_id' => $lead->getKey(), 'status' => 'sent', 'total_amount' => 52000]);
        $thread = $this->received('Price for 20 panels', from: 'rahim@buyer.test');
        $thread->forceFill(['lead_id' => $lead->getKey()])->save();

        $this->assertSame($quotation->getKey(), app(QuotationPdfService::class)->latestFor($lead)?->getKey());

        $page = Livewire::test(EmailInbox::class)
            ->call('openThread', $thread->getKey())
            ->call('composeReply', $thread->messages()->firstOrFail()->getKey())
            ->assertSee('Attach quotation PDF')
            ->call('attachLatestQuotation');

        $draft = EmailMessage::query()->where('kind', EmailMessage::KIND_DRAFT)->sole();
        $file = EmailAttachment::query()->where('message_id', $draft->getKey())->sole();

        $this->assertSame(app(QuotationPdfService::class)->filename($quotation), $file->filename);
        $this->assertSame('application/pdf', $file->mime);
        $this->assertGreaterThan(500, $file->size);
        $page->assertSee($file->filename);
    }

    public function test_a_lead_without_quotation_offers_no_pdf(): void
    {
        $lead = $this->lead();
        $thread = $this->received('Hello', from: 'rahim@buyer.test');
        $thread->forceFill(['lead_id' => $lead->getKey()])->save();

        Livewire::test(EmailInbox::class)
            ->call('openThread', $thread->getKey())
            ->call('composeReply', $thread->messages()->firstOrFail()->getKey())
            ->assertDontSee('Attach quotation PDF');
    }

    private function lead(array $attributes = []): Lead
    {
        return Lead::query()->create($attributes + ['name' => 'Rahim', 'phone' => '0171'.random_int(1000000, 9999999), 'source' => 'manual', 'status' => 'new']);
    }

    private function receive(string $subject, string $from): \App\Models\EmailThread
    {
        $raw = "From: Buyer <{$from}>\r\nTo: info@shop.test\r\nSubject: {$subject}\r\nDate: Mon, 02 Nov 2026 10:42:00 +0600\r\n"
            ."Message-ID: <".uniqid('m', true)."@buyer.test>\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nHello\r\n";

        return app(InboundEmailService::class)->receive($this->mailbox, $raw)->message->thread->fresh();
    }
}
