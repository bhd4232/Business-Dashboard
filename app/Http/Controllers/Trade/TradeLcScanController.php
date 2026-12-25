<?php

namespace App\Http\Controllers\Trade;

use App\Http\Controllers\Controller;
use App\Models\LcFile;
use App\Services\CompanyStorageService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Downloads one uploaded scan of an LC file (LcFileAttachment) in the Trade Portal (trade.lc). */
class TradeLcScanController extends Controller
{
    public function __invoke(Request $request, int $lcFile, int $attachment, CompanyStorageService $storage): Response
    {
        abort_unless($request->user()?->hasPermission('trade.lc'), 403);

        $file = LcFile::query()->with('purchase.company')->findOrFail($lcFile);
        $scan = $file->attachments()->whereKey($attachment)->firstOrFail();
        $company = $file->purchase?->company;
        $bytes = $company ? $storage->readPrivate($scan->path, $company) : null;
        abort_if($bytes === null, 404);

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $scan->filename) ?: 'lc-paper';

        return response($bytes, 200, [
            'Content-Type' => $scan->mime ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
