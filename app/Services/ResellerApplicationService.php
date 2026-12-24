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
     */
    public function submit(#[SensitiveParameter] array $data): Customer
    {
        $customer = $this->accounts->findByPhone($data['phone']) ?? new Customer(['phone' => $data['phone']]);
        $existing = $customer->exists;

        $customer->fill([
            'name' => $data['name'],
            'business_name' => $data['business_name'],
            'reseller_note' => $data['note'] ?? null,
            'reseller_status' => $customer->reseller_status === 'approved' ? 'approved' : 'pending',
            'customer_type' => $customer->customer_type ?: 'reseller',
            'customer_source' => $customer->customer_source ?: 'website',
            'opening_balance' => $customer->opening_balance ?? 0,
            'is_active' => true,
        ]);
        $customer->password = $data['password_hash'] ?? Hash::make($data['password']);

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
}
