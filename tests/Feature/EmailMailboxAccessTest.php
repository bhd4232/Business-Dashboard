<?php

namespace Tests\Feature;

use App\Filament\Pages\EmailInbox;
use App\Filament\Resources\Users\Pages\EditUser;
use App\Models\Company;
use App\Models\EmailMailbox;
use App\Models\EmailThread;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\Email\Inbox\EmailMailboxAccess;
use App\Services\Email\Inbox\EmailThreadActions;
use App\Services\Email\Inbox\InboundEmailResult;
use App\Services\Email\Inbox\InboundEmailService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Tests\Feature\Concerns\BuildsEmailInbox;
use Tests\TestCase;

/**
 * Which email mailboxes a staff member may open (owner request 2026-11-19: a sales admin sees the sales mailbox only):
 * the mailbox list, the address and Livewire's mailboxId, conversations and bulk actions, the unread badge, file
 * downloads, who can be given a conversation, who hears about new mail, and the user form that sets it.
 */
class EmailMailboxAccessTest extends TestCase
{
    use BuildsEmailInbox;
    use RefreshDatabase;

    private Company $company;

    /** The company's main address: opens first for anyone who may open it. */
    private EmailMailbox $mailbox;

    private EmailMailbox $sales;

    private User $user;

    /** Limited to the sales mailbox. */
    private User $limited;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        URL::forceScheme('https');
        $this->company = $this->makeCompany('Mail Co', 'mail-co');
        app(CompanyContext::class)->set($this->company);
        $this->mailbox = $this->makeMailbox($this->company, 'info@shop.test');
        $this->sales = $this->makeMailbox($this->company, 'sales@shop.test');
        $this->user = $this->staff();
        $this->limited = $this->staff();
        $this->limit($this->limited, [$this->sales]);
        Auth::login($this->limited);
    }

    // --- The page ---------------------------------------------------------------------------------------

    public function test_a_person_with_no_limit_opens_every_mailbox(): void
    {
        $this->received('Info enquiry', mailbox: $this->mailbox);
        $this->received('Sales enquiry', mailbox: $this->sales);
        Auth::login($this->user);

        $page = Livewire::test(EmailInbox::class)->assertSee('Info enquiry')->assertSee('info@shop.test');

        $this->assertCount(2, $page->instance()->mailboxes);
    }

    public function test_a_limited_person_sees_the_sales_mailbox_only(): void
    {
        $this->received('Info enquiry', mailbox: $this->mailbox);
        $this->received('Sales enquiry', mailbox: $this->sales);

        // The company's main address would open first; this person's first mailbox is the sales one.
        Livewire::test(EmailInbox::class)
            ->assertSee('Sales enquiry')
            ->assertDontSee('Info enquiry')
            ->assertDontSee('info@shop.test');
    }

    public function test_the_address_and_a_changed_mailbox_id_cannot_reach_another_mailbox(): void
    {
        $info = $this->received('Info enquiry', mailbox: $this->mailbox);
        $this->received('Sales enquiry', mailbox: $this->sales);

        Livewire::withQueryParams(['mailbox' => $this->mailbox->getKey(), 'thread' => $info->getKey()])
            ->test(EmailInbox::class)
            ->assertSee('Sales enquiry')
            ->assertDontSee('Info enquiry')
            ->assertSet('threadId', null);

        Livewire::test(EmailInbox::class)
            ->set('mailboxId', $this->mailbox->getKey())
            ->assertSee('Sales enquiry')
            ->assertDontSee('Info enquiry')
            ->call('switchMailbox', $this->mailbox->getKey())
            ->assertDontSee('Info enquiry');
    }

    public function test_a_conversation_of_another_mailbox_cannot_be_opened_or_changed(): void
    {
        $info = $this->received('Info enquiry', mailbox: $this->mailbox);

        Livewire::test(EmailInbox::class)
            ->call('openThread', $info->getKey())
            ->assertSet('threadId', null)
            ->call('perform', 'trash', [$info->getKey()])
            ->call('perform', 'delete', [$info->getKey()]);

        $this->assertSame(EmailThread::FOLDER_INBOX, $info->fresh()->folder);
        $this->assertSame(1, (int) $info->fresh()->unread_count, 'It was never opened, so it is still unread.');
    }

    public function test_a_person_who_is_given_no_mailbox_is_told_so_and_sees_nothing(): void
    {
        $this->received('Info enquiry', mailbox: $this->mailbox);
        $this->received('Sales enquiry', mailbox: $this->sales);
        $nobody = $this->staff();
        $this->limit($nobody, []);
        DB::table('company_user')->where('user_id', $nobody->getKey())->update(['email_mailbox_scope' => EmailMailboxAccess::SELECTED]);
        Auth::login($nobody);

        Livewire::test(EmailInbox::class)
            ->assertSee('No mailbox for you')
            ->assertDontSee('Info enquiry')
            ->assertDontSee('Sales enquiry')
            ->assertDontSee('Add a mailbox');
    }

    public function test_deleting_the_only_chosen_mailbox_never_opens_the_others(): void
    {
        $this->received('Info enquiry', mailbox: $this->mailbox);
        $this->sales->delete();

        Livewire::test(EmailInbox::class)->assertSee('No mailbox for you')->assertDontSee('Info enquiry');
    }

    public function test_the_unread_badge_counts_only_the_mailboxes_the_person_may_open(): void
    {
        $this->received('Info one', mailbox: $this->mailbox);
        $this->received('Info two', mailbox: $this->mailbox);
        $this->received('Sales one', mailbox: $this->sales);

        $this->assertSame('1', EmailInbox::getNavigationBadge());

        Auth::login($this->user);
        $this->assertSame('3', EmailInbox::getNavigationBadge());
    }

    // --- Files ------------------------------------------------------------------------------------------

    public function test_a_file_of_another_mailbox_does_not_download(): void
    {
        $session = ['current_company_id' => $this->company->getKey(), 'current_company_selection_explicit' => true];
        $info = $this->attach($this->received('Info with file', mailbox: $this->mailbox)->messages()->firstOrFail(), 'secret.pdf', 'PDF');
        $sales = $this->attach($this->received('Sales with file', mailbox: $this->sales)->messages()->firstOrFail(), 'offer.pdf', 'PDF');

        $this->actingAs($this->limited)->withSession($session)->get(route('email-attachments.download', $sales))->assertOk();
        $this->actingAs($this->limited)->withSession($session)->get(route('email-attachments.download', $info))->assertNotFound();
        $this->actingAs($this->user)->withSession($session)->get(route('email-attachments.download', $info))->assertOk();
    }

    // --- Giving a conversation --------------------------------------------------------------------------

    public function test_a_conversation_can_only_be_given_to_someone_who_may_open_its_mailbox(): void
    {
        $info = $this->received('Info enquiry', mailbox: $this->mailbox);
        $actions = app(EmailThreadActions::class);

        $this->assertTrue($actions->assign($info, $this->user)->is($info));

        $this->expectException(AuthorizationException::class);
        $actions->assign($info, $this->limited);
    }

    public function test_the_list_of_people_to_give_a_conversation_to_leaves_out_those_who_may_not_open_the_mailbox(): void
    {
        Auth::login($this->user);
        $this->received('Info enquiry', mailbox: $this->mailbox);
        $this->received('Sales enquiry', mailbox: $this->sales);

        $page = Livewire::test(EmailInbox::class);
        $this->assertTrue($page->instance()->staff->contains('id', $this->limited->getKey()) === false);
        $this->assertTrue($page->instance()->staff->contains('id', $this->user->getKey()));

        $page->call('switchMailbox', $this->sales->getKey());
        $this->assertTrue($page->instance()->staff->contains('id', $this->limited->getKey()));
    }

    // --- Alerts -----------------------------------------------------------------------------------------

    public function test_new_mail_alerts_only_people_who_may_open_that_mailbox(): void
    {
        $this->alertForNewMail($this->mailbox, 'Info question');

        $this->assertSame(0, $this->bells($this->limited), 'Mail to the info address is not for the sales person.');
        $this->assertSame(1, $this->bells($this->user));

        $this->alertForNewMail($this->sales, 'Sales question');

        $this->assertSame(1, $this->bells($this->limited));
        $this->assertSame(2, $this->bells($this->user));
    }

    // --- The user form ----------------------------------------------------------------------------------

    public function test_a_super_admin_limits_a_person_to_chosen_mailboxes_from_the_user_form(): void
    {
        $admin = User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
        $this->actingAs($admin);
        app(CompanyContext::class)->all();

        Livewire::test(EditUser::class, ['record' => $this->user->getKey()])
            ->assertFormSet(['email_mailbox_ids' => []])
            ->fillForm(['email_mailbox_ids' => [$this->sales->getKey()]])
            ->call('save')
            ->assertHasNoFormErrors();

        $access = app(EmailMailboxAccess::class);
        $this->assertSame([$this->sales->getKey()], $access->allowedIds($this->user->fresh(), $this->company->getKey()));

        // Clearing the choice opens every mailbox again.
        Livewire::test(EditUser::class, ['record' => $this->user->getKey()])
            ->assertFormSet(['email_mailbox_ids' => [$this->sales->getKey()]])
            ->fillForm(['email_mailbox_ids' => []])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertNull($access->allowedIds($this->user->fresh(), $this->company->getKey()));
        $this->assertSame(0, DB::table('email_mailbox_user')->where('user_id', $this->user->getKey())->count());
    }

    public function test_a_mailbox_of_a_company_the_person_is_not_in_is_ignored(): void
    {
        $other = $this->makeCompany('Other Co', 'other-co');
        $foreign = $this->makeMailbox($other, 'hello@other.test');

        app(EmailMailboxAccess::class)->sync($this->user, [$foreign->getKey()], [$this->company->getKey(), $other->getKey()]);

        $this->assertNull(app(EmailMailboxAccess::class)->allowedIds($this->user->fresh(), $this->company->getKey()), 'Nothing of this company was chosen, so it stays open.');
        $this->assertSame(0, DB::table('email_mailbox_user')->where('user_id', $this->user->getKey())->count());
    }

    // --- Helpers ----------------------------------------------------------------------------------------

    private function staff(): User
    {
        $user = User::factory()->create(['role' => 'sales_staff', 'is_active' => true]);
        $user->companies()->attach($this->company->getKey(), ['role' => 'sales_staff', 'is_default' => true]);

        return $user;
    }

    /** @param  array<int, EmailMailbox>  $mailboxes */
    private function limit(User $user, array $mailboxes): void
    {
        app(EmailMailboxAccess::class)->sync($user, array_map(fn (EmailMailbox $box): int => $box->getKey(), $mailboxes), [$this->company->getKey()]);
    }

    private function bells(User $user): int
    {
        return DB::table('notifications')->where('notifiable_id', $user->getKey())->count();
    }

    /** What InboundEmailService::receive() does after it kept a message: tell staff (the mail parser itself is not needed here). */
    private function alertForNewMail(EmailMailbox $mailbox, string $subject): void
    {
        $message = $this->received($subject, mailbox: $mailbox)->messages()->firstOrFail();
        $service = app(InboundEmailService::class);

        (new \ReflectionMethod($service, 'alert'))->invoke($service, $mailbox, $this->company, new InboundEmailResult($message, false, true));
    }
}
