<?php

namespace App\Services\WhatsAppWeb;

use App\Models\ChatLabel;
use App\Models\ConversationChannel;
use App\Models\WhatsAppContact;
use App\Models\WhatsAppPhoneLabel;
use App\Models\WhatsAppPhoneLabelChat;
use App\Services\Crm\ChatLabelService;

/**
 * Keeps the ERP's mirror of a QR-linked phone's WhatsApp Business labels (owner request 2026-12-31). The phone decides:
 * what is added, renamed or removed there is copied here, and nothing is ever written back. A phone label is shown as
 * the company's ERP label of the same name; one deleted in the ERP stays deleted.
 *
 * Callers must have set CompanyContext to the channel's company.
 */
class WhatsAppWebLabelService
{
    /** WhatsApp Business colour number => the nearest ERP label colour. */
    private const COLORS = [
        0 => 'red', 1 => 'blue', 2 => 'amber', 3 => 'purple', 4 => 'gray', 5 => 'green', 6 => 'purple', 7 => 'amber',
        8 => 'blue', 9 => 'green', 10 => 'blue', 11 => 'red', 12 => 'green', 13 => 'red', 14 => 'blue', 15 => 'green',
        16 => 'orange', 17 => 'blue', 18 => 'purple', 19 => 'purple',
    ];

    public function __construct(private ChatLabelService $labels) {}

    /** @param array<int, array<string, mixed>> $items Normalized bridge labels (id, name, color, deleted). */
    public function applyLabels(ConversationChannel $channel, array $items): void
    {
        foreach ($items as $item) {
            $id = mb_substr(trim((string) ($item['id'] ?? '')), 0, 32);

            if ($id === '') {
                continue;
            }

            $row = WhatsAppPhoneLabel::query()->firstOrNew(['channel_id' => $channel->getKey(), 'wa_label_id' => $id], ['company_id' => $channel->company_id]);
            $name = mb_substr(trim((string) ($item['name'] ?? '')), 0, 100);
            $deleted = (bool) ($item['deleted'] ?? false);
            $renamed = $name !== '' && $name !== $row->name;

            // A deletion may arrive without the name; the last known one is kept.
            $row->fill([
                'name' => $name !== '' ? $name : (string) $row->name,
                'color' => is_numeric($item['color'] ?? null) ? (int) $item['color'] : $row->color,
                'deleted_on_phone' => $deleted,
            ])->save();

            if (! $deleted && $row->name !== '' && ($renamed || ! $row->chat_label_id)) {
                $this->link($row);
            }
        }
    }

    /** @param array<int, array<string, mixed>> $items Normalized bridge chats (label_id, chat_jid, chat_phone, labeled). */
    public function applyChats(ConversationChannel $channel, array $items): void
    {
        foreach ($items as $item) {
            $labelId = mb_substr(trim((string) ($item['label_id'] ?? '')), 0, 32);
            $jid = mb_substr(trim((string) ($item['chat_jid'] ?? '')), 0, 100);

            if ($labelId === '' || $jid === '') {
                continue;
            }

            $key = ChatLabelService::contactKey($this->phoneOf($channel, $jid, $item['chat_phone'] ?? null), $jid);
            $rows = WhatsAppPhoneLabelChat::query()->where('channel_id', $channel->getKey())->where('wa_label_id', $labelId);

            if (! ($item['labeled'] ?? false)) {
                // The phone may name the chat by number once and by hidden ID another time.
                $rows->where(fn ($query) => $query->where('chat_jid', $jid)->orWhere('contact_key', $key))->delete();

                continue;
            }

            WhatsAppPhoneLabelChat::query()->updateOrCreate(
                ['channel_id' => $channel->getKey(), 'wa_label_id' => $labelId, 'chat_jid' => $jid],
                ['company_id' => $channel->company_id, 'contact_key' => $key],
            );
        }
    }

    /** Another phone was linked to this channel: the old one's labels say nothing about it. */
    public function forget(ConversationChannel $channel): void
    {
        WhatsAppPhoneLabelChat::query()->where('channel_id', $channel->getKey())->delete();
        WhatsAppPhoneLabel::query()->where('channel_id', $channel->getKey())->delete();
    }

    /** Ties a phone label to the company's label of the same name, renaming or making one when there is none. */
    private function link(WhatsAppPhoneLabel $row): void
    {
        $current = $row->chat_label_id ? ChatLabel::query()->withTrashed()->find($row->chat_label_id) : null;
        $target = $this->labels->findByName((int) $row->company_id, $row->name);

        if (! $target && $current && $current->from_phone && ! $current->trashed() && $this->onlyThisPhone($current, $row)) {
            // Renamed on the phone, and nothing else uses the label: it is renamed here too.
            $current->forceFill(['name' => $row->name])->save();
            $target = $current;
        }

        $target ??= ChatLabel::query()->create([
            'company_id' => $row->company_id,
            'name' => $row->name,
            'color' => self::COLORS[$row->color] ?? 'blue',
            'from_phone' => true,
        ]);

        $row->forceFill(['chat_label_id' => $target->getKey()])->save();
    }

    private function onlyThisPhone(ChatLabel $label, WhatsAppPhoneLabel $row): bool
    {
        return ! $label->contacts()->exists()
            && ! $label->phoneLabels()->whereKeyNot($row->getKey())->where('deleted_on_phone', false)->exists();
    }

    /** The chat's number: as sent, else read off a number address, else known from the contacts sync. */
    private function phoneOf(ConversationChannel $channel, string $jid, mixed $phone): ?string
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $phone);

        if ($digits !== '') {
            return $digits;
        }

        if (str_ends_with($jid, '@s.whatsapp.net')) {
            return (string) preg_replace('/\D+/', '', explode('@', $jid)[0]);
        }

        return WhatsAppContact::query()
            ->where('company_id', $channel->company_id)
            ->where('lid', $jid)
            ->whereNotNull('phone')
            ->value('phone');
    }
}
