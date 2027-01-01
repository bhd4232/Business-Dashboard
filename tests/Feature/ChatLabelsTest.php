<?php

namespace Tests\Feature;

use App\Filament\Pages\Inbox;
use App\Filament\Pages\WhatsAppSalesList;
use App\Filament\Resources\ChatLabels\ChatLabelResource;
use App\Filament\Resources\ChatLabels\Pages\ListChatLabels;
use App\Filament\Resources\ChatLabels\Pages\TrashedChatLabels;
use App\Models\ChatLabel;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Models\Customer;
use App\Models\Order;
use App\Models\User;
use App\Models\UserRole;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppPhoneLabel;
use App\Models\WhatsAppPhoneLabelChat;
use App\Services\CompanyContext;
use App\Services\Crm\ChatLabelService;
use App\Services\Crm\ChatSalesListService;
use App\Services\WhatsAppWeb\WhatsAppWebSettingsService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

/** Labels on chat customers: the company's own, the phone's WhatsApp Business ones and automatic ones (2026-12-31). */
class ChatLabelsTest extends TestCase
{
    use RefreshDatabase;

    private const SECRET = 'bridge-webhook-secret-0123456789abcdef';

    private Company $company;

    private ConversationChannel $web;

    protected function setUp(): void
    {
        parent::setUp();

        $this->company = $this->makeCompany('Label Co', 'label-co', 'LC');
        app(CompanyContext::class)->set($this->company);
        $this->web = ConversationChannel::query()->create([
            'provider' => 'whatsapp', 'connection_type' => 'web', 'external_id' => 'web-labels', 'web_status' => 'connected',
            'display_name' => 'Shop WhatsApp', 'app_secret' => self::SECRET, 'is_active' => true,
        ]);
    }

    public function test_the_phones_labels_are_copied_and_follow_the_phone(): void
    {
        $chat = $this->chat('8801711000001');

        // A chat labelled before the label's name has arrived is not lost.
        $this->phoneEvent('label_chats', ['chats' => [$this->tagged('4', '8801711000001@s.whatsapp.net', '8801711000001')]]);
        $this->assertSame([], $this->names($chat));

        $this->phoneEvent('labels', ['labels' => [['id' => '4', 'name' => 'Wholesale', 'color' => 5, 'deleted' => false]]]);

        $label = ChatLabel::query()->sole();
        $this->assertSame(['Wholesale', 'green', true], [$label->name, $label->color, $label->from_phone]);
        $this->assertSame(['Wholesale'], $this->names($chat));
        $this->assertSame('phone', $this->chips($chat)[0]['source']);

        // Renamed on the phone: the same label is renamed, not doubled.
        $this->phoneEvent('labels', ['labels' => [['id' => '4', 'name' => 'Wholesale repeat', 'color' => 5, 'deleted' => false]]]);
        $this->assertSame(['Wholesale repeat'], $this->names($chat));
        $this->assertSame(1, ChatLabel::query()->count());

        // Taken off the chat on the phone.
        $this->phoneEvent('label_chats', ['chats' => [$this->tagged('4', '8801711000001@s.whatsapp.net', '8801711000001', false)]]);
        $this->assertSame([], $this->names($chat));

        // Deleted on the phone: its name is not sent, the label is no longer offered.
        $this->phoneEvent('label_chats', ['chats' => [$this->tagged('4', '8801711000001@s.whatsapp.net', '8801711000001')]]);
        $this->phoneEvent('labels', ['labels' => [['id' => '4', 'name' => '', 'color' => null, 'deleted' => true]]]);
        $this->assertSame([], $this->names($chat));
        $this->assertSame([], ChatLabel::query()->inUse()->pluck('name')->all());
    }

    public function test_a_hidden_whatsapp_id_is_matched_through_the_number_the_contacts_sync_knows(): void
    {
        $chat = $this->chat('8801711000001');
        WhatsAppContact::query()->create([
            'company_id' => $this->company->id, 'channel_id' => $this->web->id,
            'jid' => '8801711000001@s.whatsapp.net', 'lid' => '555001@lid', 'phone' => '8801711000001',
        ]);

        $this->phoneEvent('labels', ['labels' => [['id' => '1', 'name' => 'New order follow-up', 'color' => 1]]]);
        $this->phoneEvent('label_chats', ['chats' => [$this->tagged('1', '555001@lid', null)]]);

        $this->assertSame(['New order follow-up'], $this->names($chat));
        $this->assertSame('1711000001', WhatsAppPhoneLabelChat::query()->value('contact_key'));
    }

    public function test_an_unsigned_label_event_is_refused(): void
    {
        $body = json_encode(['type' => 'labels', 'data' => ['labels' => [['id' => '1', 'name' => 'X']]]]);

        $this->call('POST', "/webhooks/whatsapp-web/{$this->web->id}", [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_BRIDGE_SIGNATURE' => 'sha256=bad'], $body)
            ->assertStatus(401);
        $this->assertSame(0, ChatLabel::query()->count());
    }

    public function test_another_phone_on_the_channel_drops_the_old_phones_labels(): void
    {
        $this->web->forceFill(['web_phone' => '8801700000001'])->saveQuietly();
        $this->phoneEvent('labels', ['labels' => [['id' => '1', 'name' => 'Old phone label']]]);

        $this->phoneEvent('connection', ['status' => 'connected', 'phone' => '8801700000001']);
        $this->assertSame(1, WhatsAppPhoneLabel::query()->count());

        $this->phoneEvent('connection', ['status' => 'connected', 'phone' => '8801700000002']);
        $this->assertSame(0, WhatsAppPhoneLabel::query()->count());
    }

    public function test_a_label_deleted_in_the_erp_stays_deleted_when_the_phone_sends_it_again(): void
    {
        $chat = $this->chat('8801711000001');
        $events = function (): void {
            $this->phoneEvent('labels', ['labels' => [['id' => '2', 'name' => 'Reseller lead', 'color' => 2]]]);
            $this->phoneEvent('label_chats', ['chats' => [$this->tagged('2', '8801711000001@s.whatsapp.net', '8801711000001')]]);
        };
        $events();
        ChatLabel::query()->sole()->delete();

        $events();

        $this->assertSame([], $this->names($chat));
        $this->assertSame(0, ChatLabel::query()->count());
        $this->assertSame(1, ChatLabel::onlyTrashed()->count());
    }

    public function test_the_chips_above_the_chat_list_filter_by_label_or_unread_one_at_a_time(): void
    {
        $this->actingAs($this->superAdmin());
        $chat = $this->chat('8801711000001', name: 'Labelled Person');
        $other = $this->chat('8801711000002', name: 'Unread Person');
        $other->forceFill(['unread_count' => 3])->saveQuietly();
        $label = ChatLabel::query()->create(['company_id' => $this->company->id, 'name' => 'Wholesale', 'color' => 'green']);
        app(ChatLabelService::class)->assign($chat, $label);
        $key = 'l:'.$label->id;

        $page = Livewire::test(Inbox::class)
            ->assertSeeHtml('zz-inbox-chips')
            ->assertSeeHtml("showChats('{$key}')")
            ->assertSeeHtml('aria-label="Manage labels"')
            // No header card above the list: the chip that is on says how many chats it shows.
            ->assertSeeHtml('title="2 matching conversations"')
            ->call('showChats', $key)
            ->assertSet('labelFilter', $key)
            ->assertSeeHtml('title="1 matching conversations"')
            ->assertSee('Labelled Person')
            ->assertDontSee('Unread Person')
            ->call('showChats', 'unread')
            ->assertSet('labelFilter', '')
            ->assertSet('unreadOnly', true)
            ->assertSee('Unread Person')
            ->assertDontSee('Labelled Person')
            // Tapping the chip that is on turns it off.
            ->call('showChats', 'unread')
            ->assertSet('unreadOnly', false)
            ->assertSee('Labelled Person')
            ->assertSee('Unread Person');

        $page->call('showChats', $key)->call('showChats', $key)->assertSet('labelFilter', '')
            ->call('showChats', 'l:999999')->assertSet('labelFilter', '')
            ->call('showChats', $key)->call('showChats', '')->assertSet('labelFilter', '')->assertSet('unreadOnly', false);
    }

    public function test_a_label_put_on_here_shows_in_every_chat_of_the_number_and_filters_both_lists(): void
    {
        $this->actingAs($this->superAdmin());
        $chat = $this->chat('8801711000001', name: 'Labelled Person');
        $other = $this->chat('8801711000002', name: 'Other Person');

        Livewire::test(Inbox::class)
            ->set('selectedConversationId', $chat->getKey())
            ->callAction('editLabels', ['name' => 'VIP', 'color' => 'red']);

        $label = ChatLabel::query()->sole();
        $this->assertSame(['VIP', 'red', false], [$label->name, $label->color, $label->from_phone]);
        $this->assertSame(['VIP'], $this->names($chat));

        Livewire::test(Inbox::class)
            ->assertSee('Other Person')
            ->set('labelFilter', 'l:'.$label->id)
            ->assertSee('Labelled Person')
            ->assertDontSee('Other Person');

        Livewire::test(WhatsAppSalesList::class)
            ->assertCanSeeTableRecords([$chat, $other])
            ->filterTable('label', ['l:'.$label->id])
            ->assertCanSeeTableRecords([$chat])
            ->assertCanNotSeeTableRecords([$other]);

        // Taken off again in the window.
        Livewire::test(Inbox::class)
            ->set('selectedConversationId', $chat->getKey())
            ->mountAction('editLabels')
            ->assertActionDataSet(['labels' => [(string) $label->id]])
            ->setActionData(['labels' => []])
            ->callMountedAction()
            ->assertHasNoActionErrors();
        $this->assertSame([], $this->names($chat));
    }

    public function test_the_sales_list_adds_a_label_to_many_and_exports_it(): void
    {
        $this->actingAs($this->superAdmin());
        $first = $this->chat('8801711000001');
        $second = $this->chat('8801711000002');

        $page = Livewire::test(WhatsAppSalesList::class)
            ->callTableBulkAction('addLabel', [$first, $second], ['name' => 'Eid offer']);

        $this->assertSame(['Eid offer'], $this->names($first));
        $this->assertSame(['Eid offer'], $this->names($second));
        $this->assertSame(1, ChatLabel::query()->count());

        ob_start();
        $page->instance()->downloadCsv()->sendContent();
        $this->assertStringContainsString('Eid offer', (string) ob_get_clean());

        Livewire::test(WhatsAppSalesList::class, ['label' => ''])->assertOk();
        Livewire::withQueryParams(['label' => 'l:'.ChatLabel::query()->value('id')])
            ->test(WhatsAppSalesList::class)
            ->assertSet('tableFilters.label.values', ['l:'.ChatLabel::query()->value('id')]);
    }

    public function test_automatic_labels_come_from_orders_and_resellers(): void
    {
        $repeat = $this->chat('8801711000001');
        $once = $this->chat('8801711000002');
        $none = $this->chat('8801711000003');
        $reseller = $this->chat('8801711000004');
        $this->order('01711000001', daysAgo: 100);
        $this->order('01711000001', daysAgo: 60);
        $this->order('01711000002', daysAgo: 2);
        $this->order('01711000003', status: Order::STATUS_CANCELLED);
        Customer::query()->create(['name' => 'Seller', 'phone' => '01711000004', 'opening_balance' => 0, 'is_active' => true])
            ->forceFill(['reseller_status' => 'approved'])->saveQuietly();
        $service = app(ChatLabelService::class);

        $this->assertSame(['Repeat customer'], $this->names($repeat));
        $this->assertSame([], $this->names($once), 'the new order label is off until a number of days is set');
        $this->assertSame(['Reseller'], $this->names($reseller));
        $this->assertArrayNotHasKey(ChatLabelService::AUTO_NEW_ORDER, $service->filterOptions());

        $service->saveSettings($this->company, ['repeat_orders' => 2, 'new_order_days' => 7]);
        app(CompanyContext::class)->set($this->company->fresh());

        $this->assertSame(['New order'], $this->names($once));
        $this->assertSame([], $this->names($none), 'a cancelled order is not a purchase');

        $filtered = fn (array $keys): array => $service->filter(app(ChatSalesListService::class)->query(), $keys)
            ->orderBy('conversations.id')->pluck('conversations.id')->all();

        $this->assertSame([$repeat->id], $filtered([ChatLabelService::AUTO_REPEAT]));
        $this->assertSame([$once->id], $filtered([ChatLabelService::AUTO_NEW_ORDER]));
        $this->assertSame([$reseller->id], $filtered([ChatLabelService::AUTO_RESELLER]));
        $this->assertSame([$repeat->id, $reseller->id], $filtered([ChatLabelService::AUTO_REPEAT, ChatLabelService::AUTO_RESELLER]));

        // The Inbox filters its own query the same way.
        $this->assertSame([$repeat->id], $service->filter(Conversation::query(), [ChatLabelService::AUTO_REPEAT])->pluck('id')->all());
    }

    public function test_another_companys_labels_and_orders_never_show(): void
    {
        $mine = $this->chat('8801711000001');
        $other = $this->makeCompany('Other Co', 'other-co', 'OC');
        app(CompanyContext::class)->set($other);
        $theirs = ChatLabel::query()->create(['name' => 'Theirs', 'color' => 'blue']);
        $this->order('01711000001');
        $this->order('01711000001');
        app(ChatLabelService::class)->assign($this->chat('8801711000001', channel: ConversationChannel::query()->create([
            'provider' => 'whatsapp', 'connection_type' => 'web', 'external_id' => 'web-other', 'display_name' => 'Other', 'is_active' => true,
        ])), $theirs);

        app(CompanyContext::class)->set($this->company);

        $this->assertSame([], $this->names($mine));
        $this->assertArrayNotHasKey('l:'.$theirs->id, app(ChatLabelService::class)->filterOptions());
    }

    public function test_the_labels_page_creates_once_and_deleting_needs_its_permission(): void
    {
        $this->actingAs($this->superAdmin());
        $chat = $this->chat('8801711000001');

        Livewire::test(ListChatLabels::class)
            ->callAction('create', ['name' => 'Wholesale', 'color' => 'green'])
            ->assertHasNoActionErrors()
            ->callAction('create', ['name' => 'wholesale', 'color' => 'blue'])
            ->assertHasActionErrors(['name']);
        $label = ChatLabel::query()->sole();
        app(ChatLabelService::class)->assign($chat, $label);
        $this->assertSame(1, app(ChatLabelService::class)->customerCount($label));

        UserRole::query()->create(['name' => 'CRM Staff', 'slug' => 'crm_staff', 'permissions' => ['dashboard.view', 'crm.view', 'crm.manage'], 'is_active' => true]);
        $this->actingAs($this->staff('crm_staff'));
        Livewire::test(ListChatLabels::class)->assertOk()->assertTableActionHidden('delete', $label);
        $this->assertFalse(ChatLabelResource::canDelete($label));

        $this->actingAs($this->superAdmin());
        Livewire::test(ListChatLabels::class)->callTableAction('delete', $label, data: ['confirmation' => 'Wholesale']);
        $this->assertSoftDeleted($label);
        $this->assertSame([], $this->names($chat));

        Livewire::test(TrashedChatLabels::class)->callTableAction('restore', $label);
        $this->assertSame(['Wholesale'], $this->names($chat));
    }

    public function test_the_page_saves_the_automatic_rules_and_asks_the_bridge_for_the_labels(): void
    {
        $this->actingAs($this->superAdmin());
        app(WhatsAppWebSettingsService::class)->save($this->company, ['bridge_url' => 'http://bridge.test', 'api_key' => str_repeat('k', 32)]);
        Http::fake(['bridge.test/*' => Http::response(['status' => 'reading'], 202)]);

        Livewire::test(ListChatLabels::class)
            ->callAction('automaticLabels', ['repeat_orders' => 3, 'new_order_days' => 10])
            ->assertHasNoActionErrors()
            ->callAction('readPhoneLabels')
            ->assertNotified();

        $this->assertSame(['repeat_orders' => 3, 'new_order_days' => 10], app(ChatLabelService::class)->settings($this->company->fresh()));
        Http::assertSent(fn ($request): bool => $request->url() === 'http://bridge.test/sessions/web-labels/labels' && $request->method() === 'POST');
    }

    public function test_the_screens_read_in_bangla(): void
    {
        $this->actingAs($this->superAdmin());
        $this->order('01711000001');
        $this->order('01711000001');
        $this->chat('8801711000001');
        $this->app->setLocale('bn');

        Livewire::test(WhatsAppSalesList::class)->assertSee('রিপিট কাস্টমার');
        Livewire::test(ListChatLabels::class)->assertSee('অটোমেটিক লেবেল')->assertSee('নতুন লেবেল');

        $this->app->setLocale('en');
    }

    public function test_a_viewer_cannot_change_labels(): void
    {
        UserRole::query()->create(['name' => 'CRM Reader', 'slug' => 'crm_reader', 'permissions' => ['dashboard.view', 'crm.view'], 'is_active' => true]);
        $chat = $this->chat('8801711000001');
        $this->actingAs($this->staff('crm_reader'));

        Livewire::test(Inbox::class)->set('selectedConversationId', $chat->getKey())->assertActionHidden('editLabels');
        Livewire::test(WhatsAppSalesList::class)->assertTableBulkActionHidden('addLabel');
        Livewire::test(ListChatLabels::class)->assertActionHidden('create')->assertActionHidden('automaticLabels')->assertActionHidden('readPhoneLabels');
    }

    private function phoneEvent(string $type, array $data): void
    {
        $body = json_encode(['type' => $type, 'session_id' => 'web-labels', 'data' => $data]);

        $this->call('POST', "/webhooks/whatsapp-web/{$this->web->id}", [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_BRIDGE_SIGNATURE' => 'sha256='.hash_hmac('sha256', $body, self::SECRET),
        ], $body)->assertOk();

        app(CompanyContext::class)->set($this->company);
    }

    private function tagged(string $labelId, string $jid, ?string $phone, bool $labeled = true): array
    {
        return ['label_id' => $labelId, 'chat_jid' => $jid, 'chat_phone' => $phone, 'labeled' => $labeled];
    }

    private function chips(Conversation $chat): array
    {
        return app(ChatLabelService::class)->chips([$chat->fresh()])[$chat->getKey()];
    }

    /** @return list<string> */
    private function names(Conversation $chat): array
    {
        return array_column($this->chips($chat), 'name');
    }

    private function makeCompany(string $name, string $slug, string $prefix): Company
    {
        return Company::query()->create(['name' => $name, 'slug' => $slug, 'invoice_prefix' => $prefix, 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
    }

    private function chat(string $phone, ?string $name = null, ?ConversationChannel $channel = null): Conversation
    {
        return Conversation::query()->create([
            'channel_id' => ($channel ?? $this->web)->getKey(), 'provider' => 'whatsapp', 'external_contact_id' => $phone,
            'contact_phone' => $phone, 'contact_name' => $name, 'status' => 'open', 'last_message_at' => now()->subDay(),
        ]);
    }

    private function order(string $phone, int $daysAgo = 1, string $status = Order::STATUS_CONFIRMED): Order
    {
        $customer = Customer::query()->firstOrCreate(['phone' => $phone], ['name' => 'Buyer '.$phone, 'opening_balance' => 0, 'is_active' => true]);
        $order = Order::query()->create(['customer_id' => $customer->getKey(), 'customer_name' => $customer->name, 'status' => $status, 'source' => Order::SOURCE_ADMIN]);
        $order->forceFill(['created_at' => now()->subDays($daysAgo)])->saveQuietly();

        return $order;
    }

    private function superAdmin(): User
    {
        return User::factory()->create(['role' => 'super_admin', 'is_active' => true]);
    }

    private function staff(string $role): User
    {
        $user = User::factory()->create(['role' => $role, 'is_active' => true]);
        $user->companies()->syncWithoutDetaching([$this->company->getKey() => ['role' => $role, 'is_default' => true]]);

        return $user;
    }
}
