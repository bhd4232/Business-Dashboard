<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\ResellerStaff;
use App\Support\StorefrontApi\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Adds a staff login for a reseller: used by the portal's My team page and the StorX panel. (Not the team leader program: that is ResellerTeamService.) */
class ResellerStaffService
{
    public function __construct(protected CustomerAccountService $accounts) {}

    /**
     * @param  array{name: string, phone: string, email?: string|null, password: string}  $data
     *
     * @throws ValidationException when the phone or e-mail already belongs to someone
     */
    public function add(Customer $owner, array $data): ResellerStaff
    {
        // One spelling of a number, as everywhere else: +8801…, 01… and 01…-… are the same person.
        $phone = Phone::normalize((string) $data['phone']);
        $email = filled($data['email'] ?? null) ? trim((string) $data['email']) : null;

        // Login matches by phone OR email, so both must be unique in this company or the login is ambiguous.
        $taken = $this->accounts->findByPhone($phone) !== null
            || ($email !== null && Customer::query()->where('company_id', $owner->company_id)->whereRaw('LOWER(email) = ?', [mb_strtolower($email)])->exists());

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
            $staff->forceFill(['password' => Hash::make((string) $data['password'])])->save();

            return ResellerStaff::query()->create([
                'company_id' => $owner->company_id,
                'reseller_customer_id' => $owner->getKey(),
                'customer_id' => $staff->getKey(),
                'is_active' => true,
            ]);
        });
    }

    /**
     * A new password for a staff login, which signs that person out everywhere. False when the person has since become a
     * reseller: they own their account now, and their former employer cannot set its password.
     */
    public function setPassword(ResellerStaff $member, string $password): bool
    {
        $staff = $member->staff;

        if (! $staff instanceof Customer || $staff->isReseller()) {
            return false;
        }

        $this->accounts->setPasswordByStaff($staff, $password);

        return true;
    }
}
