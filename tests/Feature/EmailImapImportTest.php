<?php

namespace Tests\Feature;

use App\Filament\Pages\EmailInboxSettings;
use App\Jobs\AiAutoReplyJob;
use App\Jobs\AutoReplyEmailJob;
use App\Jobs\ImportImapMailJob;
use App\Models\Company;
use App\Models\EmailAiRun;
use App\Models\EmailImport;
use App\Models\EmailMailbox;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Email\Inbox\Imap\ImapConnection;
use App\Services\Email\Inbox\Imap\ImapException;
use App\Services\Email\Inbox\Imap\ImapMailImporter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakeImapServer;
use Tests\TestCase;

/**
 * Importing the old (Hostinger) mailboxes over IMAP (owner request 2026-11-05): the read-only IMAP client, the importer (Inbox and
 * Sent, old dates, already read, no alert / rule / AI, de-duplicated, resumable, the password wiped) and the settings page action.
 */
class EmailImapImportTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private EmailMailbox $mailbox;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->company = Company::query()->create(['name' => 'Imp Co', 'slug' => 'imp-co', 'invoice_prefix' => 'IMP', 'currency' => 'BDT', 'timezone' => 'UTC', 'is_active' => true]);
        app(CompanyContext::class)->set($this->company);
        $this->mailbox = EmailMailbox::withoutGlobalScopes()->create([
            'company_id' => $this->company->getKey(), 'name' => 'Info', 'address' => 'info@shop.test', 'receive_mode' => EmailMailbox::RECEIVE_WEBHOOK, 'is_active' => true,
            'settings' => ['notify' => true, 'ai_auto_reply' => 'live'],
        ]);
    }

    // --- The IMAP client ----------------------------------------------------------------------------------

    public function test_the_client_lists_folders_ids_and_reads_a_message_without_changing_anything(): void
    {
        $raw = $this->mail('a1@x.test', 'Hello', 'rahim@x.test', 'info@shop.test', 'Tue, 03 Mar 2026 10:00:00 +0000');
        $connection = FakeImapServer::open(['INBOX' => [3 => $raw, 7 => $raw], 'INBOX.Sent' => []], sentFolders: ['INBOX.Sent']);
        $connection->login('info@shop.test', 'secret');

        $this->assertSame([['name' => 'INBOX', 'flags' => ['\\hasnochildren']], ['name' => 'INBOX.Sent', 'flags' => ['\\hasnochildren', '\\sent']]], $connection->folders());
        $this->assertSame(2, $connection->examine('INBOX'));
        $this->assertSame([3, 7], $connection->uids());
        $this->assertSame($raw, $connection->message(7));
        $this->assertNull($connection->message(99));

        // Only reads: BODY.PEEK keeps the old server's read marks, and nothing is stored, flagged, copied or deleted.
        foreach (FakeImapServer::$log as $command) {
            $this->assertMatchesRegularExpression('/^(LOGIN|LIST|EXAMINE|UID SEARCH ALL|UID FETCH \d+ \(BODY\.PEEK\[\]\))/', $command);
        }
    }

    public function test_a_wrong_password_is_reported_without_repeating_it(): void
    {
        $connection = FakeImapServer::open(['INBOX' => []], 'right');

        try {
            $connection->login('info@shop.test', 'wrong-pass');
            $this->fail('A wrong password must be refused.');
        } catch (ImapException $exception) {
            $this->assertStringNotContainsString('wrong-pass', $exception->getMessage());
        }
    }

    // --- The importer -------------------------------------------------------------------------------------

    public function test_the_inbox_and_sent_folder_are_copied_with_their_dates_already_read_and_without_alerts_or_ai(): void
    {
        Bus::fake();
        $import = $this->makeImport();

        $more = $this->runImport($import, [
            'INBOX' => [
                1 => $this->mail('c1@x.test', 'Wholesale price', 'rahim@x.test', 'info@shop.test', 'Mon, 02 Mar 2026 09:00:00 +0000'),
                2 => $this->mail('c2@x.test', 'Another thing', 'karim@x.test', 'info@shop.test', 'Tue, 03 Mar 2026 09:00:00 +0000'),
            ],
            'INBOX.Sent' => [
                1 => $this->mail('c3@x.test', 'Re: Wholesale price', 'info@shop.test', 'rahim@x.test', 'Mon, 02 Mar 2026 11:00:00 +0000', 'c1@x.test'),
            ],
            'INBOX.Trash' => [1 => $this->mail('c4@x.test', 'Thrown away', 'x@x.test', 'info@shop.test', 'Mon, 02 Mar 2026 12:00:00 +0000')],
        ], sent: ['INBOX.Sent']);

        $this->assertFalse($more);
        $import->refresh();
        $this->assertSame(EmailImport::DONE, $import->status);
        $this->assertSame([3, 3, 0, 0], [$import->total, $import->imported, $import->skipped, $import->failed]);
        $this->assertNull($import->getRawOriginal('password'), 'The password is removed when the import ends.');

        $messages = EmailMessage::query()->where('mailbox_id', $this->mailbox->getKey())->orderBy('message_id')->get();
        $this->assertCount(3, $messages);
        $this->assertSame(0, $messages->where('is_read', false)->count());
        $this->assertSame(['in', 'in', 'out'], $messages->pluck('direction')->all());
        $this->assertSame('2026-03-02 09:00:00', $messages->first()->sent_at->copy()->utc()->format('Y-m-d H:i:s'), 'The mail keeps its own date.');
        $this->assertSame(EmailMessage::STATUS_SENT, $messages->last()->status);

        // The reply we sent joined the conversation it answered; nothing is unread.
        $this->assertSame($messages[0]->thread_id, $messages[2]->thread_id);
        $this->assertSame(2, EmailThread::query()->count());
        $this->assertSame(0, (int) EmailThread::query()->sum('unread_count'));
        $this->assertSame(2, EmailThread::query()->where('folder', EmailThread::FOLDER_INBOX)->count());

        // Old mail alerts nobody and the AI never sees it.
        $this->assertSame(0, EmailAiRun::query()->count());
        Bus::assertNotDispatched(AutoReplyEmailJob::class);
        Bus::assertNotDispatched(AiAutoReplyJob::class);
        $this->assertNull($this->mailbox->fresh()->last_received_at);
    }

    public function test_starting_again_skips_what_is_already_held(): void
    {
        $folders = ['INBOX' => [1 => $this->mail('d1@x.test', 'Hi', 'rahim@x.test', 'info@shop.test', 'Mon, 02 Mar 2026 09:00:00 +0000')]];
        $this->runImport($this->makeImport(), $folders);

        $second = $this->makeImport();
        $this->runImport($second, $folders);

        $this->assertSame([1, 0, 1], [$second->fresh()->total, $second->fresh()->imported, $second->fresh()->skipped]);
        $this->assertSame(1, EmailMessage::query()->count());
    }

    public function test_a_run_that_runs_out_of_time_stops_and_carries_on_where_it_stopped(): void
    {
        $folders = ['INBOX' => [
            1 => $this->mail('e1@x.test', 'One', 'a@x.test', 'info@shop.test', 'Mon, 02 Mar 2026 09:00:00 +0000'),
            2 => $this->mail('e2@x.test', 'Two', 'b@x.test', 'info@shop.test', 'Mon, 02 Mar 2026 10:00:00 +0000'),
        ]];
        $import = $this->makeImport();

        $this->assertTrue($this->runImport($import, $folders, budget: -1), 'No time left: another round is needed.');
        $this->assertSame(EmailImport::RUNNING, $import->fresh()->status);
        $this->assertNotNull($import->fresh()->getRawOriginal('password'), 'The password stays while the import is not finished.');

        $this->assertFalse($this->runImport($import->fresh(), $folders));
        $this->assertSame(EmailImport::DONE, $import->fresh()->status);
        $this->assertSame(2, EmailMessage::query()->count());
    }

    public function test_an_unreadable_message_is_counted_and_the_rest_carry_on(): void
    {
        $import = $this->makeImport();
        $this->runImport($import, ['INBOX' => [
            1 => 'this is not an email at all',
            2 => $this->mail('f2@x.test', 'Fine', 'a@x.test', 'info@shop.test', 'Mon, 02 Mar 2026 10:00:00 +0000'),
        ]]);

        $this->assertSame([1, 1], [$import->fresh()->imported, $import->fresh()->failed]);
        $this->assertSame(EmailImport::DONE, $import->fresh()->status);
    }

    public function test_a_refused_login_stops_the_import_and_wipes_the_password(): void
    {
        $import = $this->makeImport('wrong');

        $this->runImport($import, ['INBOX' => []], password: 'right');

        $import->refresh();
        $this->assertSame(EmailImport::FAILED, $import->status);
        $this->assertNull($import->getRawOriginal('password'));
        $this->assertStringNotContainsString('wrong', (string) $import->error);
    }

    public function test_the_password_is_kept_encrypted(): void
    {
        $import = $this->makeImport('plain-secret');

        $this->assertStringNotContainsString('plain-secret', (string) $import->getRawOriginal('password'));
        $this->assertSame('plain-secret', $import->fresh()->password);
    }

    // --- The settings page --------------------------------------------------------------------------------

    public function test_the_import_button_starts_one_import_and_refuses_a_second_while_it_runs(): void
    {
        Queue::fake();
        Auth::login(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));

        $data = ['username' => 'info@shop.test', 'password' => 'secret', 'host' => 'imap.hostinger.com', 'port' => 993];
        $page = Livewire::test(EmailInboxSettings::class)->callAction('importMail', $data)->assertHasNoActionErrors();

        $this->assertSame(1, EmailImport::query()->count());
        Queue::assertPushed(ImportImapMailJob::class, 1);
        $this->assertSame($this->company->getKey(), EmailImport::query()->first()->company_id);

        $page->callAction('importMail', $data);
        $this->assertSame(1, EmailImport::query()->count(), 'A running import blocks another for the same mailbox.');
    }

    // --- Helpers ------------------------------------------------------------------------------------------

    private function makeImport(string $password = 'secret'): EmailImport
    {
        return EmailImport::query()->create([
            'company_id' => $this->company->getKey(), 'mailbox_id' => $this->mailbox->getKey(),
            'host' => 'imap.hostinger.com', 'port' => 993, 'username' => 'info@shop.test', 'password' => $password, 'status' => EmailImport::QUEUED,
        ]);
    }

    /** @param  array<string, array<int, string>>  $folders */
    private function runImport(EmailImport $import, array $folders, array $sent = [], string $password = 'secret', ?int $budget = null): bool
    {
        return app(ImapMailImporter::class)->run($import, fn (): ImapConnection => FakeImapServer::open($folders, $password, $sent), $budget);
    }

    private function mail(string $id, string $subject, string $from, string $to, string $date, ?string $replyTo = null): string
    {
        return "From: $from\r\nTo: $to\r\nSubject: $subject\r\nDate: $date\r\nMessage-ID: <$id>\r\n"
            .($replyTo === null ? '' : "In-Reply-To: <$replyTo>\r\nReferences: <$replyTo>\r\n")
            ."MIME-Version: 1.0\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\nBody of $subject\r\n";
    }
}
