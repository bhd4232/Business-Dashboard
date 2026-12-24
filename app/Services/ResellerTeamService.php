<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\ResellerStaff;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Adds a staff login for a reseller: used by the portal's My team page and the StorX panel. */
class ResellerTeamService
{
    public function __construct(protected CustomerAccountService $accounts) {}

    /**
     * @param  array{name: string, phone: string, email?: string|null, password: string}  $data
     *
     * @throws ValidationException when the phone or e-mail already belongs to someone
     */
    public function add(Customer $owner, array $data): ResellerStaff
    {
        $phone = trim($data['phone']);
        $email = filled($data['email'] ?? null) ? trim((string) $data['email']) : null;

        // Login matches by phone OR email, so both must be unique in this company or the login is ambiguous.
        $taken = $this->accounts->findByPhone($phone) !== null
            || ($email !== null && Customer::query()->where('company_id', $owner->company_id)->where('email', $email)->exists());

        if ($taken) {
            throw ValidationException::withMessages(['phone' => __('This phone or email already has an account.')]);
        }

        return DB::transaction(function () use ($owner, $data, $phone, $email): ResellerStaff {
            $staff = new Customer([
                'name' => trim($data['name']),
                'phone' => $phone,
                'email' => $email,
                'reseller_status' => 'none',
                'is_active' => true,
            ]);
            $staff->company_id = $owner->company_id;
            $staff->forceFill(['password' => Hash::make($data['password'])])->save();

            return ResellerStaff::query()->create([
                'company_id' => $owner->company_id,
                'reseller_customer_id' => $owner->getKey(),
                'customer_id' => $staff->getKey(),
                'is_active' => true,
            ]);
        });
    }
}
