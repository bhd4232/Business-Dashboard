<?php

namespace App\Services\WhatsAppWeb;

use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Models\ConversationMessage;
use App\Models\User;
use App\Services\CourierAlertService;
use App\Services\Crm\AiReplyService;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Replies on a QR-linked number. A message is saved as "sending", handed to the
 * bridge's queue, and becomes "sent" or "failed" when the bridge reports back.
 * Only two things may go out: a staff member's reply, and the AI's answer to
 * the customer's own message. There is no SMS fallback and nothing is retried
 * without a person.
 */
class WhatsAppWebSender
{
    public function __construct(protected WhatsAppWebSendPolicy $policy, protected WhatsAppWebBridgeClient $bridge) {}

    /** @throws ValidationException when this message may not be sent here. */
    public function assertAllowed(Conversation $conversation, ?User $sender, array $automation, ?string $mediaUrl = null): void
    {
        $channel = $conversation->channel()->withoutGlobalScopes()->first();

        if ($sender === null && (($automation['meta']['web_auto_reply'] ?? false) !== true || ! $channel?->web_ai_enabled)) {
            $this->refuse(__('A QR-linked number only answers the customer. Broadcasts, follow-ups and automatic notices are not sent on it.'));
        }

        if ($problem = $this->policy->problem($conversation)) {
            $this->refuse($problem);
        }

        if (filled($mediaUrl) && ! Str::startsWith((string) $mediaUrl, ['https://', 'http://'])) {
            $this->refuse(__('This photo has no public web address, so it cannot be sent.'));
        }
    }

    /** The archive id the sent message will come back with, so it is never saved twice. */
    public function newMessageId(ConversationChannel $channel): string
    {
        // The same shape the bridge's WhatsApp library uses for its own messages.
        return WhatsAppWebArchiveService::externalMessageId($channel, '3EB0'.strtoupper(bin2hex(random_bytes(9))));
    }

    /** Hands a saved outgoing message to the bridge. */
    public function deliver(ConversationMessage $message, Conversation $conversation): ConversationMessage
    {
        $channel = $conversation->channel()->withoutGlobalScopes()->first();
        $hasMedia = filled($message->media_path);

        try {
            $reason = $this->bridge->sendMessage($channel, [
                'id' => Str::afterLast((string) $message->external_message_id, ':'),
                'to' => $this->address($conversation),
                'type' => $hasMedia ? 'image' : 'text',
                'text' => (string) $message->body,
                'media_url' => $hasMedia ? $message->media_path : null,
                'limits' => $channel->webSendLimits(),
            ]);
        } catch (WhatsAppWebBridgeException $exception) {
            $this->markFailed($message, $exception->getMessage());

            return $message->refresh();
        }

        if ($reason !== null) {
            // The bridge paused and its report has not reached us: record it, so Resume sending shows.
            if ($reason === 'paused') {
                $this->applyPause($channel, $reason);
            }

            $this->markFailed($message, $this->policy->reason($reason));
        }

        return $message->refresh();
    }

    /**
     * What the bridge says happened to a message.
     *
     * @param  array<string, mixed>  $data  id, status (sent|failed), reason
     */
    public function applyStatus(ConversationChannel $channel, array $data): void
    {
        $id = trim((string) ($data['id'] ?? ''));

        $message = $id === '' ? null : ConversationMessage::query()
            ->where('external_message_id', WhatsAppWebArchiveService::externalMessageId($channel, $id))
            ->where('direction', 'outgoing')
            ->first();

        if (! $message) {
            return;
        }

        if (($data['status'] ?? null) === 'sent') {
            if ($message->delivery_status === 'sending') {
                $message->forceFill(['delivery_status' => 'sent'])->save();
                $channel->markOutboundSent();
            }

            return;
        }

        if (($data['status'] ?? null) !== 'failed' || $message->delivery_status === 'failed') {
            return;
        }

        $reason = $this->policy->reason((string) ($data['reason'] ?? ''));
        $this->markFailed($message, $reason);

        // The customer is still waiting for this answer: a person takes the chat.
        $conversation = Conversation::withoutGlobalScopes()->with('company')->find($message->conversation_id);

        if ($message->generated_by === 'ai' && $conversation) {
            app(AiReplyService::class)->escalate($conversation, 'The automatic reply was not sent on WhatsApp: '.$reason, 'ai_error', false);
        }
    }

    /** The bridge (or a disconnection) stopped sending: keep it stopped until a super admin turns it on again. */
    public function applyPause(ConversationChannel $channel, string $code): void
    {
        if (! $channel->web_send_enabled) {
            return;
        }

        $code = Str::limit(preg_replace('/[^a-z_]+/', '', $code) ?: 'paused', 40, '');
        $channel->forceFill(['web_send_paused_at' => now(), 'web_send_pause_reason' => $code])->saveQuietly();
        $reason = $this->policy->reason($code);
        $channel->recordDiagnosticError(__('Sending is paused: :reason', ['reason' => $reason]), 'outbound');

        try {
            app(CourierAlertService::class)->alert(
                (int) $channel->company_id,
                'whatsapp-web-paused',
                'channel-'.$channel->getKey().'-'.$code,
                __('WhatsApp replies paused'),
                $channel->display_name.': '.$reason,
            );
        } catch (Throwable $exception) {
            Log::warning('WhatsApp pause alert failed.', ['channel_id' => $channel->getKey(), 'error' => $exception->getMessage()]);
        }
    }

    /** @throws WhatsAppWebBridgeException when the bridge cannot send; nothing is changed then. */
    public function turnOn(ConversationChannel $channel, User $user): void
    {
        $this->resume($channel);

        $channel->forceFill([
            'web_send_enabled' => true,
            'web_send_accepted_at' => now(),
            'web_send_accepted_by' => $user->getKey(),
        ])->save();
    }

    public function turnOff(ConversationChannel $channel): void
    {
        $channel->forceFill(['web_send_enabled' => false, 'web_ai_enabled' => false])->save();
    }

    /** @throws WhatsAppWebBridgeException when the bridge cannot be told. */
    public function resume(ConversationChannel $channel): void
    {
        $status = $this->bridge->status($channel);

        // A session the bridge does not know yet has nothing paused.
        if ($status !== null) {
            if (! isset($status['sending'])) {
                throw new WhatsAppWebBridgeException(__('This bridge cannot send yet. Redeploy the bridge app with the latest version, then try again.'));
            }

            $this->bridge->resumeSending($channel);
        }

        $channel->forceFill(['web_send_paused_at' => null, 'web_send_pause_reason' => null])->saveQuietly();
        $channel->clearDiagnosticError('outbound');
    }

    /** The chat to write to: where the customer's last message came from, else their number. */
    protected function address(Conversation $conversation): string
    {
        $latest = $conversation->messages()->where('direction', 'incoming')->latest('sent_at')->latest('id')->first();
        $jid = (string) data_get($latest?->raw_payload, 'chat_jid');

        if (Str::endsWith($jid, ['@s.whatsapp.net', '@lid'])) {
            return $jid;
        }

        $contact = (string) $conversation->external_contact_id;

        return str_contains($contact, '@') ? $contact : preg_replace('/\D+/', '', $contact).'@s.whatsapp.net';
    }

    protected function markFailed(ConversationMessage $message, string $reason): void
    {
        $message->forceFill([
            'delivery_status' => 'failed',
            'raw_payload' => ['error' => ['message' => $reason], 'failed_at' => now()->toIso8601String()],
        ])->save();
    }

    protected function refuse(string $reason): never
    {
        throw ValidationException::withMessages(['body' => $reason]);
    }
}
