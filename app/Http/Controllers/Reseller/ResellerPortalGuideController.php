<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\CompanyContext;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;

/**
 * The video guide inside the reseller portal (owner request 2026-11-09): the
 * welcome pop-up with the one-minute overview shows once to a new reseller,
 * and this remembers that they answered it, on the account so it holds on every
 * device. The per-page Guide buttons need no state.
 */
class ResellerPortalGuideController extends Controller
{
    public static function routes(): void
    {
        Route::post('guide-seen', [self::class, 'seen'])->name('guide-seen');
        Route::get('guide-scenes', [self::class, 'scenes'])->name('guide-scenes');
    }

    /**
     * The screens the video plays on: copies of the real portal pages (same markup, same stylesheets, shown in a
     * phone-width frame) with example data. Fetched by the player the first time it opens, so the pages themselves
     * stay light. Approved resellers only, like the guide itself.
     */
    public function scenes(Request $request): Response
    {
        $reseller = $request->user('customer');

        abort_unless($reseller instanceof Customer && $reseller->isApprovedReseller(), 403);

        return response(view('filament.reseller.guide.scenes', [
            'currency' => app(CompanyContext::class)->company()?->currency ?: 'BDT',
        ])->render());
    }

    public function seen(Request $request): JsonResponse
    {
        $reseller = $request->user('customer');

        abort_unless($reseller instanceof Customer, 403);

        if ($reseller->reseller_guide_seen_at === null) {
            $reseller->forceFill(['reseller_guide_seen_at' => now()])->saveQuietly();
        }

        return response()->json(['ok' => true]);
    }
}
