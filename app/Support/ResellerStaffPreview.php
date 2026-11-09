<?php

namespace App\Support;

use App\Models\Customer;
use Illuminate\Http\Request;

/**
 * "Open the portal as this reseller" for staff (owner request 2026-11-07): so staff can set a reseller's store up
 * for them. The state lives only in the portal browser's own session (set by the one-time staff-entry link), never on
 * the reseller, so the reseller's own sign-ins are untouched. Unlike the investor preview this one can change
 * things (that is its purpose); everything staff record in the audit log is attributed to the staff member.
 */
final class ResellerStaffPreview
{
    public const SESSION_KEY = 'reseller_portal_staff_preview';

    /** @return array{reseller_id: int, staff_user_id: int, staff_name: string}|null */
    public static function current(): ?array
    {
        if (! app()->bound('session.store')) {
            return null;
        }

        $value = app('session.store')->get(self::SESSION_KEY);

        return is_array($value) && isset($value['reseller_id'], $value['staff_user_id'])
            ? ['reseller_id' => (int) $value['reseller_id'], 'staff_user_id' => (int) $value['staff_user_id'], 'staff_name' => (string) ($value['staff_name'] ?? '')]
            : null;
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
