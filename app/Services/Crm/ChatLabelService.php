<?php

namespace App\Services\Crm;

use App\Models\ChatLabel;
use App\Models\ChatLabelContact;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\Customer;
use App\Models\User;
use App\Models\WhatsAppPhoneLabelChat;
use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Labels on chat customers (owner request 2026-12-31): see, filter and put labels on them in the ERP. Three kinds show
 * together: labels staff put on in the ERP, the WhatsApp Business labels of a QR-linked number (read only, never changed
 * on the phone, docs/whatsapp-web-rules.md), and automatic ones worked out from orders and resellers each time.
 *
 * A customer is the number's last 10 digits, like the sales list, so a label shows in every chat of that number; a chat
 * with no number (Messenger, a WhatsApp hidden ID) is its own chat id.
 */
class ChatLabelService
{
    public const AUTO_REPEAT = 'auto:repeat';

    public const AUTO_NEW_ORDER = 'auto:new_order';

    public const AUTO_RESELLER = 'auto:reseller';

    /** An order count that means "bought before": the second order makes a repeat customer. */
    public const DEFAULT_REPEAT_ORDERS = 2;

    public function __construct(private ChatSalesListService $sales) {}

    public static function contactKey(?string $phone, string $fallback): string
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $phone);

        return strlen($digits) >= 10 ? substr($digits, -10) : mb_substr($fallback, 0, 191);
    }

    public static function keyOfChat(Conversation $chat): string
    {
        return self::contactKey($chat->contact_phone, (string) $chat->external_contact_id);
    }

    /** contactKey() in SQL, on the conversations table. */
    private static function chatKeySql(): string
    {
        return 'case when conversations.contact_phone is not null and length(conversations.contact_phone) >= 10'
            .' then '.ChatSalesListService::phoneKey('conversations.contact_phone')
            .' else conversations.external_contact_id end';
    }

    /**
     * Automatic-label rules of a company. "New order" stays off until a number of days is set.
     *
     * @return array{repeat_orders:int, new_order_days:int|null}
     */
    public function settings(?Company $company): array
    {
        $stored = (array) data_get($company?->settings, 'chat_labels', []);
        $days = (int) ($stored['new_order_days'] ?? 0);

        return [
            'repeat_orders' => max(2, (int) ($stored['repeat_orders'] ?? self::DEFAULT_REPEAT_ORDERS)),
            'new_order_days' => $days > 0 ? $days : null,
        ];
    }

    /** @param array{repeat_orders?:int|string|null, new_order_days?:int|string|null} $data */
    public function saveSettings(Company $company, array $data): void
    {
        $settings = (array) $company->settings;
        $days = (int) ($data['new_order_days'] ?? 0);
        $settings['chat_labels'] = [
            'repeat_orders' => max(2, (int) ($data['repeat_orders'] ?? self::DEFAULT_REPEAT_ORDERS)),
            'new_order_days' => $days > 0 ? $days : null,
        ];

        $company->forceFill(['settings' => $settings])->save();
    }

    private function currentSettings(): array
    {
        return $this->settings(app(CompanyContext::class)->company());
    }

    /** @return array<string, array{name:string, color:string}> */
    public function automaticLabels(): array
    {
        $labels = [
            self::AUTO_REPEAT => ['name' => __('Repeat customer'), 'color' => 'green'],
            self::AUTO_NEW_ORDER => ['name' => __('New order'), 'color' => 'blue'],
            self::AUTO_RESELLER => ['name' => __('Reseller'), 'color' => 'purple'],
        ];

        if ($this->currentSettings()['new_order_days'] === null) {
            unset($labels[self::AUTO_NEW_ORDER]);
        }

        return $labels;
    }

    /** The choices of a label filter: automatic ones first, then the company's labels by name. */
    public function filterOptions(): array
    {
        $options = [];

        foreach ($this->automaticLabels() as $key => $label) {
            $options[$key] = __(':name (automatic)', ['name' => $label['name']]);
        }

        foreach (ChatLabel::query()->inUse()->orderBy('name')->get(['id', 'name']) as $label) {
            $options['l:'.$label->id] = $label->name;
        }

        return $options;
    }

    /**
     * The label chips above the Inbox's chat list: the company's labels by name, then the automatic ones. The keys
     * are those of filterOptions(). Two companies' labels of one name also say their company.
     *
     * @return list<array{key:string, name:string, color:string, auto:bool}>
     */
    public function choices(): array
    {
        $labels = ChatLabel::query()->inUse()->with('company')->orderBy('name')->get();
        $named = $labels->countBy(fn (ChatLabel $label): string => mb_strtolower($label->name));

        $choices = $labels->map(fn (ChatLabel $label): array => [
            'key' => 'l:'.$label->id,
            'name' => $named[mb_strtolower($label->name)] > 1 && $label->company ? $label->name.' · '.$label->company->name : $label->name,
            'color' => (string) $label->color,
            'auto' => false,
        ])->values()->all();

        foreach ($this->automaticLabels() as $key => $label) {
            $choices[] = ['key' => $key, 'name' => $label['name'], 'color' => $label['color'], 'auto' => true];
        }

        return $choices;
    }

    /**
     * Keeps the chats whose customer carries any of the chosen labels (keys of filterOptions()).
     *
     * @param  list<string>  $keys
     */
    public function filter(Builder $query, array $keys): Builder
    {
        $keys = array_values(array_intersect($keys, array_keys($this->filterOptions())));

        if ($keys === []) {
            return $query;
        }

        $settings = $this->currentSettings();

        return $query->where(function (Builder $query) use ($keys, $settings): void {
            foreach ($keys as $key) {
                match (true) {
                    $key === self::AUTO_REPEAT => $this->whereOrders($query, fn (QueryBuilder $orders) => $orders->where('o.orders_count', '>=', $settings['repeat_orders'])),
                    $key === self::AUTO_NEW_ORDER => $this->whereOrders($query, fn (QueryBuilder $orders) => $orders->where('o.last_order_at', '>=', now()->subDays((int) $settings['new_order_days']))),
                    $key === self::AUTO_RESELLER => $this->whereReseller($query),
                    default => $this->whereLabel($query, (int) substr($key, 2)),
                };
            }
        });
    }

    private function whereLabel(Builder $query, int $labelId): void
    {
        $query->orWhereExists(fn (QueryBuilder $put) => $put->selectRaw('1')
            ->from('chat_label_contacts')
            ->where('chat_label_contacts.chat_label_id', $labelId)
            ->whereColumn('chat_label_contacts.company_id', 'conversations.company_id')
            ->whereRaw('chat_label_contacts.contact_key = '.self::chatKeySql()));

        $query->orWhereExists(fn (QueryBuilder $phone) => $phone->selectRaw('1')
            ->from('whatsapp_phone_label_chats as tagged')
            ->join('whatsapp_phone_labels as tag', fn ($join) => $join
                ->on('tag.channel_id', '=', 'tagged.channel_id')
                ->on('tag.wa_label_id', '=', 'tagged.wa_label_id'))
            ->where('tag.chat_label_id', $labelId)
            ->where('tag.deleted_on_phone', false)
            ->whereColumn('tagged.company_id', 'conversations.company_id')
            ->where(fn (QueryBuilder $same) => $same
                ->whereRaw('tagged.contact_key = '.self::chatKeySql())
                ->orWhereColumn('tagged.chat_jid', 'conversations.external_contact_id')));
    }

    /** By the number's orders, or by the orders of the customer the chat is linked to. */
    private function whereOrders(Builder $query, callable $condition): void
    {
        $byPhone = $this->sales->ordersByPhone();
        $byCustomer = $this->sales->ordersByCustomer();

        $query->orWhereExists(function (QueryBuilder $exists) use ($byPhone, $condition): void {
            $exists->selectRaw('1')->fromSub($byPhone, 'o')
                ->whereColumn('o.company_id', 'conversations.company_id')
                ->whereRaw('o.phone_key = '.self::chatKeySql());
            $condition($exists);
        });

        $query->orWhereExists(function (QueryBuilder $exists) use ($byCustomer, $condition): void {
            $exists->selectRaw('1')->fromSub($byCustomer, 'o')
                ->whereColumn('o.customer_id', 'conversations.customer_id');
            $condition($exists);
        });
    }

    private function whereReseller(Builder $query): void
    {
        $query->orWhereExists(fn (QueryBuilder $exists) => $exists->selectRaw('1')
            ->fromSub($this->resellers(), 'r')
            ->whereColumn('r.company_id', 'conversations.company_id')
            ->where(fn (QueryBuilder $same) => $same
                ->whereRaw('r.phone_key = '.self::chatKeySql())
                ->orWhereColumn('r.id', 'conversations.customer_id')));
    }

    private function resellers(): QueryBuilder
    {
        return Customer::query()->where('reseller_status', 'approved')
            ->selectRaw('id, company_id, '.ChatSalesListService::phoneKey('phone').' as phone_key')
            ->toBase();
    }

    /**
     * The labels of each chat, for one page of chats: stored labels (by name), then automatic ones.
     * `source` is erp (put on here, removable), phone (on the WhatsApp Business app) or auto.
     *
     * @param  iterable<Conversation>  $chats
     * @return array<int, list<array{key:string, name:string, color:string, source:string}>>
     */
    public function chips(iterable $chats): array
    {
        $chats = collect($chats)->values();

        if ($chats->isEmpty()) {
            return [];
        }

        $keys = $chats->map(fn (Conversation $chat): string => self::keyOfChat($chat))->unique()->values()->all();
        $jids = $chats->pluck('external_contact_id')->filter()->unique()->values()->all();
        $companies = $chats->pluck('company_id')->unique()->values()->all();

        $put = ChatLabelContact::query()->whereIn('company_id', $companies)->whereIn('contact_key', $keys)->get();

        $phone = WhatsAppPhoneLabelChat::query()
            ->join('whatsapp_phone_labels as tag', fn ($join) => $join
                ->on('tag.channel_id', '=', 'whatsapp_phone_label_chats.channel_id')
                ->on('tag.wa_label_id', '=', 'whatsapp_phone_label_chats.wa_label_id'))
            ->whereIn('whatsapp_phone_label_chats.company_id', $companies)
            ->where('tag.deleted_on_phone', false)
            ->whereNotNull('tag.chat_label_id')
            ->where(fn (Builder $query) => $query
                ->whereIn('whatsapp_phone_label_chats.contact_key', $keys)
                ->orWhereIn('whatsapp_phone_label_chats.chat_jid', $jids))
            ->get(['whatsapp_phone_label_chats.company_id', 'whatsapp_phone_label_chats.contact_key', 'whatsapp_phone_label_chats.chat_jid', 'tag.chat_label_id']);

        $labels = ChatLabel::query()
            ->whereIn('id', $put->pluck('chat_label_id')->merge($phone->pluck('chat_label_id'))->unique())
            ->get()
            ->keyBy('id');

        $facts = $this->facts($chats);
        $automatic = $this->automaticLabels();
        $chips = [];

        foreach ($chats as $chat) {
            $key = self::keyOfChat($chat);
            $found = [];

            foreach ($put->where('company_id', $chat->company_id)->where('contact_key', $key) as $row) {
                $found[$row->chat_label_id] = 'erp';
            }

            foreach ($phone->where('company_id', $chat->company_id) as $row) {
                if ($row->contact_key === $key || $row->chat_jid === $chat->external_contact_id) {
                    $found[(int) $row->chat_label_id] ??= 'phone';
                }
            }

            $chips[$chat->getKey()] = collect($found)
                ->map(fn (string $source, int $id): ?array => ($label = $labels->get($id))
                    ? ['key' => 'l:'.$id, 'name' => $label->name, 'color' => $label->color, 'source' => $source]
                    : null)
                ->filter()
                ->sortBy(fn (array $chip): string => mb_strtolower($chip['name']))
                ->values()
                ->all();

            foreach ($automatic as $autoKey => $label) {
                if ($facts[$chat->getKey()][$autoKey] ?? false) {
                    $chips[$chat->getKey()][] = ['key' => $autoKey, 'name' => $label['name'], 'color' => $label['color'], 'source' => 'auto'];
                }
            }
        }

        return $chips;
    }

    /**
     * What the automatic labels are decided from, per chat.
     *
     * @param  Collection<int, Conversation>  $chats
     * @return array<int, array<string, bool>>
     */
    private function facts(Collection $chats): array
    {
        $settings = $this->currentSettings();
        $keys = $chats->map(fn (Conversation $chat): string => self::keyOfChat($chat))->unique()->values()->all();
        $customerIds = $chats->pluck('customer_id')->filter()->unique()->values()->all();

        $byPhone = DB::query()->fromSub($this->sales->ordersByPhone(), 'o')->whereIn('o.phone_key', $keys)->get();
        $byCustomer = $customerIds === []
            ? collect()
            : DB::query()->fromSub($this->sales->ordersByCustomer(), 'o')->whereIn('o.customer_id', $customerIds)->get()->keyBy('customer_id');
        $resellers = DB::query()->fromSub($this->resellers(), 'r')
            ->where(fn (QueryBuilder $query) => $query->whereIn('r.phone_key', $keys)->orWhereIn('r.id', $customerIds))
            ->get();

        $recent = $settings['new_order_days'] === null ? null : now()->subDays($settings['new_order_days'])->toDateTimeString();
        $facts = [];

        foreach ($chats as $chat) {
            $key = self::keyOfChat($chat);
            $phoneRow = $byPhone->first(fn (object $row): bool => (int) $row->company_id === (int) $chat->company_id && (string) $row->phone_key === $key);
            $customerRow = $chat->customer_id ? $byCustomer->get($chat->customer_id) : null;
            $orders = max((int) ($phoneRow->orders_count ?? 0), (int) ($customerRow->orders_count ?? 0));
            $last = max((string) ($phoneRow->last_order_at ?? ''), (string) ($customerRow->last_order_at ?? ''));

            $facts[$chat->getKey()] = [
                self::AUTO_REPEAT => $orders >= $settings['repeat_orders'],
                self::AUTO_NEW_ORDER => $recent !== null && $last !== '' && $last >= $recent,
                self::AUTO_RESELLER => $resellers->contains(fn (object $row): bool => (int) $row->company_id === (int) $chat->company_id
                    && ((string) $row->phone_key === $key || (int) $row->id === (int) $chat->customer_id)),
            ];
        }

        return $facts;
    }

    /** How many customers carry this label, put on in the ERP or on a phone. */
    public function customerCount(ChatLabel $label): int
    {
        $put = DB::table('chat_label_contacts')->where('chat_label_id', $label->getKey())->select('contact_key');
        $phone = DB::table('whatsapp_phone_label_chats as tagged')
            ->join('whatsapp_phone_labels as tag', fn ($join) => $join
                ->on('tag.channel_id', '=', 'tagged.channel_id')
                ->on('tag.wa_label_id', '=', 'tagged.wa_label_id'))
            ->where('tag.chat_label_id', $label->getKey())
            ->where('tag.deleted_on_phone', false)
            ->select('tagged.contact_key');

        return DB::query()->fromSub($put->union($phone), 'carried')->count();
    }

    /** @return list<int> Labels staff put on this chat's customer. */
    public function assignedIds(Conversation $chat): array
    {
        return ChatLabelContact::query()
            ->where('company_id', $chat->company_id)
            ->where('contact_key', self::keyOfChat($chat))
            ->pluck('chat_label_id')
            ->map(fn ($id): int => (int) $id)
            ->all();
    }

    public function assign(Conversation $chat, ChatLabel $label, ?User $by = null): void
    {
        abort_unless((int) $label->company_id === (int) $chat->company_id, 404);

        ChatLabelContact::query()->firstOrCreate(
            ['chat_label_id' => $label->getKey(), 'contact_key' => self::keyOfChat($chat)],
            ['company_id' => $chat->company_id, 'created_by' => $by?->getKey()],
        );
    }

    public function unassign(Conversation $chat, int $labelId): void
    {
        ChatLabelContact::query()
            ->where('company_id', $chat->company_id)
            ->where('chat_label_id', $labelId)
            ->where('contact_key', self::keyOfChat($chat))
            ->delete();
    }

    /**
     * Makes the ERP labels of this chat's customer exactly the given ones. Labels that are not offered (hidden or
     * of another company) are left as they are, and phone and automatic labels are never touched.
     *
     * @param  list<int|string>  $labelIds
     */
    public function sync(Conversation $chat, array $labelIds, ?User $by = null): void
    {
        $offered = ChatLabel::query()->where('company_id', $chat->company_id)->inUse()->pluck('id')->map(fn ($id): int => (int) $id)->all();
        $wanted = array_values(array_intersect(array_map('intval', $labelIds), $offered));

        foreach (array_intersect($this->assignedIds($chat), $offered) as $id) {
            if (! in_array($id, $wanted, true)) {
                $this->unassign($chat, $id);
            }
        }

        foreach (ChatLabel::query()->whereIn('id', $wanted)->get() as $label) {
            $this->assign($chat, $label, $by);
        }
    }

    /** The company's label of this name (case does not matter), also one in Trash. */
    public function findByName(int $companyId, string $name): ?ChatLabel
    {
        return ChatLabel::query()->withTrashed()
            ->where('company_id', $companyId)
            ->whereRaw('lower(name) = ?', [mb_strtolower(trim($name))])
            ->first();
    }

    /** The label staff typed: an existing one (brought back from Trash if needed) or a new one. */
    public function findOrCreate(int $companyId, string $name, string $color = 'blue'): ChatLabel
    {
        $label = $this->findByName($companyId, $name);

        if (! $label) {
            return ChatLabel::query()->create([
                'company_id' => $companyId,
                'name' => mb_substr(trim($name), 0, 100),
                'color' => array_key_exists($color, ChatLabel::COLORS) ? $color : 'blue',
            ]);
        }

        if ($label->trashed()) {
            $label->restore();
        }

        // Staff chose it, so it stays even when no phone has it.
        if ($label->from_phone) {
            $label->forceFill(['from_phone' => false])->save();
        }

        return $label;
    }
}
