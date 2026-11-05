<?php

namespace App\Services\Email\Inbox;

use App\Models\EmailMailbox;
use App\Models\EmailMessage;
use App\Models\EmailThread;

/**
 * Decides which conversation a received message belongs to. First by the ids the sender's mail program put in
 * In-Reply-To / References (they name messages we already hold, sent or received); failing that, by the same
 * subject (without Re: / Fwd:) from the same person within two weeks; otherwise it starts a new conversation.
 */
class EmailThreadResolver
{
    /** How long a same-subject message from the same person still joins the earlier conversation. */
    public const SUBJECT_WINDOW_DAYS = 14;

    public function resolve(EmailMailbox $mailbox, ParsedEmail $email): ?EmailThread
    {
        $ids = array_values(array_filter([$email->inReplyTo, ...array_reverse($email->references)]));

        if ($ids !== []) {
            $threadId = EmailMessage::query()
                ->where('mailbox_id', $mailbox->getKey())
                ->whereIn('message_id', $ids)
                ->orderByDesc('id')
                ->value('thread_id');

            $thread = $threadId === null ? null : EmailThread::query()->where('mailbox_id', $mailbox->getKey())->find($threadId);

            // Anyone can copy a Message-ID out of a mail we sent. Only a person already in the conversation joins it by the ids;
            // anyone else starts a conversation of their own (or joins one of their own by the subject below).
            if ($thread !== null && $this->takesPart($thread, $email->fromAddress)) {
                return $thread;
            }
        }

        $subject = self::normalizeSubject($email->subject);

        if ($subject === '') {
            return null;
        }

        return EmailThread::query()
            ->where('mailbox_id', $mailbox->getKey())
            ->where('contact_email', $email->fromAddress)
            ->where('folder', '!=', EmailThread::FOLDER_TRASH)
            ->where('last_message_at', '>=', now()->subDays(self::SUBJECT_WINDOW_DAYS))
            ->orderByDesc('last_message_at')
            ->limit(20)
            ->get()
            ->first(fn (EmailThread $thread): bool => self::normalizeSubject((string) $thread->subject) === $subject);
    }

    /** Is the address the conversation's contact, or on any of its messages (sender, To or Cc)? */
    protected function takesPart(EmailThread $thread, string $address): bool
    {
        $address = mb_strtolower($address);

        if (mb_strtolower((string) $thread->contact_email) === $address) {
            return true;
        }

        $like = '%"'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $address).'"%';

        return EmailMessage::query()
            ->where('thread_id', $thread->getKey())
            ->where(fn ($query) => $query->where('from_address', $address)
                ->orWhereRaw("to_addresses LIKE ? ESCAPE '!'", [$like])
                ->orWhereRaw("cc_addresses LIKE ? ESCAPE '!'", [$like]))
            ->exists();
    }

    /** The subject without any run of "Re:", "Fwd:" and the like, lower case, single spaces: what two replies share. */
    public static function normalizeSubject(string $subject): string
    {
        $subject = mb_strtolower(trim($subject));

        do {
            $before = $subject;
            $subject = trim((string) preg_replace('/^(re|fw|fwd|aw|sv|vs|wg)(\[\d+\])?\s*:\s*/iu', '', $subject));
        } while ($subject !== $before);

        return trim((string) preg_replace('/\s+/u', ' ', $subject));
    }
}
