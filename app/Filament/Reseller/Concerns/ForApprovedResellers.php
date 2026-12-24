<?php

namespace App\Filament\Reseller\Concerns;

use App\Models\Company;
use App\Models\Customer;
use App\Services\CompanyContext;
use Filament\Facades\Filament;

/**
 * Shared by every portal page that only an approved reseller may open
 * (everything except the Dashboard, which also shows the pending/rejected
 * status page). canAccess() is re-checked by Filament on every request, so
 * a reseller who is rejected or disabled loses these pages immediately.
 *
 * Phase 3 staff logins: the default here is OWNER ONLY, so money, settings,
 * coupon, expense and staff-management pages stay with the owner even
 * though staff can sign in. The few pages staff may use (orders, create /
 * edit order, customers, incomplete orders, fraud checker) override
 * canAccess() with canAccessAsStaff(). Either way reseller() returns the
 * acting reseller -- the owner -- so every query stays scoped to that one
 * reseller's own data.
 */
trait ForApprovedResellers
{
    public static function canAccess(array $parameters = []): bool
    {
        $reseller = Filament::auth()->user();

        return $reseller instanceof Customer && $reseller->isApprovedReseller();
    }

    /** Owner, or an active staff login of an approved reseller. */
    protected static function canAccessAsStaff(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof Customer && $user->actingReseller() !== null;
    }

    /** The reseller whose data this page works on (the owner, for staff). */
    public function reseller(): Customer
    {
        /** @var Customer $customer */
        $customer = Filament::auth()->user();

        return $customer->actingReseller() ?? $customer;
    }

    /** Signed in as staff rather than the owner. */
    public function isStaff(): bool
    {
        $user = Filament::auth()->user();

        return $user instanceof Customer && $user->isResellerStaff();
    }

    protected function company(): ?Company
    {
        return app(CompanyContext::class)->company();
    }

    protected function currency(): string
    {
        return $this->company()?->currency ?: 'BDT';
    }
}
