<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Purchase;
use App\Services\CompanyStorageService;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Downloads one paper of an import's journey (PurchaseAttachment). */
class PurchasePaperController extends Controller
{
    public function __invoke(Request $request, Purchase $purchase, int $attachment, CompanyStorageService $storage): Response
    {
        $user = $request->user();
        // Purchase viewers, and Trade Portal LC staff for a purchase that has an LC file (its LC page lists these papers).
        abort_unless(
            $user?->canPerformModelAbility('view', Purchase::class)
                || ($user?->hasPermission('trade.lc') && $purchase->lcFile()->exists()),
            403,
        );

        $paper = $purchase->attachments()->whereKey($attachment)->firstOrFail();
        $bytes = $purchase->company ? $storage->readPrivate($paper->path, $purchase->company) : null;
        abort_if($bytes === null, 404);

        $safeName = preg_replace('/[^A-Za-z0-9._-]/', '-', (string) $paper->filename) ?: 'paper';

        return response($bytes, 200, [
            'Content-Type' => $paper->mime ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="'.$safeName.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
