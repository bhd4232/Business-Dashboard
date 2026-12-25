<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\EmailAttachment;
use App\Models\EmailMailbox;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\MobileAppToken;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** The app's mailbox (owner 2026-12-10): rich text, attachments, the files of a message, the alert switch. */
class MobileAppEmailComposeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
        Mail::fake();
        Storage::fake('local');
    }

    public function test_a_new_email_goes_with_rich_text_and_attachments(): void
    {
        $company = $this->company('Noor');
        $mailbox = $this->mailbox($company);
        $h = $this->bearer($this->staffOf($company, 'super_admin'));

        $this->post("/api/v1/app/office/email/{$company->id}/compose", [
            'mailbox_id' => $mailbox->id,
            'to' => 'buyer@x.test',
            'subject' => 'Price list',
            'body_html' => '<p><b>Hello</b> <script>alert(1)</script></p><ul><li>One</li></ul>',
            'attachments' => [UploadedFile::fake()->create('price.pdf', 30, 'application/pdf')],
        ], $h + ['Accept' => 'application/json'])->assertCreated();

        $sent = EmailMessage::withoutGlobalScopes()->where('direction', EmailMessage::OUT)->firstOrFail();
        $this->assertStringContainsString('<b>Hello</b>', (string) $sent->body_html);
        $this->assertStringNotContainsString('<script', (string) $sent->body_html);
        $this->assertSame(['price.pdf'], EmailAttachment::withoutGlobalScopes()->where('message_id', $sent->id)->pluck('filename')->all());
    }

    public function test_plain_text_still_works_and_a_too_big_file_is_refused(): void
    {
        $company = $this->company('Noor');
        $mailbox = $this->mailbox($company);
        $h = $this->bearer($this->staffOf($company, 'super_admin')) + ['Accept' => 'application/json'];

        $this->post("/api/v1/app/office/email/{$company->id}/compose", ['mailbox_id' => $mailbox->id, 'to' => 'a@x.test', 'subject' => 'Hi', 'body' => "Line 1\nLine 2"], $h)->assertCreated();

        $this->post("/api/v1/app/office/email/{$company->id}/compose", [
            'mailbox_id' => $mailbox->id, 'to' => 'a@x.test', 'subject' => 'Big', 'body' => 'x',
            'attachments' => [UploadedFile::fake()->create('big.zip', 13 * 1024)],
        ], $h)->assertStatus(422);
    }

    public function test_a_file_opens_only_for_people_who_may_open_its_mailbox(): void
    {
        $noor = $this->company('Noor');
        $other = $this->company('Other');
        $mailbox = $this->mailbox($noor);
        $file = app(CompanyContext::class)->within($noor, function () use ($noor, $mailbox): EmailAttachment {
            $thread = EmailThread::query()->create(['company_id' => $noor->id, 'mailbox_id' => $mailbox->id, 'subject' => 'Files', 'folder' => EmailThread::FOLDER_INBOX, 'status' => EmailThread::STATUS_OPEN]);
            $message = EmailMessage::query()->create(['company_id' => $noor->id, 'mailbox_id' => $mailbox->id, 'thread_id' => $thread->id, 'kind' => EmailMessage::KIND_MESSAGE, 'direction' => EmailMessage::IN, 'from_address' => 'a@x.test', 'subject' => 'Files']);
            $path = app(\App\Services\CompanyStorageService::class)->putPrivate($noor, 'email-attachments', 'f.bin', 'PDFDATA');

            return EmailAttachment::query()->create(['company_id' => $noor->id, 'message_id' => $message->id, 'filename' => 'a.pdf', 'mime' => 'application/pdf', 'size' => 7, 'path' => $path, 'is_inline' => false]);
        });

        $this->get("/api/v1/app/office/email/attachments/{$noor->id}/{$file->id}", $this->bearer($this->staffOf($noor, 'super_admin')))->assertOk();
        $this->getJson("/api/v1/app/office/email/attachments/{$other->id}/{$file->id}", $this->bearer($this->staffOf($other, 'manager')))->assertNotFound();
        $this->getJson("/api/v1/app/office/email/attachments/{$noor->id}/{$file->id}", $this->bearer($this->staffOf($noor, 'inventory_staff')))->assertNotFound();
    }

    public function test_the_alert_switch_follows_the_web_settings_rule(): void
    {
        $company = $this->company('Noor');
        $mailbox = $this->mailbox($company);

        $this->postJson("/api/v1/app/office/email/mailboxes/{$company->id}/{$mailbox->id}/notify", ['on' => false], $this->bearer($this->staffOf($company, 'manager')))->assertStatus(403);

        $this->postJson("/api/v1/app/office/email/mailboxes/{$company->id}/{$mailbox->id}/notify", ['on' => false], $this->bearer($this->staffOf($company, 'super_admin')))
            ->assertOk()->assertJsonPath('notify', false);
        $this->assertFalse((bool) $mailbox->fresh()->setting('notify'));

        $this->getJson('/api/v1/app/office/email/threads', $this->bearer($this->staffOf($company, 'super_admin')))
            ->assertOk()->assertJsonPath('mailboxes.0.notify', false)->assertJsonPath('mailboxes.0.can_change_notify', true);
    }

    private function mailbox(Company $company): EmailMailbox
    {
        return app(CompanyContext::class)->within($company, fn () => EmailMailbox::query()->create([
            'company_id' => $company->id, 'name' => 'Sales', 'address' => 'sales-'.$company->id.'@noor.test', 'is_active' => true,
        ]));
    }

    private function company(string $name): Company
    {
        return Company::query()->create(['name' => $name, 'slug' => strtolower($name).'-'.uniqid(), 'currency' => 'BDT', 'is_active' => true]);
    }

    private function staffOf(Company $company, string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->sync([$company->id => ['role' => $role, 'is_default' => true]]);

        return $user;
    }

    /** @return array<string, string> */
    private function bearer(User $user): array
    {
        return ['Authorization' => 'Bearer '.MobileAppToken::issue($user, 'Test', '127.0.0.1')[1]];
    }
}
