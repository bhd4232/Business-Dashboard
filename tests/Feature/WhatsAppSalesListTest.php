<?php

namespace Tests\Feature;

use App\Filament\Pages\Inbox;
use App\Filament\Pages\WhatsAppSalesList;
use App\Models\ChaseMark;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Models\ConversationMessage;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Order;
use App\Models\User;
use App\Models\UserRole;
use App\Services\CompanyContext;
use App\Services\Crm\ChatSalesListService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use Tests\TestCase;

/** The sales list made from the WhatsApp chats (owner request 2026-12-24). */
class WhatsAppSalesListTest extends TestCase
{
    use RefreshDatabase;

    private Company $company;

    private ConversationChannel $web;

    private ConversationChannel $cloud;

    protected function setUp(): void
    {
        parent::setUp();
        $this->company = $this->makeCompany('Sales Co', 'sales-co', 'SC');
        app(CompanyContext::class)->set($this->company);
        $this->web = $this->channel('web', 'web-1');
        $this->cloud = $this->channel('cloud', '1000001');
    }

    public function test_one_number_is_one_row_with_the_newest_chat_and_hidden_ids_are_left_out(): void
    {
        $this->chat('8801711000001', daysAgo: 9, channel: $this->web);
        $newest = $this->chat('8801711000001', daysAgo: 1, channel: $this->cloud, last: 'outgoing');
        $lidOnly = $this->chat('8801711000002', channel: $this->web);
        $lidOnly->forceFill(['contact_phone' => null, 'external_contact_id' => '12345@lid'])->save();

        $rows = $this->rows();

        $this->assertCount(1, $rows);
        $this->assertSame($newest->getKey(), $rows[0]->getKey());
        $this->assertSame('1711000001', $rows[0]->phone_key);
        $this->assertSame('outgoing', $rows[0]->last_direction);
    }

    public function test_waiting_means_the_last_message_is_the_customers_and_notes_do_not_count(): void
    {
        $waiting = $this->chat('8801711000001', last: 'incoming');
        $answered = $this->chat('8801711000002', last: 'outgoing');
        $this->message($waiting, 'outgoing', 'Call them tomorrow', minutesAgo: 0, type: 'note');

        $this->assertSame([$waiting->getKey()], $this->keys('waiting'));
        $this->assertNotContains($answered->getKey(), $this->keys('waiting'));
    }

    public function test_orders_are_matched_by_phone_or_the_linked_customer_and_cancelled_ones_do_not_count(): void
    {
        $bought = $this->chat('8801711000001');
        $this->order('01711-000001', daysAgo: 200);

        $cancelledOnly = $this->chat('8801711000002');
        $this->order('01711000002', status: Order::STATUS_CANCELLED);

        $linked = $this->chat('8801711000003');
        $other = $this->order('01999000000', daysAgo: 5);
        $linked->forceFill(['customer_id' => $other->customer_id])->save();

        $this->assertSame([$cancelledOnly->getKey()], $this->keys('no_order'));
        $this->assertSame([$bought->getKey()], $this->keys('old_buyers', 90));
        $this->assertEqualsCanonicalizing([$bought->getKey(), $linked->getKey()], $this->keys('old_buyers', 1));
        $this->assertSame([], $this->keys('old_buyers', 365));
        $this->assertSame(1, $this->rows()->firstWhere('phone_key', '1711000001')->orders_count);
    }

    public function test_opted_out_people_are_left_out_even_from_trash(): void
    {
        $kept = $this->chat('8801711000001');
        $this->chat('8801711000002');
        $this->chat('8801711000003');
        Customer::query()->create(['name' => 'Stop', 'phone' => '01711000002', 'opening_balance' => 0, 'is_active' => true])
            ->forceFill(['opted_out_at' => now()])->save();
        $lead = Lead::query()->create(['name' => 'Stop too', 'phone' => '+880 1711-000003', 'status' => 'new', 'source' => 'whatsapp']);
        $lead->forceFill(['opted_out_at' => now()])->save();
        $lead->delete();

        $this->assertSame([$kept->getKey()], $this->keys());
    }

    public function test_mentions_are_searched_in_the_customers_own_messages(): void
    {
        $asked = $this->chat('8801711000001', body: 'Solar fan er dam koto?');
        $told = $this->chat('8801711000002', body: 'Hello');
        $this->message($told, 'outgoing', 'We have a new solar fan', minutesAgo: 30);

        $service = app(ChatSalesListService::class);

        $this->assertSame([$asked->getKey()], $service->mentioning($service->query(), 'solar fan')->pluck('conversations.id')->all());
    }

    public function test_a_contacted_number_stays_hidden_until_the_customer_writes_again(): void
    {
        $chat = $this->chat('8801711000001', daysAgo: 2);
        $service = app(ChatSalesListService::class);
        $shown = fn (): array => $service->notYetContacted($service->query())->pluck('conversations.id')->all();

        $service->markContacted($chat);
        $this->assertSame([], $shown());
        $this->assertSame('8801711000001', ChaseMark::query()->value('phone'), 'the same key as the To chase list');

        $this->travel(1)->minute();
        $this->message($chat, 'outgoing', 'As we said on the phone', minutesAgo: 0);
        $chat->forceFill(['last_message_at' => now()])->save();
        $this->assertSame([], $shown(), 'our own message does not bring them back');

        $this->travel(1)->minute();
        $this->message($chat, 'incoming', 'One more question', minutesAgo: 0);
        $chat->forceFill(['last_message_at' => now()])->save();
        $this->assertSame([$chat->getKey()], $shown());

        $service->unmarkContacted($chat);
        $this->assertSame(0, ChaseMark::query()->count());
    }

    public function test_another_companys_chats_never_appear(): void
    {
        $mine = $this->chat('8801711000001');
        $other = $this->makeCompany('Other Co', 'other-co', 'OC');
        app(CompanyContext::class)->set($other);
        $theirs = $this->channel('web', 'web-2');
        $this->chat('8801711000002', channel: $theirs);
        $this->chat('8801711000001', channel: $theirs, daysAgo: 0);
        $this->order('01711000001');

        app(CompanyContext::class)->set($this->company);

        $this->assertSame([$mine->getKey()], $this->keys());
        $this->assertSame([$mine->getKey()], $this->keys('no_order'), 'another company\'s order is not ours');
    }

    public function test_the_page_lists_filters_and_marks_people(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $waiting = $this->chat('8801711000001', name: 'Waiting Person', last: 'incoming');
        $answered = $this->chat('8801711000002', name: 'Answered Person', last: 'outgoing');

        Livewire::test(WhatsAppSalesList::class)
            ->assertOk()
            ->assertCanSeeTableRecords([$waiting, $answered])
            ->set('activeTab', 'waiting')
            ->assertCanSeeTableRecords([$waiting])
            ->assertCanNotSeeTableRecords([$answered])
            ->assertTableActionHasUrl('call', 'tel:+8801711000001', $waiting)
            ->assertTableActionHasUrl('whatsapp', 'https://wa.me/8801711000001', $waiting)
            ->callTableAction('markContacted', $waiting)
            ->assertCanNotSeeTableRecords([$waiting]);

        $this->assertSame(1, ChaseMark::query()->count());
    }

    public function test_the_csv_holds_the_filtered_rows_and_needs_crm_manage(): void
    {
        UserRole::query()->create(['name' => 'CRM Reader', 'slug' => 'crm_reader', 'permissions' => ['dashboard.view', 'crm.view'], 'is_active' => true]);
        $reader = $this->staff('crm_reader');
        $this->chat('8801711000001', name: '=cmd', last: 'incoming');
        $this->chat('8801711000002', last: 'outgoing');
        $this->order('01711000001', daysAgo: 3);

        Livewire::actingAs($reader)->test(WhatsAppSalesList::class)->assertOk()->assertActionHidden('downloadCsv')
            ->call('downloadCsv')->assertForbidden();

        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $page = Livewire::test(WhatsAppSalesList::class)->set('activeTab', 'waiting');

        ob_start();
        $page->instance()->downloadCsv()->sendContent();
        $csv = (string) ob_get_clean();
        $lines = array_values(array_filter(explode("\n", $csv)));

        $this->assertCount(2, $lines);
        $this->assertSame('name,phone,last_message,waiting_for_reply,orders,last_order,contacted,labels', ltrim($lines[0], "\xEF\xBB\xBF"));
        $this->assertStringStartsWith("'=cmd,8801711000001,", $lines[1], 'a name typed by a stranger never runs as a formula');
        $this->assertStringContainsString(',yes,1,'.now()->subDays(3)->toDateString().',', $lines[1]);
    }

    public function test_the_tabs_count_and_split_the_numbers_from_one_read(): void
    {
        $this->chat('8801711000001', last: 'incoming');
        $this->chat('8801711000002', last: 'outgoing');
        $old = $this->chat('8801711000003', last: 'outgoing');
        $this->order('01711000003', daysAgo: 200);
        $done = $this->chat('8801711000004', last: 'incoming');
        $service = app(ChatSalesListService::class);
        $service->markContacted($done);

        $this->assertSame(['all' => 3, 'waiting' => 1, 'no_order' => 2, 'old_buyers' => 1, 'contacted' => 1], $service->counts(90, false));
        $this->assertSame(['all' => 4, 'waiting' => 2, 'no_order' => 3, 'old_buyers' => 1, 'contacted' => 1], $service->counts(90, true));
        $this->assertSame(0, $service->counts(365, false)['old_buyers']);
        $this->assertSame([$done->getKey()], $service->contacted($service->query())->pluck('conversations.id')->all());
        $this->assertSame([$old->getKey()], $this->keys('old_buyers', 90));
    }

    public function test_contacted_people_have_their_own_tab_and_can_be_listed_with_the_rest(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $open = $this->chat('8801711000001', name: 'Open Person');
        $done = $this->chat('8801711000002', name: 'Done Person');
        app(ChatSalesListService::class)->markContacted($done);

        // The badge of the "All" tab: contacted people are not counted until they are asked for.
        $all = fn (Testable $page): ?string => $page->instance()->getCachedTabs()['all']->getBadge();
        $page = Livewire::test(WhatsAppSalesList::class);
        $this->assertSame('1', $all($page));
        $this->assertSame('2', $all($page->filterTable('include_contacted')));
        $this->assertSame('1', $all($page->removeTableFilters()));
        $this->assertNull($all($page->callTableAction('markContacted', $open)));
        $this->assertSame('1', $all($page->set('activeTab', 'contacted')->callTableAction('undoContacted', $open)->set('activeTab', 'all')));
        app(ChatSalesListService::class)->unmarkContacted($open);

        Livewire::test(WhatsAppSalesList::class)
            ->assertCanSeeTableRecords([$open])
            ->assertCanNotSeeTableRecords([$done])
            ->filterTable('include_contacted')
            ->assertCanSeeTableRecords([$open, $done])
            ->removeTableFilters()
            ->set('activeTab', 'contacted')
            ->assertCanSeeTableRecords([$done])
            ->assertCanNotSeeTableRecords([$open])
            ->assertTableActionHidden('markContacted', $done)
            ->callTableAction('undoContacted', $done)
            ->assertCanNotSeeTableRecords([$done])
            ->assertSee('Nobody is marked as contacted.');

        $this->assertSame(0, ChaseMark::query()->count());
    }

    public function test_old_buyers_follow_the_chosen_days_and_search_takes_bangla_digits(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $long = $this->chat('8801711000001', name: 'Long Ago');
        $this->order('01711000001', daysAgo: 200);
        $lately = $this->chat('8801711000002', name: 'Lately');
        $this->order('01711000002', daysAgo: 45);

        Livewire::test(WhatsAppSalesList::class)
            ->set('activeTab', 'old_buyers')
            ->assertCanSeeTableRecords([$long])
            ->assertCanNotSeeTableRecords([$lately])
            ->filterTable('old', ['days' => 30])
            ->assertCanSeeTableRecords([$long, $lately])
            ->searchTable('০১৭১১০০০০০২')
            ->assertCanSeeTableRecords([$lately])
            ->assertCanNotSeeTableRecords([$long]);
    }

    public function test_the_page_is_in_bangla_with_one_row_button(): void
    {
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]));
        $chat = $this->chat('8801711000001', name: 'Waiting Person', last: 'incoming');
        $this->order('01711000001', daysAgo: 3);
        $this->app->setLocale('bn');

        Livewire::test(WhatsAppSalesList::class)
            ->assertSee(__('Waiting for our reply'))
            ->assertSee(__('Never ordered'))
            ->assertSee('১টি অর্ডার')
            ->assertTableColumnFormattedStateSet('orders_count', '১', $chat)
            ->assertSeeHtml('zz-sales-list-card')
            ->assertTableActionHasUrl('chat', Inbox::getUrl(['conversation' => $chat->getKey(), 'status' => 'all']), $chat);

        $this->app->setLocale('en');
    }

    public function test_the_page_needs_crm_view(): void
    {
        UserRole::query()->create(['name' => 'No CRM', 'slug' => 'no_crm', 'permissions' => ['dashboard.view'], 'is_active' => true]);
        $this->actingAs($this->staff('no_crm'));

        $this->assertFalse(WhatsAppSalesList::canAccess());
        Livewire::test(WhatsAppSalesList::class)->assertForbidden();
    }

    private function makeCompany(string $name, string $slug, string $prefix): Company
    {
        return Company::query()->create(['name' => $name, 'slug' => $slug, 'invoice_prefix' => $prefix, 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
    }

    private function channel(string $type, string $externalId): ConversationChannel
    {
        return ConversationChannel::query()->create([
            'provider' => 'whatsapp', 'connection_type' => $type, 'external_id' => $externalId,
            'display_name' => $externalId, 'is_active' => true,
        ]);
    }

    private function chat(string $phone, int $daysAgo = 1, ?ConversationChannel $channel = null, string $last = 'incoming', string $body = 'Hi', ?string $name = null): Conversation
    {
        $at = now()->subDays($daysAgo);
        $chat = Conversation::query()->create([
            'channel_id' => ($channel ?? $this->web)->getKey(), 'provider' => 'whatsapp', 'external_contact_id' => $phone,
            'contact_phone' => $phone, 'contact_name' => $name, 'status' => 'open', 'last_message_at' => $at,
        ]);
        ConversationMessage::query()->create([
            'conversation_id' => $chat->getKey(), 'direction' => $last, 'type' => 'text', 'body' => $body,
            'delivery_status' => $last === 'incoming' ? 'received' : 'sent', 'sent_at' => $at,
        ]);

        return $chat;
    }

    private function message(Conversation $chat, string $direction, string $body, int $minutesAgo, string $type = 'text'): void
    {
        ConversationMessage::query()->create([
            'conversation_id' => $chat->getKey(), 'direction' => $direction, 'type' => $type, 'body' => $body,
            'delivery_status' => 'sent', 'sent_at' => now()->subMinutes($minutesAgo),
        ]);
    }

    private function order(string $phone, int $daysAgo = 1, string $status = Order::STATUS_CONFIRMED): Order
    {
        $customer = Customer::query()->create(['name' => 'Buyer '.$phone, 'phone' => $phone, 'opening_balance' => 0, 'is_active' => true]);
        $order = Order::query()->create(['customer_id' => $customer->getKey(), 'customer_name' => $customer->name, 'status' => $status, 'source' => Order::SOURCE_ADMIN]);
        $order->forceFill(['created_at' => now()->subDays($daysAgo)])->saveQuietly();

        return $order;
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user;
    }

    /** @return Collection<int, Conversation> */
    private function rows()
    {
        return app(ChatSalesListService::class)->query()->get();
    }

    /** @return list<int> */
    private function keys(?string $segment = null, int $days = 90): array
    {
        $service = app(ChatSalesListService::class);

        return $service->segment($service->query(), $segment, $days)->orderBy('conversations.id')->pluck('conversations.id')->all();
    }
}
