<?php

namespace App\Services\WhatsAppWeb;

use App\Models\Conversation;
use App\Models\ConversationChannel;
use App\Services\Crm\ContactSuppressionService;
use Illuminate\Support\Str;

/**
 * Whether anything may be sent in a chat on a QR-linked number, and why not.
 * These are the owner's rules in docs/whatsapp-web-rules.md: replies are off
 * until a super admin accepts the risk, only a customer who wrote is answered,
 * only within 24 hours of that message, never after they asked to stop, and
 * never while sending is paused. Pacing and the hourly and daily limits are
 * held by the bridge itself.
 */
class WhatsAppWebSendPolicy
{
    /** Messages that mean "stop" when they are the whole message. */
    protected const STOP_MESSAGES = ['stop', 'unsubscribe', 'স্টপ', 'বন্ধ করুন', 'বন্ধ করেন'];

    /** Phrases that mean "stop" wherever they appear. */
    protected const STOP_PHRASES = [
        'stop messaging', 'stop texting', 'do not message me', "don't message me", 'do not text me', "don't text me",
        'মেসেজ দিবেন না', 'মেসেজ দেবেন না', 'মেসেজ পাঠাবেন না', 'ম্যাসেজ দিবেন না', 'ম্যাসেজ দেবেন না', 'মেসেজ দিয়েন না',
        'message diben na', 'msg diben na', 'massage diben na', 'message pathaben na', 'sms diben na',
    ];

    public function __construct(protected ContactSuppressionService $suppression) {}

    /** Why this chat cannot be answered from the ERP, or null when it can. */
    public function problem(Conversation $conversation): ?string
    {
        $channel = $conversation->channel()->withoutGlobalScopes()->first();

        if ($problem = $this->channelProblem($channel)) {
            return $problem;
        }

        if ((int) $channel->company_id !== (int) $conversation->company_id) {
            return __('This chat belongs to another company\'s channel.');
        }

        if ($conversation->opted_out_at !== null
            || (filled($conversation->contact_phone) && $this->suppression->suppressed((int) $conversation->company_id, (string) $conversation->contact_phone))) {
            return __('This customer asked to stop messages.');
        }

        if (! $conversation->messages()->where('direction', 'incoming')->exists()) {
            return __('Only a chat the customer started can be answered.');
        }

        if (! $conversation->messages()->where('direction', 'incoming')->where('sent_at', '>=', now()->subHours(24))->exists()) {
            return __('The customer wrote more than 24 hours ago. Reply from the WhatsApp Business app on your phone.');
        }

        return null;
    }

    public function channelProblem(?ConversationChannel $channel): ?string
    {
        return match (true) {
            $channel === null || $channel->trashed() => __('This number is in Trash, so nothing can be sent.'),
            ! $channel->is_active => __('This channel is inactive.'),
            ! $channel->web_send_enabled => __('Replies from the ERP are off for this number. Reply from the WhatsApp Business app on your phone.'),
            $channel->web_send_paused_at !== null => __('Sending is paused: :reason', ['reason' => $this->reason($channel->web_send_pause_reason)]),
            $channel->web_status !== 'connected' => __('The number is not connected to WhatsApp right now.'),
            default => null,
        };
    }

    /** The words for a reason code the bridge (or the ERP) recorded. */
    public function reason(?string $code): string
    {
        return match ($code) {
            'duplicate' => __('The same message was just sent in this chat.'),
            'chat_limit' => __('Too many messages to this chat in one hour.'),
            'queue_full' => __('Too many messages are already waiting.'),
            'expired' => __('It waited too long (more than 30 minutes) and was not sent.'),
            'interrupted' => __('The bridge restarted while sending. Check the phone before sending it again.'),
            'paused' => __('Sending is paused on the bridge.'),
            'restricted' => __('WhatsApp restricted this number.'),
            'warning' => __('WhatsApp warned that this number is messaging too much.'),
            'rejected' => __('WhatsApp refused the message.'),
            'photo' => __('The photo link did not open, so the photo was not sent.'),
            'banned' => __('WhatsApp banned this number.'),
            'logged_out' => __('The device was logged out from WhatsApp.'),
            'replaced' => __('The number was opened on another bridge.'),
            default => __('WhatsApp did not send the message.'),
        };
    }

    /** True when the customer's message asks us to stop writing to them. */
    public static function asksToStop(string $body): bool
    {
        $text = (string) preg_replace('/\s+/u', ' ', Str::lower($body));
        // Punctuation at either end is ignored. A pattern, not trim(): "।" is several bytes long.
        $text = (string) preg_replace('/^[\s.!?।]+|[\s.!?।]+$/u', '', $text);

        return in_array($text, self::STOP_MESSAGES, true) || Str::contains($text, self::STOP_PHRASES);
    }
}
