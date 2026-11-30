<?php

namespace App\Support\StorefrontApi;

use App\Models\LeadAttachment;
use Illuminate\Http\UploadedFile;

/**
 * The one file a buyer may send with a quotation request.
 *
 * What the website's own form accepted: PDF, Excel (xlsx / xls), CSV and JPEG / PNG / WebP pictures, up to
 * 10 MB. The extension must be on the list AND the first bytes must match the type, so a program or a web
 * page renamed to ".pdf" is refused. The stored name is random and the file is only ever offered to staff
 * as a download, never shown in a page.
 */
final class QuoteDocument
{
    /** @var array<string, string> extension => the type the file is recorded as */
    public const TYPES = [
        'pdf' => 'application/pdf',
        'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
        'xls' => 'application/vnd.ms-excel',
        'csv' => 'text/csv',
        'jpg' => 'image/jpeg',
        'jpeg' => 'image/jpeg',
        'png' => 'image/png',
        'webp' => 'image/webp',
    ];

    /** Why a file is refused, or null when it is fine. */
    public static function problem(UploadedFile $file): ?string
    {
        if (! $file->isValid()) {
            return 'upload_failed';
        }

        if ($file->getSize() > LeadAttachment::MAX_BYTES) {
            return 'too_large';
        }

        $extension = self::extension($file);

        if (! array_key_exists($extension, self::TYPES)) {
            return 'type_not_allowed';
        }

        $head = (string) file_get_contents($file->getRealPath(), false, null, 0, 16);

        return self::signatureMatches($extension, $head) ? null : 'not_a_valid_file';
    }

    public static function extension(UploadedFile $file): string
    {
        return strtolower(pathinfo((string) $file->getClientOriginalName(), PATHINFO_EXTENSION));
    }

    public static function mime(UploadedFile $file): string
    {
        return self::TYPES[self::extension($file)] ?? 'application/octet-stream';
    }

    /** The visitor's file name without folders or odd characters, short enough for the column. */
    public static function cleanName(UploadedFile $file): string
    {
        $name = basename(str_replace('\\', '/', (string) $file->getClientOriginalName()));
        $name = preg_replace('/[^\p{L}\p{N}._ ()\-]+/u', '_', $name) ?? '';
        $name = trim($name, ' ._');

        if ($name === '') {
            $name = 'attachment.'.self::extension($file);
        }

        return mb_substr($name, -150);
    }

    protected static function signatureMatches(string $extension, string $head): bool
    {
        return match ($extension) {
            'pdf' => str_contains(substr($head, 0, 8), '%PDF-'),
            'jpg', 'jpeg' => str_starts_with($head, "\xFF\xD8\xFF"),
            'png' => str_starts_with($head, "\x89PNG\r\n\x1A\n"),
            'webp' => str_starts_with($head, 'RIFF') && substr($head, 8, 4) === 'WEBP',
            'xlsx' => str_starts_with($head, "PK\x03\x04"),
            'xls' => str_starts_with($head, "\xD0\xCF\x11\xE0"),
            // Plain text has no signature: it must be text, so no control bytes and not a binary file.
            'csv' => $head !== '' && ! preg_match('/[\x00-\x08\x0B\x0E-\x1F]/', $head),
            default => false,
        };
    }
}
