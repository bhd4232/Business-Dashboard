<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\EmailAttachment;
use App\Models\EmailMessage;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gives one file of an email to staff of the same company who may use CRM (owner request 2026-11-02).
 *
 * The file is sent with its real type, so the device opens it with its own viewer or apps (owner request 2026-12-05). PDF,
 * ordinary pictures and plain text are shown by the browser itself; everything else, and every request with ?download=1, is
 * a download. The type comes only from the lists below, by the file name's ending, never from what the sender declared:
 * a received HTML or SVG file must not run on our domain, so it stays an unnamed download.
 */
class EmailAttachmentDownloadController extends Controller
{
    /** Types a browser can show without running anything in them. */
    private const SHOWN = [
        'pdf' => 'application/pdf',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'gif' => 'image/gif',
        'webp' => 'image/webp',
        'txt' => 'text/plain; charset=UTF-8',
    ];

    /** Types named truthfully so an office app can take them. */
    private const SAVED = [
        'doc' => 'application/msword',
        'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
        'xls' => 'application/vnd.ms-excel',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'ppt' => 'application/vnd.ms-powerpoint',
        'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
        'odt' => 'application/vnd.oasis.opendocument.text',
        'ods' => 'application/vnd.oasis.opendocument.spreadsheet',
        'rtf' => 'application/rtf',
        'csv' => 'text/csv; charset=UTF-8',
        'zip' => 'application/zip',
    ];

    public function __invoke(Request $request, int $attachment, CompanyContext $context, CompanyStorageService $storage): StreamedResponse
    {
        $user = $request->user();
        $file = EmailAttachment::withoutGlobalScopes()->findOrFail($attachment);
        $company = $context->company();

        abort_unless(
            $user?->is_active
                && $company
                && (int) $file->company_id === (int) $company->getKey()
                && $user->canAccessCompany($company->getKey())
                && $user->hasPermission('crm.view'),
            404,
        );

        // A person limited to some mailboxes (owner request 2026-11-19) gets files of those mailboxes only: a link to a
        // file of another mailbox answers like a file that does not exist.
        $mailboxId = EmailMessage::withoutGlobalScopes()->whereKey($file->message_id)->value('mailbox_id');
        abort_unless($mailboxId !== null && $user->canOpenEmailMailbox((int) $mailboxId), 404);

        try {
            $location = $storage->locatePrivate($file->path, $company);
        } catch (InvalidArgumentException) {
            abort(404);
        }

        abort_if($location === null, 404);

        $ending = strtolower(pathinfo((string) $file->filename, PATHINFO_EXTENSION));
        // An Android WebView (the ZamZam apps) shows no PDF and would leave the inbox for a picture: it always saves.
        $shown = isset(self::SHOWN[$ending])
            && ! $request->boolean('download')
            && ! str_contains((string) $request->userAgent(), '; wv)');

        return Storage::disk($location['disk'])->response($location['path'], $file->filename, [
            'Content-Type' => self::SHOWN[$ending] ?? self::SAVED[$ending] ?? 'application/octet-stream',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ], $shown ? 'inline' : 'attachment');
    }
}
