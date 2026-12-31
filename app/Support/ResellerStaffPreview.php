<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Http\Request;

/**
 * "Open the portal as this reseller" for staff (owner request 2026-11-07): so staff can set a reseller's store up
 * for them. The state lives only in the portal browser's own session (set by the one-time staff-entry link), never on
 * the reseller, so the reseller's own sign-ins are untouched. Unlike the investor preview this one can change
 * things (that is its purpose); everything staff record in the audit log is attributed to the staff member.
 *
 * On StorX (2026-12-31) there is no session: the panel's login token carries the staff member
 * (storefront_customer_tokens.staff_user_id) and AuthenticateResellerPortal puts it on the request (REQUEST_KEY).
 */
final class ResellerStaffPreview
{
    public const SESSION_KEY = 'reseller_portal_staff_preview';

    public const REQUEST_KEY = 'reseller_staff_preview';

    /** @return array{reseller_id: int, staff_user_id: int, staff_name: string}|null */
    public static function current(): ?array
    {
        if ($fromApi = self::fromApi()) {
            return $fromApi;
        }

        if (! app()->bound('session.store')) {
            return null;
        }

        $value = app('session.store')->get(self::SESSION_KEY);

        return is_array($value) && isset($value['reseller_id'], $value['staff_user_id'])
            ? ['reseller_id' => (int) $value['reseller_id'], 'staff_user_id' => (int) $value['staff_user_id'], 'staff_name' => (string) ($value['staff_name'] ?? '')]
            : null;
    }

    /**
     * A StorX panel request made with a login that a staff member's link opened, or null.
     *
     * @return array{reseller_id: int, staff_user_id: int, staff_name: string}|null
     */
    public static function fromApi(): ?array
    {
        $value = app()->bound('request') ? request()->attributes->get(self::REQUEST_KEY) : null;

        return is_array($value) && isset($value['reseller_id'], $value['staff_user_id']) ? $value : null;
    }

    public static function isFor(?Customer $reseller): bool
    {
        $preview = self::current();

        return $reseller !== null && $reseller->getKey() !== null && $preview !== null && $preview['reseller_id'] === (int) $reseller->getKey();
    }

    public static function start(Request $request, Customer $reseller, int $staffUserId, string $staffName): void
    {
        $request->session()->put(self::SESSION_KEY, [
            'reseller_id' => (int) $reseller->getKey(),
            'staff_user_id' => $staffUserId,
            'staff_name' => $staffName,
        ]);
    }
}
