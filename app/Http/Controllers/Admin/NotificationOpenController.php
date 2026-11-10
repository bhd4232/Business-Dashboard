<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Company;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Throwable;

/**
 * Push notifications are addressed to a user/device, not to the company the
 * app is currently showing. Tapping a company-B order alert while the app
 * is switched to company A used to open /admin/sales/orders/... under
 * company A's scope and 404. This endpoint switches the session (and the
 * remembered selection) to the notification's company first, then redirects
 * to the record.
 *
 * The payload is encrypted, so the company/path cannot be forged and the
 * company switch is not a CSRF-able GET.
 */
class NotificationOpenController extends Controller
{
    public function __invoke(Request $request): RedirectResponse
    {
        $user = $request->user();

        abort_unless($user, 401);

        try {
            $payload = json_decode(
                Crypt::decryptString((string) $request->query('token')),
                true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (Throwable) {
            abort(403);
        }

        abort_unless(is_array($payload), 403);
        abort_unless((int) ($payload['expires_at'] ?? 0) >= now()->timestamp, 403);

        $to = (string) ($payload['to'] ?? '');
        $parts = parse_url($to);

        abort_unless(
            is_array($parts)
                && ! isset($parts['host'])
                && str_starts_with((string) ($parts['path'] ?? ''), '/admin'),
            403,
        );

        $companyId = $payload['company'] ?? null;

        if (is_numeric($companyId)) {
            $company = Company::query()->whereKey((int) $companyId)->firstOrFail();

            abort_unless($user->canAccessCompany((int) $company->getKey()), 403);

            $request->session()->put([
                'current_company_id' => (int) $company->getKey(),
                'current_company_selection_explicit' => true,
            ]);

            $user->rememberCompanySelection((int) $company->getKey());
        }

        return redirect()->to($to);
    }
}
