<?php

namespace App\Services\NoorImport\Importers;

use App\Models\EmailAttachment;
use App\Models\EmailMailbox;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Services\Email\Inbox\EmailSanitizer;
use App\Services\Email\Inbox\EmailThreadStats;
use App\Services\NoorImport\Concerns\ReadsOldRows;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use App\Services\NoorImport\StaffMap;
use Illuminate\Support\Str;

/**
 * The staff inbox of the website (`EmailThread`, `EmailMessage`) becomes conversations of the ERP's e-mail inbox, with
 * their files, tied to the lead, unfinished form and customer the website had tied them to (step 1b import). Runs after
 * `account`, `quote_request` and `form_lead`.
 *
 * - They go into one mailbox of the company: the one given with `--mailbox=`, else the company's only mailbox. With no
 *   mailbox, or several and none chosen, the part is left out and says so.
 * - A message already in that mailbox (same Message-ID; the ERP may already read the same address) is not copied, and
 *   the rest of its conversation joins the conversation it is in.
 * - Old messages are read except the newest unread ones the website still counted; "done" conversations are closed.
 * - Each file named in `attachmentsJson` is copied into the company's private storage; one missing from the export is
 *   noted.
 */
class EmailThreadImporter extends Importer
{
    use ReadsOldRows;

    public function entity(): string
    {
        return 'email_thread';
    }

    public function run(ImportContext $context): void
    {
        $threads = $context->export->rows('EmailThread');

        if ($threads === []) {
            return;
        }

        $mailbox = $this->mailbox($context);

        if ($mailbox === null) {
            $context->report->count($this->entity(), ImportReport::SKIPPED, count($threads));

            return;
        }

        $staff = new StaffMap($context);
        $messages = [];

        foreach ($context->export->rows('EmailMessage') as $row) {
            $messages[(string) ($row['threadId'] ?? '')][] = $row;
        }

        foreach ($threads as $row) {
            $id = (string) ($row['id'] ?? '');

            if ($id === '') {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $own = $messages[$id] ?? [];
            usort($own, fn (array $a, array $b): int => strcmp((string) ($a['createdAt'] ?? ''), (string) ($b['createdAt'] ?? '')));
            $made = ['message' => 0, 'present' => 0, 'file' => 0];

            // By reference: an arrow function would count into a copy.
            $thread = $this->create($context, $id, function () use ($context, $mailbox, $staff, $row, $own, &$made): EmailThread {
                return $this->make($context, $mailbox, $staff, $row, $own, $made);
            });

            if ($thread !== null) {
                $context->report->count('email_message', ImportReport::CREATED, $made['message']);
                $context->report->count('email_message', ImportReport::EXISTING, $made['present']);
                $context->report->count('email_attachment', ImportReport::CREATED, $made['file']);
            }
        }

        $staff->noteMissing($this->entity());
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  list<array<string, mixed>>  $messages
     * @param  array<string, int>  $made
     */
    private function make(ImportContext $context, EmailMailbox $mailbox, StaffMap $staff, array $row, array $messages, array &$made): EmailThread
    {
        $ids = array_values(array_filter(array_map(fn (array $message): ?string => $this->messageId($message['messageId'] ?? null), $messages)));
        $present = $ids === [] ? collect() : EmailMessage::query()->where('mailbox_id', $mailbox->getKey())->whereIn('message_id', $ids)->get(['id', 'thread_id', 'message_id']);
        $thread = $present->isNotEmpty() ? EmailThread::query()->find($present->first()->thread_id) : null;
        $createdAt = $this->date($row['createdAt'] ?? null) ?? now();
        $done = strtoupper(trim((string) ($row['status'] ?? 'OPEN'))) === 'DONE';
        $links = array_filter([
            'lead_id' => $this->knownId($context, 'quote_request', $row['quoteId'] ?? null),
            'form_lead_id' => $this->knownId($context, 'form_lead', $row['formLeadId'] ?? null),
            'customer_id' => $this->knownId($context, 'account', $row['userId'] ?? null),
        ]);

        if ($thread === null) {
            $thread = new EmailThread([
                'company_id' => $mailbox->company_id,
                'mailbox_id' => $mailbox->getKey(),
                'subject' => Str::limit(trim((string) ($row['subject'] ?? '')), 255, ''),
                'folder' => EmailThread::FOLDER_INBOX,
                'contact_email' => $this->text(mb_strtolower((string) ($row['customerEmail'] ?? '')), 190),
                'contact_name' => $this->text($row['customerName'] ?? null, 190),
                'status' => $done ? EmailThread::STATUS_CLOSED : EmailThread::STATUS_OPEN,
            ] + $links);
            $thread->created_at = $createdAt;
            $thread->updated_at = $createdAt;
            $thread->save();
        } else {
            // Keep what is already set on the conversation here (a link made by hand is never replaced).
            $thread->forceFill(array_filter($links, fn ($value, string $key): bool => blank($thread->{$key}), ARRAY_FILTER_USE_BOTH))->save();
        }

        $known = $present->pluck('message_id')->all();
        $unread = max(0, (int) ($row['unreadCount'] ?? 0));
        $inbound = array_keys(array_filter($messages, fn (array $message): bool => strtoupper((string) ($message['direction'] ?? '')) === 'IN'));
        // The website's unread count is the newest incoming messages.
        $unreadIndexes = array_flip(array_slice($inbound, max(0, count($inbound) - $unread)));

        foreach ($messages as $index => $message) {
            $messageId = $this->messageId($message['messageId'] ?? null);

            if ($messageId !== null && in_array($messageId, $known, true)) {
                $made['present']++;

                continue;
            }

            $this->message($context, $mailbox, $staff, $thread, $message, $messageId, isset($unreadIndexes[$index]), $made);

            if ($messageId !== null) {
                $known[] = $messageId;
            }
        }

        app(EmailThreadStats::class)->refresh($thread);

        return $thread;
    }

    /**
     * @param  array<string, mixed>  $row
     * @param  array<string, int>  $made
     */
    private function message(ImportContext $context, EmailMailbox $mailbox, StaffMap $staff, EmailThread $thread, array $row, ?string $messageId, bool $unread, array &$made): void
    {
        $out = strtoupper(trim((string) ($row['direction'] ?? ''))) === 'OUT';
        $failed = strtoupper(trim((string) ($row['status'] ?? ''))) === 'FAILED';
        $at = $this->date($row['createdAt'] ?? null) ?? now();
        $html = $this->text($row['htmlBody'] ?? null);
        $sentBy = $out ? $staff->userId($row['sentBy'] ?? null) : null;

        $message = new EmailMessage([
            'company_id' => $mailbox->company_id,
            'thread_id' => $thread->getKey(),
            'mailbox_id' => $mailbox->getKey(),
            'direction' => $out ? EmailMessage::OUT : EmailMessage::IN,
            'kind' => EmailMessage::KIND_MESSAGE,
            'status' => $out ? ($failed ? EmailMessage::STATUS_FAILED : EmailMessage::STATUS_SENT) : EmailMessage::STATUS_RECEIVED,
            'message_id' => $messageId,
            'in_reply_to' => $this->messageId($row['inReplyTo'] ?? null),
            'from_address' => $this->text(mb_strtolower((string) ($row['fromEmail'] ?? '')), 190),
            'from_name' => $this->text($row['fromName'] ?? null, 190),
            'to_addresses' => $this->addresses((string) ($row['toEmail'] ?? '')),
            'subject' => Str::limit(trim((string) ($row['subject'] ?? '')), 255, ''),
            'body_text' => mb_substr((string) ($row['textBody'] ?? ''), 0, 1_000_000),
            'body_html' => $html === null ? null : app(EmailSanitizer::class)->clean($html),
            'is_read' => $out || ! $unread,
            'sent_at' => $at,
            'user_id' => $sentBy,
            'error' => $failed ? 'Failed on the old website'.($out && $sentBy === null && filled($row['sentBy'] ?? null) ? ' ['.$staff->label($row['sentBy']).']' : '') : null,
        ]);
        $message->created_at = $at;
        $message->updated_at = $at;
        $message->save();
        $made['message']++;

        foreach ($this->files($row['attachmentsJson'] ?? null) as $file) {
            $path = $context->copyPrivateFile($file['url'], 'email-attachments', $this->entity());

            if ($path === null) {
                continue;
            }

            EmailAttachment::query()->create([
                'company_id' => $mailbox->company_id,
                'message_id' => $message->getKey(),
                'filename' => Str::limit($file['name'], 255, ''),
                'mime' => Str::limit($file['mime'], 120, ''),
                'size' => $file['size'],
                'path' => $path,
                'is_inline' => false,
            ]);
            $made['file']++;
        }
    }

    /** The mailbox the conversations go to, or null (with a note). */
    private function mailbox(ImportContext $context): ?EmailMailbox
    {
        $chosen = trim((string) ($context->options['mailbox'] ?? ''));
        $mailboxes = EmailMailbox::query()->orderBy('id')->get();

        if ($chosen !== '') {
            $mailbox = $mailboxes->first(fn (EmailMailbox $box): bool => (string) $box->getKey() === $chosen || mb_strtolower((string) $box->address) === mb_strtolower($chosen));

            if ($mailbox === null) {
                $context->report->note($this->entity(), __('No mailbox ":mailbox" in this company: the e-mails were left out.', ['mailbox' => $chosen]));
            }

            return $mailbox;
        }

        if ($mailboxes->count() === 1) {
            return $mailboxes->first();
        }

        $context->report->note($this->entity(), $mailboxes->isEmpty()
            ? __('This company has no e-mail mailbox yet: the e-mails were left out. Add the mailbox, then run again with --only=email_thread.')
            : __('This company has several mailboxes: the e-mails were left out. Choose one with --mailbox=<id or address> (:list).', ['list' => $mailboxes->map(fn (EmailMailbox $box): string => $box->getKey().' '.$box->address)->implode(', ')]));

        return null;
    }

    private function messageId(mixed $value): ?string
    {
        $id = trim((string) $value, " \t\r\n<>");

        return $id === '' ? null : mb_substr($id, 0, 255);
    }

    /** @return list<array{address: string, name: null}> */
    private function addresses(string $value): array
    {
        return collect(preg_split('/[,;]+/', $value) ?: [])
            ->map(fn (string $address): string => mb_strtolower(trim($address)))
            ->filter()
            ->map(fn (string $address): array => ['address' => $address, 'name' => null])
            ->values()
            ->all();
    }

    /** @return list<array{url: string, name: string, mime: string, size: int}> */
    private function files(mixed $json): array
    {
        $list = is_string($json) ? json_decode($json, true) : $json;

        if (! is_array($list)) {
            return [];
        }

        $files = [];

        foreach ($list as $file) {
            $url = is_array($file) ? trim((string) ($file['url'] ?? '')) : '';

            if ($url === '') {
                continue;
            }

            $files[] = [
                'url' => $url,
                'name' => trim((string) ($file['name'] ?? '')) ?: basename($url),
                'mime' => trim((string) ($file['mimeType'] ?? '')) ?: 'application/octet-stream',
                'size' => max(0, (int) ($file['size'] ?? 0)),
            ];
        }

        return $files;
    }
}
