<?php

namespace App\Services\Email\Inbox;

use App\Filament\Pages\EmailInbox;
use App\Models\Company;
use App\Models\EmailAttachment;
use App\Models\EmailMailbox;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\User;
use App\Services\BusinessNotificationService;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

/**
 * Takes in one received message for a mailbox (owner request 2026-11-02): reads it, drops it when it is a message
 * the mailbox already holds (a mail delivered twice, or our own sent mail coming back by copy), joins it to its
 * conversation or starts one, keeps its cleaned text and HTML, stores its files on the company's private storage,
 * matches the sender to a customer or lead, and brings the conversation back to the Inbox when it had been put
 * away. Everything happens inside the mailbox's own company.
 */
class InboundEmailService
{
    /** The largest message taken in, in bytes (the web server's request limit is 16 MB). */
    public const MAX_BYTES = 15 * 1024 * 1024;

    public function __construct(
        protected MimeEmailParser $parser,
        protected EmailSanitizer $sanitizer,
        protected EmailThreadResolver $threads,
        protected EmailContactMatcher $contacts,
        protected CompanyStorageService $storage,
        protected CompanyContext $context,
        protected EmailRuleEngine $rules,
        protected EmailAutoReplier $autoReplier,
    ) {}

    /**
     * @throws \InvalidArgumentException when the text is not a readable message
     */
    public function receive(EmailMailbox $mailbox, string $raw, ?string $envelopeFrom = null): InboundEmailResult
    {
        $email = $this->parser->parse($raw, $envelopeFrom);
        $company = Company::query()->findOrFail($mailbox->company_id);

        return $this->context->within($company, function () use ($mailbox, $company, $email): InboundEmailResult {
            $held = EmailMessage::query()->where('mailbox_id', $mailbox->getKey())->where('message_id', $email->messageId)->first();

            if ($held !== null) {
                return new InboundEmailResult($held, true, false);
            }

            $stored = [];

            try {
                // The files first, so a message row never points at a file that was not written.
                foreach ($email->attachments as $attachment) {
                    $stored[] = [$attachment, $this->storage->putPrivate($company, 'email-attachments', Str::uuid()->toString().'.bin', $attachment->content)];
                }

                $result = DB::transaction(fn (): InboundEmailResult => $this->store($mailbox, $email, $stored));
            } catch (UniqueConstraintViolationException) {
                // The same message arrived twice at the same moment: the first one won.
                $this->discardFiles($company, $stored);

                return new InboundEmailResult(
                    EmailMessage::query()->where('mailbox_id', $mailbox->getKey())->where('message_id', $email->messageId)->firstOrFail(),
                    true,
                    false,
                );
            } catch (Throwable $exception) {
                $this->discardFiles($company, $stored);

                throw $exception;
            }

            // The message is kept now: whatever happens below must never take its files away.
            $this->applyRules($mailbox, $result);
            $this->alert($mailbox, $company, $result);
            $this->autoReply($mailbox, $result);

            return $result;
        });
    }

    /**
     * Takes in an OLD message read from the company's previous mail server (owner request 2026-11-05: the Hostinger mailboxes).
     * It is the same storage as {@see self::receive()} (parsing, files, Message-ID de-duplication, conversations), but the
     * message keeps its own date, is already read, and nothing else happens: no staff alert, no rules, no AI answer.
     *
     * @param  string  $direction  EmailMessage::IN for the Inbox, EmailMessage::OUT for the Sent folder
     * @return InboundEmailResult|null null when the text is not a readable message
     */
    public function import(EmailMailbox $mailbox, string $raw, string $direction): ?InboundEmailResult
    {
        try {
            $email = $this->parser->parse($raw, null);
        } catch (\InvalidArgumentException) {
            return null;
        }

        $company = Company::query()->findOrFail($mailbox->company_id);

        return $this->context->within($company, function () use ($mailbox, $company, $email, $direction): InboundEmailResult {
            $held = EmailMessage::query()->where('mailbox_id', $mailbox->getKey())->where('message_id', $email->messageId)->first();

            if ($held !== null) {
                return new InboundEmailResult($held, true, false);
            }

            $stored = [];

            try {
                foreach ($email->attachments as $attachment) {
                    $stored[] = [$attachment, $this->storage->putPrivate($company, 'email-attachments', Str::uuid()->toString().'.bin', $attachment->content)];
                }

                return DB::transaction(fn (): InboundEmailResult => $this->store($mailbox, $email, $stored, $direction));
            } catch (UniqueConstraintViolationException) {
                $this->discardFiles($company, $stored);

                return new InboundEmailResult(
                    EmailMessage::query()->where('mailbox_id', $mailbox->getKey())->where('message_id', $email->messageId)->firstOrFail(),
                    true,
                    false,
                );
            } catch (Throwable $exception) {
                $this->discardFiles($company, $stored);

                throw $exception;
            }
        });
    }

    /** The mailbox's rules (label, assign, archive) on the message just kept; they can never fail the delivery. */
    protected function applyRules(EmailMailbox $mailbox, InboundEmailResult $result): void
    {
        $thread = EmailThread::query()->find($result->message->thread_id);

        if ($thread !== null) {
            $this->rules->apply($mailbox, $thread, (string) $result->message->from_address, $result->message->from_name, (string) $result->message->subject);
        }
    }

    /** Lets the AI answer the message after the mailbox's waiting time, when the owner switched that on; it can never fail the delivery. */
    protected function autoReply(EmailMailbox $mailbox, InboundEmailResult $result): void
    {
        try {
            $this->autoReplier->schedule($mailbox, $result);
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * Tells staff a new message came in (the ERP bell and push), when the mailbox's "Alert staff" setting is on: the one it
     * is assigned to, else everyone who may answer CRM mail. Not for a duplicate, and not for spam or the Trash. The message
     * is already kept, so nothing here may fail the delivery.
     */
    protected function alert(EmailMailbox $mailbox, Company $company, InboundEmailResult $result): void
    {
        if ($result->duplicate || ! $mailbox->setting('notify')) {
            return;
        }

        try {
            $thread = EmailThread::query()->find($result->message->thread_id);

            if ($thread === null || $thread->folder !== EmailThread::FOLDER_INBOX) {
                return;
            }

            $message = $result->message;
            $title = __('New email from :name', ['name' => $message->from_name ?: $message->from_address]);
            $body = filled($message->subject) ? (string) $message->subject : __('(no subject)');
            $url = EmailInbox::getUrl(['mailbox' => $mailbox->getKey(), 'thread' => $thread->getKey()], panel: 'admin');
            $notifications = app(BusinessNotificationService::class);
            $assignee = $thread->assigned_to ? User::query()->find($thread->assigned_to) : null;

            // Only people who may open this mailbox hear about its mail (owner request 2026-11-19).
            if ($assignee !== null && $assignee->canOpenEmailMailbox($mailbox)) {
                $notifications->notifyUser($assignee, 'email.received', $title, $body, ['thread_id' => (string) $thread->getKey(), 'company_id' => (string) $mailbox->company_id], $url, __('Open email'));
            } else {
                $notifications->notifyCompany($company, 'email.received', 'crm.manage', $title, $body, ['thread_id' => (string) $thread->getKey()], $url, __('Open email'), fn (User $user): bool => $user->canOpenEmailMailbox($mailbox));
            }
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** @param  array<int, array{0: ParsedAttachment, 1: string}>  $stored */
    protected function store(EmailMailbox $mailbox, ParsedEmail $email, array $stored, ?string $imported = null): InboundEmailResult
    {
        $out = $imported === EmailMessage::OUT;
        $thread = $this->threads->resolve($mailbox, $email);
        $newThread = $thread === null;
        $text = mb_substr($email->text, 0, 1_000_000);
        $snippet = $this->snippet($text);

        if ($thread === null) {
            $thread = EmailThread::query()->create([
                'company_id' => $mailbox->company_id,
                'mailbox_id' => $mailbox->getKey(),
                'subject' => $email->subject,
                // Sent mail has no Inbox of its own: a conversation that only we wrote lives under Sent / All mail.
                'folder' => $out ? EmailThread::FOLDER_ARCHIVED : EmailThread::FOLDER_INBOX,
                'contact_email' => $out ? ($email->to[0]['address'] ?? $email->fromAddress) : $email->fromAddress,
                'contact_name' => $out ? ($email->to[0]['name'] ?? null) : $email->fromName,
                'status' => EmailThread::STATUS_OPEN,
            ]);
        }

        $message = EmailMessage::query()->create([
            'company_id' => $mailbox->company_id,
            'thread_id' => $thread->getKey(),
            'mailbox_id' => $mailbox->getKey(),
            'direction' => $out ? EmailMessage::OUT : EmailMessage::IN,
            'kind' => EmailMessage::KIND_MESSAGE,
            'status' => $out ? EmailMessage::STATUS_SENT : EmailMessage::STATUS_RECEIVED,
            'message_id' => $email->messageId,
            'in_reply_to' => $email->inReplyTo,
            'references' => $email->references === [] ? null : implode(' ', $email->references),
            'from_address' => $email->fromAddress,
            'from_name' => $email->fromName,
            'reply_to_addresses' => $email->replyTo === [] ? null : $email->replyTo,
            'to_addresses' => $email->to,
            'cc_addresses' => $email->cc === [] ? null : $email->cc,
            'subject' => $email->subject,
            'body_text' => $text,
            'body_html' => $email->html === null ? null : $this->sanitizer->clean($email->html),
            'is_read' => $imported !== null,
            'is_automated' => $email->automated,
            'auth_failed' => $email->senderFailed,
            'sent_at' => $email->date,
            'raw_size' => $email->rawSize,
        ]);

        foreach ($stored as [$attachment, $path]) {
            EmailAttachment::query()->create([
                'company_id' => $mailbox->company_id,
                'message_id' => $message->getKey(),
                'filename' => $attachment->filename,
                'mime' => $attachment->mime,
                'size' => $attachment->size(),
                'path' => $path,
                'content_id' => $attachment->contentId,
                'is_inline' => $attachment->inline,
            ]);
        }

        $imported === null
            ? $this->updateThread($mailbox, $thread, $email, $snippet, $stored !== [])
            : $this->updateImportedThread($mailbox, $thread, $email, $snippet, $stored !== [], $out);

        if ($imported === null) {
            $mailbox->forceFill(['last_received_at' => now()])->save();
        }

        return new InboundEmailResult($message, false, $newThread);
    }

    /**
     * The conversation counters for an old, already read message: its own date, nothing unread, and the folder, snooze and
     * status of the conversation are left as they are (an old mail must not pull a conversation back into the Inbox).
     */
    protected function updateImportedThread(EmailMailbox $mailbox, EmailThread $thread, ParsedEmail $email, string $snippet, bool $hasFiles, bool $out): void
    {
        $newest = $thread->last_message_at === null || $email->date->gte($thread->last_message_at);

        $thread->message_count = $thread->message_count + 1;
        $thread->has_attachments = $thread->has_attachments || $hasFiles;

        if ($newest) {
            $thread->snippet = $snippet;
            $thread->last_message_at = $email->date;
        }

        if ($out) {
            $thread->last_outbound_at = $thread->last_outbound_at === null || $email->date->gt($thread->last_outbound_at) ? $email->date : $thread->last_outbound_at;
        } else {
            $thread->last_inbound_at = $thread->last_inbound_at === null || $email->date->gt($thread->last_inbound_at) ? $email->date : $thread->last_inbound_at;
        }

        if ($mailbox->setting('match_customers')) {
            $this->linkContacts($mailbox, $thread, $email);
        }

        $thread->save();
    }

    protected function updateThread(EmailMailbox $mailbox, EmailThread $thread, ParsedEmail $email, string $snippet, bool $hasFiles): void
    {
        $thread->message_count = $thread->message_count + 1;
        $thread->unread_count = $thread->unread_count + 1;
        $thread->snippet = $snippet;
        $thread->last_message_at = $email->date->gt($thread->last_message_at ?? $email->date) ? $email->date : ($thread->last_message_at ?? $email->date);
        $thread->last_inbound_at = $email->date;
        $thread->has_attachments = $thread->has_attachments || $hasFiles;

        // A reply to a conversation that was archived or deleted brings it back; one marked as spam stays there.
        if (in_array($thread->folder, [EmailThread::FOLDER_ARCHIVED, EmailThread::FOLDER_TRASH], true)) {
            $thread->folder = EmailThread::FOLDER_INBOX;
            $thread->trashed_at = null;
        }

        // A snoozed conversation that gets a new message is back in the Inbox at once, as in Gmail.
        $thread->snoozed_until = null;
        $thread->snoozed_by = null;

        // A customer who writes again after the staff closed the conversation reopens it.
        if ($thread->status === EmailThread::STATUS_CLOSED) {
            $thread->status = EmailThread::STATUS_OPEN;
        }

        if ($mailbox->setting('match_customers')) {
            $this->linkContacts($mailbox, $thread, $email);
        }

        $thread->save();
    }

    /**
     * Ties the conversation to the customer, the lead and the unfinished website form of the mail (EmailContactMatcher):
     * only what is still empty is filled, so a link staff made by hand is never replaced. The lead is found by the
     * "Q-" reference in the subject first, then by the sender's newest lead (Noor Solar move, step 1b part 2).
     */
    protected function linkContacts(EmailMailbox $mailbox, EmailThread $thread, ParsedEmail $email): void
    {
        if ($thread->customer_id !== null && $thread->lead_id !== null) {
            return;
        }

        $match = $this->contacts->match((int) $mailbox->company_id, (string) $thread->contact_email, $email->subject);
        $thread->customer_id ??= $match['customer_id'];
        $thread->lead_id ??= $match['lead_id'];

        if ($thread->lead_id === null) {
            $thread->form_lead_id ??= $match['form_lead_id'];
        }
    }

    protected function snippet(string $text): string
    {
        return mb_substr(trim((string) preg_replace('/\s+/u', ' ', $text)), 0, 200);
    }

    /** @param  array<int, array{0: ParsedAttachment, 1: string}>  $stored */
    protected function discardFiles(Company $company, array $stored): void
    {
        foreach ($stored as [, $path]) {
            try {
                $location = $this->storage->locatePrivate($path, $company);

                if ($location !== null) {
                    Storage::disk($location['disk'])->delete($location['path']);
                }
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }
}
