<?php

namespace App\Http\Controllers;

use App\Models\SharedDocument;
use App\Scopes\CompanyScope;
use App\Services\CompanyStorageService;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

/** The public link of a shared document: no login, the PDF opens in the browser. */
class SharedDocumentController extends Controller
{
    public function __invoke(string $token, CompanyStorageService $storage): Response
    {
        // A visitor has no company chosen: the document's own company is used.
        $document = SharedDocument::query()->withoutGlobalScope(CompanyScope::class)
            ->where('token', $token)
            ->where('is_active', true)
            ->first();

        abort_unless($document?->company !== null, 404);

        $location = $storage->locatePrivate($document->file_path, $document->company);

        abort_unless($location !== null, 404);

        return Storage::disk($location['disk'])->response($location['path'], $document->downloadName(), [
            'Content-Type' => 'application/pdf',
            // A new file or a switched-off link takes effect at once.
            'Cache-Control' => 'private, no-store',
            // Only people who were sent the link: never in a search engine.
            'X-Robots-Tag' => 'noindex, nofollow, noarchive',
            // The site-wide "object-src 'none'" would stop the browser's own PDF viewer.
            'Content-Security-Policy' => "frame-ancestors 'self'",
        ]);
    }
}
