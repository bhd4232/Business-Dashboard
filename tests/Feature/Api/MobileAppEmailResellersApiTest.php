<?php

namespace Tests\Feature\Api;

use App\Models\Company;
use App\Models\Customer;
use App\Models\EmailMailbox;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\MobileAppToken;
use App\Models\ResellerPayoutRequest;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class MobileAppEmailResellersApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake();
    }

    public function test_manager_reads_email_threads_and_sms_summary(): void
    {
        $company = $this->company('ZamZam');
        $manager = $this->staffOf($company, 'manager');
        $token = $this->tokenFor($manager);

        $thread = app(CompanyContext::class)->within($company, function () use ($company): EmailThread {
            $mailbox = EmailMailbox::query()->create([
                'company_id' => $company->id,
                'name' => 'Sales Inbox',
                'address' => 'sales@zamzam.test',
                'is_active' => true,
            ]);
            $t = EmailThread::query()->create([
                'company_id' => $company->id,
                'mailbox_id' => $mailbox->id,
                'subject' => 'Wholesale Inquiry',
                'snippet' => 'Need 50 solar fans',
                'folder' => EmailThread::FOLDER_INBOX,
                'status' => EmailThread::STATUS_OPEN,
                'contact_name' => 'Hasan',
                'contact_email' => 'hasan@buyer.test',
                'unread_count' => 1,
                'message_count' => 1,
                'last_message_at' => now(),
            ]);
            EmailMessage::query()->create([
                'company_id' => $company->id,
                'mailbox_id' => $mailbox->id,
                'thread_id' => $t->id,
                'kind' => EmailMessage::KIND_MESSAGE,
                'direction' => EmailMessage::IN,
                'from_name' => 'Hasan',
                'from_address' => 'hasan@buyer.test',
                'subject' => 'Wholesale Inquiry',
                'body_text' => 'Need 50 solar fans please.',
                'is_read' => false,
                'sent_at' => now(),
            ]);
            SmsLog::query()->create([
                'company_id' => $company->id,
                'kind' => SmsLog::KIND_ORDER_PLACED,
                'phone' => '01711000111',
                'message' => 'Order confirmed',
                'segments' => 1,
                'status' => SmsLog::STATUS_SENT,
            ]);

            return $t;
        });

        // The company's logo comes with its mailboxes, for the mail page's company switch (owner 2026-12-15).
        $company->forceFill(['logo' => 'logos/company-mail.png'])->save();

        $threads = $this->getJson('/api/v1/app/office/email/threads', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('unread_total', 1)
            ->assertJsonPath('items.0.id', $thread->id)
            ->assertJsonPath('items.0.mailbox_id', $thread->mailbox_id);
        $this->assertStringEndsWith('company-mail.png', (string) $threads->json('mailboxes.0.company_logo_url'));

        $this->getJson("/api/v1/app/office/email/threads/{$company->id}/{$thread->id}", $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('subject', 'Wholesale Inquiry')
            ->assertJsonCount(1, 'messages');

        $this->getJson('/api/v1/app/office/sms/summary', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('sent_today', 1)
            ->assertJsonCount(1, 'logs');

        // inventory_staff has no crm.view
        $inv = $this->staffOf($company, 'inventory_staff');
        $this->getJson('/api/v1/app/office/email/threads', $this->bearer($this->tokenFor($inv)))->assertStatus(403);
    }

    public function test_rejecting_a_reseller_in_the_app_keeps_the_note_as_the_reason_the_applicant_reads(): void
    {
        $company = $this->company('ZamZam');
        $token = $this->tokenFor($this->staffOf($company, 'manager'));
        $reseller = app(CompanyContext::class)->within($company, fn (): Customer => Customer::query()->create([
            'company_id' => $company->id, 'name' => 'Rafi', 'business_name' => 'Rafi Mart', 'phone' => '01788000222',
            'reseller_status' => 'pending', 'reseller_note' => 'My own note', 'is_active' => true,
        ]));

        $this->postJson("/api/v1/app/office/resellers/{$company->id}/{$reseller->id}/reject", ['note' => 'Address missing'], $this->bearer($token))
            ->assertOk();

        $reseller = Customer::withoutGlobalScopes()->withoutTrashed()->findOrFail($reseller->id);
        $this->assertSame('rejected', $reseller->reseller_status);
        $this->assertSame('Address missing', $reseller->reseller_rejection_reason);
        $this->assertSame('My own note', $reseller->reseller_note);
    }

    public function test_manager_approves_reseller_and_payout_request(): void
    {
        $company = $this->company('ZamZam');
        $manager = $this->staffOf($company, 'manager');
        $token = $this->tokenFor($manager);

        [$reseller, $payout] = app(CompanyContext::class)->within($company, function () use ($company): array {
            $r = Customer::query()->create([
                'company_id' => $company->id,
                'name' => 'Sajib',
                'business_name' => 'Sajib Mart',
                'phone' => '01788000111',
                'reseller_status' => 'pending',
                'is_active' => true,
            ]);
            $p = ResellerPayoutRequest::query()->create([
                'company_id' => $company->id,
                'customer_id' => $r->id,
                'amount' => 2500,
                'method' => 'bkash',
                'account_details' => '01788000111',
                'status' => ResellerPayoutRequest::STATUS_REQUESTED,
            ]);

            return [$r, $p];
        });

        $this->getJson('/api/v1/app/office/resellers', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('items.0.id', $reseller->id)
            ->assertJsonPath('items.0.can_approve', true);

        $this->postJson("/api/v1/app/office/resellers/{$company->id}/{$reseller->id}/approve", [], $this->bearer($token))
            ->assertOk();
        $this->assertSame('approved', $reseller->fresh()->reseller_status);

        $this->getJson('/api/v1/app/office/resellers/payout-requests', $this->bearer($token))
            ->assertOk()
            ->assertJsonPath('items.0.id', $payout->id)
            ->assertJsonPath('items.0.can_approve', true);

        $this->postJson("/api/v1/app/office/resellers/payout-requests/{$company->id}/{$payout->id}/approve", [], $this->bearer($token))
            ->assertOk();
        $this->assertSame(ResellerPayoutRequest::STATUS_APPROVED, $payout->fresh()->status);

        // Reject approved payout
        $this->postJson("/api/v1/app/office/resellers/payout-requests/{$company->id}/{$payout->id}/reject", ['note' => 'Duplicate'], $this->bearer($token))
            ->assertOk();
        $this->assertSame(ResellerPayoutRequest::STATUS_REJECTED, $payout->fresh()->status);

        // inventory_staff cannot view resellers
        $inv = $this->staffOf($company, 'inventory_staff');
        $this->getJson('/api/v1/app/office/resellers', $this->bearer($this->tokenFor($inv)))->assertStatus(403);
    }

    public function test_the_reseller_list_says_who_leads_and_who_is_in_whose_team(): void
    {
        $company = $this->company('ZamZam');
        $token = $this->tokenFor($this->staffOf($company, 'manager'));
        app(CompanyContext::class)->within($company, function () use ($company): void {
            $make = fn (string $name, string $phone, array $extra): Customer => tap((new Customer)->forceFill([
                'company_id' => $company->id, 'name' => $name, 'phone' => $phone, 'reseller_status' => 'approved', 'is_active' => true, ...$extra,
            ]))->save();
            $leader = $make('Lima', '01788000301', ['team_leader_status' => Customer::LEADER_APPROVED, 'referral_code' => 'lima']);
            $make('Mitu', '01788000302', ['referred_by_customer_id' => $leader->id]);
        });

        $items = collect($this->getJson('/api/v1/app/office/resellers', $this->bearer($token))->assertOk()->json('items'))->keyBy('name');

        $this->assertSame([null, 'approved', 1], [$items['Lima']['team_leader_name'], $items['Lima']['team_leader_status'], $items['Lima']['team_size']]);
        $this->assertSame(['Lima', 'none', 0], [$items['Mitu']['team_leader_name'], $items['Mitu']['team_leader_status'], $items['Mitu']['team_size']]);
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

    private function tokenFor(User $user): string
    {
        [, $plain] = MobileAppToken::issue($user, 'Test', '127.0.0.1');

        return $plain;
    }

    /** @return array<string, string> */
    private function bearer(string $token): array
    {
        return ['Authorization' => 'Bearer '.$token];
    }
}
