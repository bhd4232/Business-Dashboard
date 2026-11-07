<?php

namespace App\Http\Controllers\Admin;

use App\Filament\Resources\Resellers\ResellerResource;
use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\CompanyContext;
use App\Services\ResellerStaffEntryService;
use Filament\Notifications\Notification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** "Open portal as reseller" on the Resellers pages: checks the staff member, then sends the new tab to the portal with a one-time token. */
class ResellerPortalOpenController extends Controller
{
    public function __invoke(Request $request, int $reseller, CompanyContext $context, ResellerStaffEntryService $entries): RedirectResponse
    {
        $record = Customer::withoutGlobalScopes()->findOrFail($reseller);
        $user = $request->user();
        $company = $context->company();

        if (! $company && $context->isAllCompanies() && $user?->isSuperAdmin()) {
            $company = $record->company()->first();
        }

        // The reseller must belong to the company the staff member is working in.
        abort_unless(
            $user?->is_active && $company && (int) $record->company_id === (int) $company->getKey() && $user->canAccessCompany((int) $company->getKey()),
            404,
        );
        abort_unless($entries->mayOpen($user, $record), 403);

        $url = $entries->issue($record, $user);

        if ($url === null) {
            Notification::make()->danger()->title(__('This company has no reseller portal address yet, so there is no page to open.'))->send();

            return redirect()->to(ResellerResource::getUrl('view', ['record' => $record]));
        }

        // The token is in the address: keep the redirect out of caches.
        return redirect()->away($url)->withHeaders(['Cache-Control' => 'private, no-store']);
    }
}
