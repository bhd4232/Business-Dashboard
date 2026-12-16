<?php

namespace App\Http\Controllers\Api\MobileApp;

use App\Http\Controllers\Controller;
use App\Models\Broadcast;
use App\Models\Company;
use App\Models\EmailAttachment;
use App\Models\EmailMailbox;
use App\Models\EmailMessage;
use App\Models\EmailThread;
use App\Models\SmsLog;
use App\Models\User;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use App\Services\Email\Inbox\EmailMailboxAccess;
use App\Services\Email\Inbox\EmailSendException;
use App\Services\Email\Inbox\OutboundEmailService;
use App\Services\MobileAppStaffAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * ERP Email Inbox & SMS Summary on the mobile app (docs/mobile-app/ERP-MODULES.md §1).
 *
 * Enforces `crm.view` / `crm.manage` AND per-mailbox `EmailMailboxAccess`, and sends
 * replies/new emails through `OutboundEmailService` — never bypassing the ERP's rules.
 */
class OfficeEmailSmsController extends Controller
{
    public const LIST_LIMIT = 60;

    public function __construct(
        protected MobileAppStaffAccess $staffAccess,
        protected CompanyContext $context,
        protected EmailMailboxAccess $mailboxAccess,
        protected OutboundEmailService $outbound,
    ) {}

    public function threads(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('crm.view')) {
            return $this->forbidden();
        }

        $folder = trim((string) $request->query('folder', 'inbox'));
        // The web's folders: Inbox, Sent, Archived, Spam, Trash.
        if (! in_array($folder, ['inbox', 'sent', ...EmailThread::FOLDERS], true)) {
            $folder = 'inbox';
        }
        $search = trim((string) $request->query('q', ''));
        $canSend = $user->hasPermission('crm.manage');

        $mailboxes = [];
        $threads = [];
        $unreadTotal = 0;

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            $this->context->within($company, function () use ($company, $user, $folder, $search, &$mailboxes, &$threads, &$unreadTotal): void {
                $allowedIds = $this->mailboxAccess->allowedIds($user, (int) $company->getKey());

                $boxes = EmailMailbox::query()
                    ->where('is_active', true)
                    ->when($allowedIds !== null, fn (Builder $q) => $q->whereIn('id', $allowedIds))
                    ->orderBy('name')
                    ->get(['id', 'name', 'address', 'settings']);
                // The "Alert staff on new mail" switch is changed by whoever may open Email inbox settings on the web.
                $canChangeNotify = $user->canManageSettings() && $user->canAccessCompany((int) $company->getKey());
                // The company's own logo for the mail page's company switch (owner 2026-12-15), as on the Website page.
                $logo = $boxes->isEmpty() ? null : OfficeWebsiteController::logoUrl($company);

                foreach ($boxes as $box) {
                    $mailboxes[] = [
                        'company_id' => (int) $company->getKey(),
                        'company_name' => (string) $company->name,
                        'company_logo_url' => $logo,
                        'id' => (int) $box->getKey(),
                        'name' => (string) $box->name,
                        'address' => (string) $box->address,
                        'notify' => (bool) $box->setting('notify'),
                        'can_change_notify' => $canChangeNotify,
                    ];
                }

                if ($allowedIds !== null && $allowedIds === []) {
                    return;
                }

                $rows = EmailThread::query()
                    ->with('mailbox:id,name,address')
                    ->when($allowedIds !== null, fn (Builder $q) => $q->whereIn('mailbox_id', $allowedIds))
                    ->when($folder === 'sent', fn (Builder $q) => $q->whereNotNull('last_outbound_at')->where('folder', '!=', EmailThread::FOLDER_TRASH))
                    ->when($folder !== 'sent', fn (Builder $q) => $q->where('folder', $folder))
                    ->when($search !== '', fn (Builder $q) => $q->where(fn (Builder $inner) => $inner
                        ->where('subject', 'like', '%'.$search.'%')
                        ->orWhere('contact_name', 'like', '%'.$search.'%')
                        ->orWhere('contact_email', 'like', '%'.$search.'%')
                        ->orWhere('snippet', 'like', '%'.$search.'%')))
                    ->orderByDesc('last_message_at')
                    ->orderByDesc('id')
                    ->limit(self::LIST_LIMIT)
                    ->get();

                foreach ($rows as $t) {
                    $unreadTotal += (int) ($t->unread_count ?? 0);
                    $threads[] = [
                        'company_id' => (int) $company->getKey(),
                        'company_name' => (string) $company->name,
                        'id' => (int) $t->getKey(),
                        'mailbox_id' => (int) $t->mailbox_id,
                        'mailbox_name' => (string) ($t->mailbox?->name ?? ''),
                        'subject' => (string) ($t->subject ?: __('(No subject)')),
                        'snippet' => (string) ($t->snippet ?? ''),
                        'contact_name' => $t->contact_name,
                        'contact_email' => $t->contact_email,
                        'unread_count' => (int) ($t->unread_count ?? 0),
                        'last_message_at' => $t->last_message_at?->toIso8601String(),
                    ];
                }
            });
        }

        usort($threads, fn (array $a, array $b): int => strcmp((string) ($b['last_message_at'] ?? ''), (string) ($a['last_message_at'] ?? '')));

        return response()->json([
            'ok' => true,
            'can_send' => $canSend,
            'unread_total' => $unreadTotal,
            'mailboxes' => $mailboxes,
            'items' => array_slice($threads, 0, self::LIST_LIMIT),
        ]);
    }

    public function showThread(Request $request, int $company, int $thread): JsonResponse
    {
        return $this->inCompany($request, $company, 'crm.view', function (Company $company, User $user) use ($thread): JsonResponse {
            $record = EmailThread::query()
                ->with(['mailbox:id,name,address', 'messages' => fn ($q) => $q->where('kind', EmailMessage::KIND_MESSAGE)->orderBy('id'), 'messages.attachments'])
                ->findOrFail($thread);

            if ($record->mailbox_id && ! $this->mailboxAccess->canOpen($user, (int) $record->mailbox_id)) {
                return $this->forbidden();
            }

            if ($record->unread_count > 0 && $user->hasPermission('crm.manage')) {
                $record->messages()->where('direction', EmailMessage::IN)->where('is_read', false)->update(['is_read' => true]);
                $record->forceFill(['unread_count' => 0])->save();
            }

            return response()->json([
                'ok' => true,
                'company_id' => (int) $company->getKey(),
                'company_name' => (string) $company->name,
                'id' => (int) $record->getKey(),
                'mailbox_name' => (string) ($record->mailbox?->name ?? ''),
                'subject' => (string) ($record->subject ?: __('(No subject)')),
                'contact_name' => $record->contact_name,
                'contact_email' => $record->contact_email,
                'can_reply' => $user->hasPermission('crm.manage') && $record->messages->isNotEmpty(),
                'messages' => $record->messages->map(fn (EmailMessage $m): array => [
                    'id' => (int) $m->getKey(),
                    'direction' => (string) $m->direction,
                    'from_name' => $m->from_name ?: $m->from_address,
                    'from_address' => $m->from_address,
                    'body_text' => trim((string) ($m->body_text ?: strip_tags((string) $m->body_html))),
                    // The cleaned HTML the web shows; the app draws it as plain styled text (no scripts, no remote pictures).
                    'body_html' => $m->body_html,
                    'attachments' => $m->attachments->where('is_inline', false)->values()->map(fn (EmailAttachment $a): array => [
                        'id' => (int) $a->getKey(),
                        'filename' => (string) $a->filename,
                        'mime' => (string) $a->mime,
                        'size' => (int) $a->size,
                    ])->all(),
                    'status' => (string) ($m->status ?? ''),
                    'sent_at' => ($m->sent_at ?? $m->created_at)?->toIso8601String(),
                ])->values()->all(),
            ]);
        });
    }

    public function reply(Request $request, int $company, int $thread): JsonResponse
    {
        return $this->inCompany($request, $company, 'crm.manage', function (Company $company, User $user) use ($request, $thread): JsonResponse {
            $data = $request->validate([
                'body' => ['required_without:body_html', 'nullable', 'string', 'max:10000'],
                'body_html' => ['required_without:body', 'nullable', 'string', 'max:60000'],
                ...$this->attachmentRules(),
            ]);

            $record = EmailThread::query()
                ->with(['messages' => fn ($q) => $q->where('kind', EmailMessage::KIND_MESSAGE)->orderByDesc('id')])
                ->findOrFail($thread);

            if ($record->mailbox_id && ! $this->mailboxAccess->canOpen($user, (int) $record->mailbox_id)) {
                return $this->forbidden();
            }

            $original = $record->messages->first();
            if (! $original) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Cannot reply to an empty thread.')], 422);
            }

            try {
                $draft = $this->outbound->startReply($original, $user, false);
                $this->outbound->saveDraft($draft, ['body_html' => $this->bodyHtml($data)]);

                try {
                    $this->attach($draft, $request);
                } catch (EmailSendException $exception) {
                    $this->outbound->discardDraft($draft->fresh());

                    throw $exception;
                }
                $this->outbound->queue($draft->fresh(), $user, null, true);
            } catch (EmailSendException $exception) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => $exception->getMessage()], 422);
            }

            return response()->json(['ok' => true, 'message' => __('Reply sent.')]);
        });
    }

    public function compose(Request $request, int $company): JsonResponse
    {
        return $this->inCompany($request, $company, 'crm.manage', function (Company $company, User $user) use ($request): JsonResponse {
            $data = $request->validate([
                'mailbox_id' => ['required', 'integer'],
                'to' => ['required', 'string', 'max:300'],
                'subject' => ['required', 'string', 'max:255'],
                'body' => ['required_without:body_html', 'nullable', 'string', 'max:10000'],
                'body_html' => ['required_without:body', 'nullable', 'string', 'max:60000'],
                ...$this->attachmentRules(),
            ]);

            $mailbox = EmailMailbox::query()->where('is_active', true)->find((int) $data['mailbox_id']);
            if (! $mailbox || ! $this->mailboxAccess->canOpen($user, $mailbox)) {
                return $this->forbidden();
            }

            try {
                $draft = $this->outbound->startNew($mailbox, $user);
                $saved = $this->outbound->saveDraft($draft, [
                    'to' => trim((string) $data['to']),
                    'subject' => trim((string) $data['subject']),
                    'body_html' => $this->bodyHtml($data),
                ]);

                if ($saved['invalid'] !== []) {
                    $this->outbound->discardDraft($saved['draft']);

                    return response()->json(['ok' => false, 'error' => 'refused', 'message' => __('Invalid email address.')], 422);
                }

                try {
                    $this->attach($saved['draft'], $request);
                } catch (EmailSendException $exception) {
                    $this->outbound->discardDraft($saved['draft']->fresh());

                    throw $exception;
                }

                $this->outbound->queue($saved['draft']->fresh(), $user, null, true);
            } catch (EmailSendException $exception) {
                return response()->json(['ok' => false, 'error' => 'refused', 'message' => $exception->getMessage()], 422);
            }

            return response()->json(['ok' => true, 'message' => __('Email sent.')], 201);
        });
    }

    /** One file of an email, with the same checks as the web's download (company, crm.view, the mailbox). */
    public function attachment(Request $request, int $company, int $attachment, CompanyStorageService $storage): StreamedResponse|JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');
        $open = $this->staffAccess->companiesFor($user)->first(fn (Company $c): bool => (int) $c->getKey() === $company);

        if (! $user->hasPermission('crm.view') || ! $open) {
            return $this->notFound();
        }

        $file = EmailAttachment::withoutGlobalScopes()->where('company_id', $open->getKey())->find($attachment);
        $mailboxId = $file ? EmailMessage::withoutGlobalScopes()->whereKey($file->message_id)->value('mailbox_id') : null;

        if (! $file || $mailboxId === null || ! $user->canOpenEmailMailbox((int) $mailboxId)) {
            return $this->notFound();
        }

        try {
            $location = $storage->locatePrivate($file->path, $open);
        } catch (InvalidArgumentException) {
            $location = null;
        }

        if ($location === null) {
            return $this->notFound();
        }

        // Always a download with a neutral type: the phone picks the viewer by the file name.
        return Storage::disk($location['disk'])->download($location['path'], $file->filename, [
            'Content-Type' => 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** "Alert staff on new mail" for one mailbox: the web's Email inbox settings switch, same people. */
    public function setNotify(Request $request, int $company, int $mailbox): JsonResponse
    {
        return $this->inCompany($request, $company, 'crm.view', function (Company $company, User $user) use ($request, $mailbox): JsonResponse {
            $data = $request->validate(['on' => ['required', 'boolean']]);
            $record = EmailMailbox::query()->find($mailbox);

            if (! $record || ! $this->mailboxAccess->canOpen($user, $record)) {
                return $this->notFound();
            }

            if (! ($user->canManageSettings() && $user->canAccessCompany((int) $company->getKey()))) {
                return $this->forbidden();
            }

            $record->forceFill(['settings' => [...((array) $record->settings), 'notify' => (bool) $data['on']]])->save();

            return response()->json(['ok' => true, 'notify' => (bool) $data['on'], 'message' => $data['on'] ? __('Alerts for new mail are on.') : __('Alerts for new mail are off.')]);
        });
    }

    /** @return array<string, array<int, string>> */
    protected function attachmentRules(): array
    {
        $maxKb = (int) (EmailAttachment::MAX_TOTAL_BYTES / 1024);

        return [
            'attachments' => ['nullable', 'array', 'max:10'],
            'attachments.*' => ['file', 'max:'.$maxKb],
        ];
    }

    /** @param  array<string, mixed>  $data */
    protected function bodyHtml(array $data): string
    {
        // The service cleans the HTML (the web's own sanitizer); plain text keeps its line breaks.
        return filled($data['body_html'] ?? null) ? (string) $data['body_html'] : nl2br(e(trim((string) $data['body'])));
    }

    protected function attach(EmailMessage $draft, Request $request): void
    {
        foreach ((array) $request->file('attachments', []) as $file) {
            if ($file instanceof UploadedFile && $file->isValid()) {
                $this->outbound->addAttachment($draft, (string) $file->getClientOriginalName(), (string) ($file->getClientMimeType() ?: 'application/octet-stream'), (string) $file->get());
            }
        }
    }

    protected function notFound(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
    }

    public function smsSummary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission('crm.view') && ! $user->hasPermission('marketing.view')) {
            return $this->forbidden();
        }

        $today = now()->toDateString();
        $sentToday = 0;
        $failedToday = 0;
        $logs = [];
        $broadcasts = [];

        foreach ($this->staffAccess->companiesFor($user) as $company) {
            $this->context->within($company, function () use ($company, $today, &$sentToday, &$failedToday, &$logs, &$broadcasts): void {
                $sentToday += SmsLog::query()->whereDate('created_at', $today)->where('status', SmsLog::STATUS_SENT)->count();
                $failedToday += SmsLog::query()->whereDate('created_at', $today)->where('status', SmsLog::STATUS_FAILED)->count();

                foreach (SmsLog::query()->latest('id')->limit(20)->get() as $row) {
                    $logs[] = [
                        'company_name' => (string) $company->name,
                        'id' => (int) $row->getKey(),
                        'phone' => (string) ($row->phone ?? ''),
                        'kind' => (string) ($row->kind ?? ''),
                        'status' => (string) ($row->status ?? ''),
                        'created_at' => $row->created_at?->toIso8601String(),
                    ];
                }

                foreach (Broadcast::query()->latest('id')->limit(10)->get() as $b) {
                    $broadcasts[] = [
                        'company_name' => (string) $company->name,
                        'id' => (int) $b->getKey(),
                        'name' => (string) ($b->name ?? $b->title ?? '#'.$b->getKey()),
                        'channel' => (string) ($b->channel ?? ''),
                        'status' => (string) ($b->status ?? ''),
                        'sent_count' => (int) ($b->sent_count ?? 0),
                    ];
                }
            });
        }

        return response()->json([
            'ok' => true,
            'sent_today' => $sentToday,
            'failed_today' => $failedToday,
            'logs' => array_slice($logs, 0, 30),
            'broadcasts' => array_slice($broadcasts, 0, 15),
        ]);
    }

    /** @param  callable(Company, User): JsonResponse  $read */
    protected function inCompany(Request $request, int $companyId, string $permission, callable $read): JsonResponse
    {
        /** @var User $user */
        $user = $request->attributes->get('mobile_app_user');

        if (! $user->hasPermission($permission)) {
            return $this->forbidden();
        }

        $company = $this->staffAccess->companiesFor($user)
            ->first(fn (Company $open): bool => (int) $open->getKey() === $companyId);

        if (! $company) {
            return response()->json(['ok' => false, 'error' => 'not_found', 'message' => __('Not found.')], 404);
        }

        return $this->context->within($company, fn (): JsonResponse => $read($company, $user));
    }

    protected function forbidden(): JsonResponse
    {
        return response()->json(['ok' => false, 'error' => 'no_permission', 'message' => __('You do not have permission to open this.')], 403);
    }
}
