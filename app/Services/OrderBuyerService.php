<?php

namespace App\Services;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Builder;

/**
 * Whose order it is, when all that is known is what somebody typed into an order form (the checkout, a
 * reseller's order, the website's API, WooCommerce).
 *
 * Typing a phone number proves nothing about who is typing. A record without a sign-in is only an address
 * book entry, so it takes the details typed now. A record somebody signs in with (a registered customer, a
 * reseller) is never changed by an order form: its e-mail is where the sign-in code goes, so whoever could
 * change it could sign in as that person. The order still goes to that record, and the name and address
 * typed stay on the order itself (Order::deliveryAddress()).
 */
class OrderBuyerService
{
    public function __construct(
        protected StorefrontCheckoutPolicyService $policies,
        protected CustomerAccountService $accounts,
    ) {}

    /**
     * @param  array{name: string, phone: string, address?: ?string, email?: ?string}  $typed
     * @param  string  $source  the customer source of a new record
     * @param  bool  $restamp  an existing record takes $source too (the storefront's own rule)
     * @param  int|null  $signedInId  the customer who is signed in while ordering, if any
     * @param  string|null  $unnamed  the name of a new record when none was typed
     * @return array{0: Customer, 1: array{customer_name: ?string, delivery_address: ?string}} the buyer, and what to write on the order
     */
    public function resolve(array $typed, string $source = 'website', bool $restamp = true, ?int $signedInId = null, ?string $unnamed = null): array
    {
        $name = trim((string) $typed['name']);
        $phone = trim((string) $typed['phone']);
        $address = trim((string) ($typed['address'] ?? ''));
        $email = trim((string) ($typed['email'] ?? ''));
        $byPhone = fn (Builder $query): Builder => $query->whereIn('phone', $this->policies->phoneVariants($phone));

        $wasInTrash = $phone !== '' && Customer::matchIncludingTrash($byPhone)?->trashed();
        $customer = ($phone !== '' ? Customer::matchOrRestore($byPhone) : null) ?? new Customer(['phone' => $phone !== '' ? $phone : null]);

        if ($customer->exists && $customer->hasSignIn()) {
            // Staff took this reseller's portal away; an order typed with their number does not give it back.
            if ($wasInTrash && $customer->isReseller()) {
                $customer->forceFill(['is_active' => false])->save();
            }

            if ($signedInId === null || $signedInId !== (int) $customer->getKey()) {
                return [$customer, [
                    'customer_name' => $name !== '' ? $name : $customer->name,
                    'delivery_address' => $address !== '' ? $address : null,
                ]];
            }

            // Their own order, placed signed in: the name and address they typed are kept for next time.
            $customer->fill([
                'name' => $name !== '' ? $name : $customer->name,
                'address' => $address !== '' ? $address : $customer->address,
            ]);

            if (blank($customer->email) && $email !== '' && $this->accounts->emailAvailable($email, (int) $customer->getKey())) {
                $customer->email = $email;
            }

            $customer->save();

            return [$customer, ['customer_name' => $customer->name, 'delivery_address' => null]];
        }

        $customer->fill([
            'name' => $name !== '' ? $name : ($customer->name ?: $unnamed),
            'email' => $email !== '' ? $email : $customer->email,
            'address' => $address !== '' ? $address : $customer->address,
            'customer_type' => $customer->customer_type ?: 'regular',
            'customer_source' => $restamp ? $source : ($customer->customer_source ?: $source),
            'opening_balance' => $customer->opening_balance ?? 0,
            'is_active' => true,
        ]);
        $customer->save();

        return [$customer, ['customer_name' => $customer->name, 'delivery_address' => null]];
    }
}
