<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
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
