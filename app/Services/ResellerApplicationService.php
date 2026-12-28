<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\StorefrontCustomerToken;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use SensitiveParameter;

/**
 * Saves an application to become a reseller, from the reseller portal's form
 * and from the StorX panel. The caller has already proven the phone where that
 * is needed (CustomerAccountService::applicationVerification()): a phone that
 * already belongs to a customer reuses that record and gets a new password.
 */
class ResellerApplicationService
{
    public function __construct(protected CustomerAccountService $accounts) {}

    /**
     * @param  array{name: string, phone: string, business_name: string, note?: ?string, password?: string, password_hash?: string}  $data
     *                                                                                                                                      phone as Phone::normalize() gives it
     * @param  (callable(Customer): void)|null  $beforeSave  e.g. joining a team leader's team (ResellerReferralService), which must happen before the first save
     */
    public function submit(#[SensitiveParameter] array $data, ?callable $beforeSave = null): Customer
    {
        $customer = $this->accounts->findByPhone($data['phone']) ?? new Customer(['phone' => $data['phone']]);
        $existing = $customer->exists;
        $switchedOff = $existing && $customer->isReseller() && ! $customer->is_active;

        $customer->fill([
            'name' => $data['name'],
            'business_name' => $data['business_name'],
            'reseller_note' => $data['note'] ?? null,
            'reseller_status' => $customer->reseller_status === 'approved' ? 'approved' : 'pending',
            'customer_type' => $customer->customer_type ?: 'reseller',
            'customer_source' => $customer->customer_source ?: 'website',
            'opening_balance' => $customer->opening_balance ?? 0,
            // A reseller switched off stays off: applying again does not switch them back on.
            'is_active' => ! $switchedOff,
        ]);
        $customer->password = $data['password_hash'] ?? Hash::make($data['password']);

        if ($beforeSave) {
            $beforeSave($customer);
        }

        if ($existing) {
            // A new password signs the other devices out (see CustomerAccountService::resetPassword()).
            $customer->remember_token = Str::random(60);
        }

        $customer->save();

        if ($existing) {
            StorefrontCustomerToken::revokeAllFor($customer);
        }

        return $customer;
    }

    /**
     * A turned-down applicant asks again (ERP main, 2026-12-23: a rejected reseller signs in, sees the reason and applies
     * again). The application goes back to pending, like a new one; the reason is cleared by Customer::saving(). Used by
     * the portal's dashboard and the StorX panel. False when this person is not a rejected, switched-on applicant.
     */
    public function applyAgain(Customer $customer, string $businessName, ?string $note): bool
    {
        if ($customer->reseller_status !== 'rejected' || ! $customer->is_active) {
            return false;
        }

        $customer->update([
            'reseller_status' => 'pending',
            'business_name' => $businessName,
            'reseller_note' => $note,
        ]);

        return true;
    }
}
