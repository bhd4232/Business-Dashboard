<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use App\Services\CompanyContext;
use App\Services\ResellerStaffEntryService;
use App\Support\ResellerStaffPreview;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Portal end of "Open portal as reseller": trades the one-time token for a signed-in session and lands on the dashboard. A bad token goes to the sign-in page, never into an account. */
class ResellerStaffEntryController extends Controller
{
    public function __invoke(Request $request, string $token, CompanyContext $context, ResellerStaffEntryService $entries): RedirectResponse
    {
        $panel = Filament::getPanel('reseller');
        $company = $context->company();
        $entry = $company ? $entries->redeem($token, $company) : null;

        if ($entry === null) {
            return redirect()->to($panel->getLoginUrl())->with('status', __('This staff link has expired. Open the portal again from the dashboard.'));
        }

        // Marked before signing in, so the sign-in is not counted as the reseller's own (ResellerReturningVisitor).
        ResellerStaffPreview::start($request, $entry['reseller'], $entry['staff_user_id'], $entry['staff_name']);
        Auth::shouldUse($panel->getAuthGuard());
        $panel->auth()->login($entry['reseller']);
        $request->session()->regenerate();

        app(AuditLogService::class)->record('reseller.portal_staff_entered', $entry['reseller'], null, ['staff_user_id' => $entry['staff_user_id']]);

        return redirect()->to($panel->getUrl())->withHeaders(['Cache-Control' => 'private, no-store']);
    }
}
