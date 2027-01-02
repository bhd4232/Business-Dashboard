<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SharedDocument;
use App\Scopes\CompanyScope;
use App\Services\CompanyContext;
use App\Services\CompanyStorageService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A shared document's file for signed-in staff (the Print button), also while
 * its public link is switched off.
 */
class SharedDocumentFileController extends Controller
{
    public function __invoke(Request $request, int $document, CompanyContext $context, CompanyStorageService $storage): StreamedResponse
    {
        $user = $request->user();
        $record = SharedDocument::query()->withoutGlobalScope(CompanyScope::class)->findOrFail($document);
        $company = $context->company();

        if (! $company && $context->isAllCompanies() && $user?->isSuperAdmin()) {
            $company = $record->company;
        }

        abort_unless(
            $user?->is_active
            && $company
            && (int) $record->company_id === (int) $company->getKey()
            && $user->canAccessCompany((int) $company->getKey()),
            404,
        );
        abort_unless($user->can('view', $record), 403);

        $location = $storage->locatePrivate($record->file_path, $company);

        abort_if($location === null, 404);

        return Storage::disk($location['disk'])->response($location['path'], $record->downloadName(), [
            'Content-Type' => 'application/pdf',
            'Cache-Control' => 'private, no-store',
            // Printed from a frame on the same page; "object-src 'none'" would stop the PDF viewer.
            'Content-Security-Policy' => "frame-ancestors 'self'",
        ]);
    }
}
