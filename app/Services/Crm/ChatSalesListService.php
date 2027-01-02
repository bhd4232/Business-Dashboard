<?php

namespace App\Services\Crm;

use App\Models\ChaseMark;
use App\Models\Conversation;
use App\Models\ConversationMessage;
use App\Models\Customer;
use App\Models\Lead;
use App\Models\Order;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;

/**
 * The sales list made from the WhatsApp chats (owner request 2026-12-24): one row per customer number across every
 * WhatsApp channel of the company, with what staff need to decide whom to call. Nothing is ever sent from it, and the
 * chat archive is only read (docs/whatsapp-web-rules.md). Worked out each time; only "contacted" is stored, in the
 * same marks as the To chase list.
 *
 * Numbers are compared by their last 10 digits, like the chat-to-customer matching. An order counts unless it was
 * cancelled, returned or refunded (the To chase rule). Opted-out leads and customers are left out, and so are chats
 * with no phone number (only a WhatsApp hidden ID).
 */
class ChatSalesListService
{
    public const SEGMENTS = [
        'waiting' => 'Waiting for our reply',
        'no_order' => 'Never ordered',
        'old_buyers' => 'Old buyers',
    ];

    /** "Old buyers": the choices for how long ago the last order was. */
    public const OLD_BUYER_DAYS = [30, 60, 90, 180, 365];

    public const DEFAULT_OLD_BUYER_DAYS = 90;

    /** The choices for "last message within". */
    public const RECENT_DAYS = [7, 30, 90, 180, 365];

    private const NOT_A_PURCHASE = [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED];

    public function __construct(private ContactSuppressionService $phones) {}

    /**
     * Each record is the number's chat with the newest message, plus: phone_key, last_at, last_direction,
     * orders_count, last_order_at, contacted_at and wrote_since_contact (the customer's newest message after that
     * mark, else null). All of them are also usable in where / orderBy as "people.*".
     */
    public function query(): Builder
    {
        return Conversation::query()
            ->joinSub($this->people(), 'people', 'people.conversation_id', '=', 'conversations.id')
            ->select([
                'conversations.*', 'people.phone_key', 'people.last_at', 'people.last_direction',
                'people.orders_count', 'people.last_order_at', 'people.contacted_at', 'people.wrote_since_contact',
            ])
            ->withCasts(['last_at' => 'datetime', 'last_order_at' => 'datetime', 'contacted_at' => 'datetime']);
    }

    public function segment(Builder $query, ?string $segment, int $oldBuyerDays = self::DEFAULT_OLD_BUYER_DAYS): Builder
    {
        return match ($segment) {
            'waiting' => $query->where('people.last_direction', 'incoming'),
            'no_order' => $query->whereNull('people.last_order_at'),
            'old_buyers' => $query->whereNotNull('people.last_order_at')
                ->where('people.last_order_at', '<', now()->subDays($oldBuyerDays)),
            default => $query,
        };
    }

    /** Leaves out numbers marked as contacted, until the customer writes again (our own messages do not count). */
    public function notYetContacted(Builder $query): Builder
    {
        return $query->where(fn (Builder $query): Builder => $query
            ->whereNull('people.contacted_at')
            ->orWhereNotNull('people.wrote_since_contact'));
    }

    /** Numbers marked as contacted that have not written since. */
    public function contacted(Builder $query): Builder
    {
        return $query->whereNotNull('people.contacted_at')->whereNull('people.wrote_since_contact');
    }

    /**
     * How many numbers each of the page's tabs holds, from one read.
     *
     * @return array{all:int,waiting:int,no_order:int,old_buyers:int,contacted:int}
     */
    public function counts(int $oldBuyerDays, bool $includeContacted): array
    {
        $contacted = 'contacted_at is not null and wrote_since_contact is null';
        $listed = $includeContacted ? '1 = 1' : "not ({$contacted})";

        $numbers = $this->query()->toBase()
            ->select(['people.last_direction', 'people.last_order_at', 'people.contacted_at', 'people.wrote_since_contact']);

        $row = DB::query()->fromSub($numbers, 'numbers')
            ->selectRaw("sum(case when {$listed} then 1 else 0 end) as everyone")
            ->selectRaw("sum(case when {$listed} and last_direction = 'incoming' then 1 else 0 end) as waiting")
            ->selectRaw("sum(case when {$listed} and last_order_at is null then 1 else 0 end) as no_order")
            ->selectRaw("sum(case when {$listed} and last_order_at < ? then 1 else 0 end) as old_buyers", [now()->subDays($oldBuyerDays)])
            ->selectRaw("sum(case when {$contacted} then 1 else 0 end) as contacted")
            ->first();

        return [
            'all' => (int) $row?->everyone,
            'waiting' => (int) $row?->waiting,
            'no_order' => (int) $row?->no_order,
            'old_buyers' => (int) $row?->old_buyers,
            'contacted' => (int) $row?->contacted,
        ];
    }

    /** Numbers whose own messages (not ours) contain the words, in any of their chats. */
    public function mentioning(Builder $query, string $words): Builder
    {
        $asked = Conversation::query()
            ->join('conversation_messages', 'conversation_messages.conversation_id', '=', 'conversations.id')
            ->where('conversations.provider', 'whatsapp')
            ->whereNotNull('conversations.contact_phone')
            ->where('conversation_messages.direction', 'incoming')
            ->where('conversation_messages.body', 'like', "%{$words}%")
            ->selectRaw('conversations.company_id as company_id, '.self::phoneKey('conversations.contact_phone').' as phone_key')
            ->distinct()
            ->toBase();

        return $query->whereExists(fn (QueryBuilder $exists) => $exists
            ->selectRaw('1')
            ->fromSub($asked, 'asked')
            ->whereColumn('asked.phone_key', 'people.phone_key')
            ->whereColumn('asked.company_id', 'conversations.company_id'));
    }

    public function markContacted(Conversation $chat, ?User $user = null): void
    {
        ChaseMark::query()->updateOrCreate(
            ['company_id' => $chat->company_id, 'phone' => $this->phones->normalize((string) $chat->contact_phone)],
            ['contacted_at' => now(), 'contacted_by' => $user?->getKey()],
        );
    }

    public function unmarkContacted(Conversation $chat): void
    {
        // The list matches marks by the last 10 digits, so every mark of this number goes.
        ChaseMark::query()
            ->where('company_id', $chat->company_id)
            ->whereRaw(self::phoneKey('phone').' = ?', [self::keyOf((string) $chat->contact_phone)])
            ->delete();
    }

    /** The number as it is dialled and uploaded elsewhere: digits with the country code. */
    public function dialable(string $phone): string
    {
        return $this->phones->normalize($phone);
    }

    public static function keyOf(string $phone): string
    {
        return substr((string) preg_replace('/\D+/', '', $phone), -10);
    }

    /** SQL for keyOf(), for MySQL and SQLite. */
    public static function phoneKey(string $column): string
    {
        return "substr(replace(replace(replace(replace({$column}, ' ', ''), '-', ''), '(', ''), ')', ''), -10)";
    }

    private function people(): QueryBuilder
    {
        $key = self::phoneKey('contact_phone');

        $chats = Conversation::query()
            ->where('provider', 'whatsapp')
            ->whereNotNull('contact_phone')
            ->whereRaw('length(contact_phone) >= 10')
            ->selectRaw("id as conversation_id, company_id, customer_id, lead_id, last_message_at, {$key} as phone_key")
            ->selectRaw("row_number() over (partition by company_id, {$key} order by last_message_at desc, id desc) as position")
            ->toBase();

        $onNumber = fn (string $table): callable => fn (JoinClause $join) => $join
            ->on("{$table}.company_id", '=', 'chats.company_id')
            ->on("{$table}.phone_key", '=', 'chats.phone_key');

        // These run once for every number, so MySQL must never read the whole message table for one: with statistics not
        // yet refreshed after a big history import it did, and the page did not load (2026-12-24).
        $newestMessage = fn () => ConversationMessage::query()
            ->forceIndex('conversation_messages_conversation_id_sent_at_index')
            ->whereColumn('conversation_messages.conversation_id', 'chats.conversation_id')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->limit(1);

        $lastDirection = $newestMessage()->select('direction')->where('type', '!=', 'note')->toBase();
        // With no mark the comparison is with NULL, so nothing is read.
        $wroteSinceContact = $newestMessage()->select('sent_at')->where('direction', 'incoming')
            ->whereColumn('sent_at', '>', 'marks.contacted_at')->toBase();

        return DB::query()
            ->fromSub($chats, 'chats')
            ->leftJoinSub($this->ordersByPhone(), 'by_phone', $onNumber('by_phone'))
            // A chat already linked to a customer counts that customer's orders, whatever phone they are saved with.
            ->leftJoinSub($this->ordersByCustomer(), 'by_customer', 'by_customer.customer_id', '=', 'chats.customer_id')
            ->leftJoinSub($this->contactMarks(), 'marks', $onNumber('marks'))
            ->leftJoinSub($this->optedOutNumbers(), 'stopped', $onNumber('stopped'))
            ->where('chats.position', 1)
            ->whereNull('stopped.phone_key')
            ->whereNotExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('leads')
                ->whereColumn('leads.id', 'chats.lead_id')->whereNotNull('leads.opted_out_at'))
            ->whereNotExists(fn (QueryBuilder $query) => $query->selectRaw('1')->from('customers')
                ->whereColumn('customers.id', 'chats.customer_id')->whereNotNull('customers.opted_out_at'))
            ->select(['chats.conversation_id', 'chats.phone_key', 'chats.last_message_at as last_at', 'marks.contacted_at'])
            ->selectRaw('case when coalesce(by_phone.orders_count, 0) >= coalesce(by_customer.orders_count, 0)'
                .' then coalesce(by_phone.orders_count, 0) else by_customer.orders_count end as orders_count')
            ->selectRaw('case when by_phone.last_order_at is null then by_customer.last_order_at'
                .' when by_customer.last_order_at is null then by_phone.last_order_at'
                .' when by_phone.last_order_at >= by_customer.last_order_at then by_phone.last_order_at'
                .' else by_customer.last_order_at end as last_order_at')
            ->selectSub($lastDirection, 'last_direction')
            ->selectSub($wroteSinceContact, 'wrote_since_contact');
    }

    /** Orders that count, per company and number (last 10 digits): orders_count, last_order_at. */
    public function ordersByPhone(): QueryBuilder
    {
        $key = self::phoneKey('customers.phone');

        return Order::query()
            ->join('customers', 'customers.id', '=', 'orders.customer_id')
            ->whereNotIn('orders.status', self::NOT_A_PURCHASE)
            ->selectRaw("orders.company_id as company_id, {$key} as phone_key, count(*) as orders_count, max(orders.created_at) as last_order_at")
            ->groupBy('orders.company_id')
            ->groupByRaw($key)
            ->toBase();
    }

    /** Orders that count, per customer: orders_count, last_order_at. */
    public function ordersByCustomer(): QueryBuilder
    {
        return Order::query()
            ->whereNotIn('status', self::NOT_A_PURCHASE)
            ->whereNotNull('customer_id')
            ->selectRaw('customer_id, count(*) as orders_count, max(created_at) as last_order_at')
            ->groupBy('customer_id')
            ->toBase();
    }

    private function contactMarks(): QueryBuilder
    {
        $key = self::phoneKey('phone');

        return ChaseMark::query()
            ->selectRaw("company_id, {$key} as phone_key, max(contacted_at) as contacted_at")
            ->groupBy('company_id')
            ->groupByRaw($key)
            ->toBase();
    }

    /** An opt-out counts even when that lead or customer is in Trash. */
    private function optedOutNumbers(): QueryBuilder
    {
        $key = self::phoneKey('phone');
        $columns = "company_id, {$key} as phone_key";

        $leads = Lead::withTrashed()->whereNotNull('opted_out_at')->whereNotNull('phone')->selectRaw($columns)->toBase();
        $customers = Customer::withTrashed()->whereNotNull('opted_out_at')->whereNotNull('phone')->selectRaw($columns)->toBase();

        return DB::query()->fromSub($leads->union($customers), 'opted_out')->select(['company_id', 'phone_key'])->distinct();
    }
}
