<?php

namespace App\Services;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\Customer;
use App\Models\Order;
use App\Models\StorefrontCustomerToken;
use App\Support\LocalTime;
use App\Support\ResellerStorePages;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * The buyers of resellers' StorX stores (owner 2027-01-01). While the company's switch is on
 * (companies.storx_checkout_verification_enabled):
 *  - a buyer proves the phone number with an SMS code before ordering;
 *  - once a number has ordered from a reseller's store, no store takes another order from it that day (a reseller can
 *    still place one from their panel);
 *  - a buyer stays with the store they first bought from, for HOME_DAYS days;
 *  - buyers have accounts, and a login works only on the store it was made on.
 */
class StorxBuyerService
{
    public const HOME_DAYS = 180;

    /** How long a proved number may be used to place the order or set the password. */
    public const VERIFIED_MINUTES = 30;

    public const CODES_PER_NUMBER_A_DAY = 6;

    public const CODE_REQUESTS_PER_VISITOR_AN_HOUR = 10;

    public const ORDERS_PER_PAGE = 20;

    public function __construct(
        protected CustomerAccountService $accounts,
        protected StorefrontCheckoutPolicyService $policies,
        protected StorefrontNotificationService $notifications,
    ) {}

    public function required(Company $company): bool
    {
        return (bool) $company->storx_checkout_verification_enabled;
    }

    public function accountsOn(Company $company): bool
    {
        return $this->required($company) && (bool) $company->storefrontSetting?->customer_accounts_enabled;
    }

    /** 01XXXXXXXXX, or null when it is not a Bangladeshi mobile number. */
    public function phone(string $typed): ?string
    {
        return $this->policies->normalizeLocalPhone($typed);
    }

    /** Counts one request of a visitor for a code (or a question about a number); false when there were too many. */
    public function visitorMayAsk(Company $company, string $ip): bool
    {
        $key = $this->key($company, 'visitor', $ip);

        if (RateLimiter::tooManyAttempts($key, self::CODE_REQUESTS_PER_VISITOR_AN_HOUR)) {
            return false;
        }

        RateLimiter::hit($key, 3600);

        return true;
    }

    /**
     * Texts a 6-digit code under the store's own name. One SMS a minute per number (the code already sent keeps
     * working) and CODES_PER_NUMBER_A_DAY a day.
     *
     * @return string "sent", "unavailable" (no SMS gateway), "failed" or "too_many"
     */
    public function sendCode(Company $company, Customer $reseller, string $phone): string
    {
        $setting = $company->storefrontSetting;

        if (! $setting || ! $this->notifications->smsConfigured($setting)
            || $this->notifications->storeSender($this->notifications->workingGateway($setting)) === null) {
            return 'unavailable';
        }

        $minute = $this->key($company, 'minute', $phone);
        $day = $this->key($company, 'day', $phone);

        if (RateLimiter::tooManyAttempts($minute, 1)) {
            return 'sent';
        }

        if (RateLimiter::tooManyAttempts($day, self::CODES_PER_NUMBER_A_DAY)) {
            return 'too_many';
        }

        if (! $this->accounts->sendRegistrationCode($company, $setting, $phone, ResellerStorePages::details($reseller)['store'])) {
            return 'failed';
        }

        RateLimiter::hit($minute, 60);
        RateLimiter::hit($day, 86400);

        return 'sent';
    }

    /** The code is right: a pass for this number on this store, for VERIFIED_MINUTES. Null when it is wrong. */
    public function verify(Company $company, Customer $reseller, string $phone, string $code): ?string
    {
        if (! $this->accounts->verifyRegistrationCode($company, $phone, $code)) {
            return null;
        }

        $pass = Str::random(48);
        Cache::put($this->passKey($pass), $this->passValue($company, $reseller, $phone), now()->addMinutes(self::VERIFIED_MINUTES));

        return $pass;
    }

    public function proved(?string $pass, Company $company, Customer $reseller, string $phone): bool
    {
        return filled($pass) && Cache::get($this->passKey((string) $pass)) === $this->passValue($company, $reseller, $phone);
    }

    public function used(string $pass): void
    {
        Cache::forget($this->passKey($pass));
    }

    /** Runs the check and the placing of one order as one step, so two taps or two stores cannot both get through. */
    public function holdNumber(Company $company, string $phone, Closure $work): mixed
    {
        return Cache::lock($this->key($company, 'order', $phone), 60)->block(20, $work);
    }

    /** Whether a reseller's store already took an order from this number today (cancelled ones count too). */
    public function orderedToday(Company $company, string $phone): bool
    {
        $today = LocalTime::today();

        return $this->storeOrders($company, $phone)->whereIn('order_date', [$today, $today.' 00:00:00'])->exists();
    }

    /**
     * The store this number stays with: where it first bought in the last HOME_DAYS days, if that store is still open.
     * Cancelled orders do not tie anybody to a store. An order a reseller placed for the number from their panel ties
     * it from the moment it is confirmed (owner 2027-01-01), so typing a number alone claims nobody.
     */
    public function homeStore(Company $company, string $phone): ?Customer
    {
        $resellers = $this->resellerOrders($company, $phone)
            ->where(fn (Builder $bought): Builder => $bought
                ->where(fn (Builder $store): Builder => $store
                    ->where('source', Order::SOURCE_STOREFRONT)
                    ->where('status', '!=', Order::STATUS_CANCELLED))
                ->orWhere(fn (Builder $panel): Builder => $panel
                    ->where('source', Order::SOURCE_RESELLER_PORTAL)
                    ->whereNotIn('status', [Order::STATUS_DRAFT, Order::STATUS_CANCELLED])))
            ->where('created_at', '>=', now()->subDays(self::HOME_DAYS))
            ->orderBy('id')
            ->pluck('reseller_customer_id')
            ->unique();

        foreach ($resellers as $id) {
            $reseller = Customer::query()
                ->where('company_id', $company->getKey())
                ->whereKey($id)
                ->whereNotNull('storx_label')
                ->where('reseller_status', 'approved')
                ->where('is_active', true)
                ->first();

            if ($reseller) {
                return $reseller;
            }
        }

        return null;
    }

    public function hasAccount(string $phone): bool
    {
        return $this->accounts->findRegisteredByPhone($phone) !== null;
    }

    /** An account that has bought from this very store: all a store may say about a number. */
    public function registeredHere(Company $company, Customer $reseller, string $phone): bool
    {
        return (bool) $this->accounts->findRegisteredByPhone($phone)?->is_active
            && $this->ordersAt($company, $reseller, $phone)->exists();
    }

    /**
     * A new account for the number, or a new password on the one it has. The number must just have been proved.
     * Null when the company switched this customer off.
     */
    public function setPassword(string $phone, string $name, string $password, ?string $address = null): ?Customer
    {
        if ($registered = $this->accounts->findRegisteredByPhone($phone)) {
            if (! $registered->is_active) {
                return null;
            }

            $this->accounts->updatePassword($registered, $password);

            return $registered;
        }

        $byPhone = fn (Builder $query): Builder => $query->whereIn('phone', $this->policies->phoneVariants($phone));
        $wasInTrash = (bool) Customer::matchIncludingTrash($byPhone)?->trashed();
        $existing = Customer::matchOrRestore($byPhone);

        // Staff took this reseller's portal away; signing up on a store does not give it back.
        if ($existing && $wasInTrash && $existing->isReseller()) {
            $existing->forceFill(['is_active' => false])->save();
        }

        if ($existing && ! $existing->is_active) {
            return null;
        }

        return $this->accounts->register(['name' => $name, 'phone' => $phone, 'password' => $password, 'address' => $address]);
    }

    /**
     * A login that works on this store only.
     *
     * @return array{token: string, expires_at: ?string, name: ?string, phone: ?string}
     */
    public function signIn(Customer $customer, Customer $reseller, bool $remember = false, ?string $userAgent = null): array
    {
        [$row, $token] = StorefrontCustomerToken::issue($customer, $remember, $userAgent, (int) $reseller->getKey());

        return ['token' => $token, 'expires_at' => $row->expires_at?->toIso8601String(), 'name' => $customer->name, 'phone' => $customer->phone];
    }

    /**
     * The orders this number placed on this reseller's store. Orders a reseller placed from their panel are left out:
     * their totals can be what the reseller pays the company, which a buyer must never see.
     *
     * @return Builder<Order>
     */
    public function ordersAt(Company $company, Customer $reseller, string $phone): Builder
    {
        return $this->storeOrders($company, $phone)->where('reseller_customer_id', $reseller->getKey());
    }

    /**
     * An order this reseller placed for the number from their panel that is still on its way: not delivered, cancelled
     * or returned. While it is, the store takes no new order from the number and shows this one (owner 2027-01-01).
     */
    public function openPanelOrder(Company $company, Customer $reseller, string $phone): ?Order
    {
        return $this->resellerOrders($company, $phone)
            ->where('source', Order::SOURCE_RESELLER_PORTAL)
            ->where('reseller_customer_id', $reseller->getKey())
            ->whereNotIn('status', [Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED])
            ->where(fn (Builder $open): Builder => $open
                // A parcel on the road is still open, whatever the order status says.
                ->whereIn('delivery_status', Order::SHIPPING_DELIVERY_STATUSES)
                ->orWhere(fn (Builder $waiting): Builder => $waiting
                    ->where('status', '!=', Order::STATUS_COMPLETED)
                    ->where(fn (Builder $parcel): Builder => $parcel
                        ->whereNull('delivery_status')
                        ->orWhereNotIn('delivery_status', [CourierBooking::STATUS_DELIVERED, CourierBooking::STATUS_RETURNED]))))
            ->latest('id')
            ->first();
    }

    /** @return Builder<Order> every order this number placed on any reseller's store */
    protected function storeOrders(Company $company, string $phone): Builder
    {
        return $this->resellerOrders($company, $phone)->where('source', Order::SOURCE_STOREFRONT);
    }

    /** @return Builder<Order> every reseller's order for this number, on a store or from a panel */
    protected function resellerOrders(Company $company, string $phone): Builder
    {
        $phones = $this->policies->phoneVariants($phone);

        return Order::query()
            ->where('company_id', $company->getKey())
            ->whereNotNull('reseller_customer_id')
            ->whereHas('customer', fn (Builder $customer): Builder => $customer->whereIn('phone', $phones));
    }

    /** @return array{company: int, reseller: int, phone: string} */
    protected function passValue(Company $company, Customer $reseller, string $phone): array
    {
        return ['company' => (int) $company->getKey(), 'reseller' => (int) $reseller->getKey(), 'phone' => $phone];
    }

    protected function passKey(string $pass): string
    {
        return 'storx-buyer:pass:'.hash('sha256', $pass);
    }

    protected function key(Company $company, string $what, string $value): string
    {
        return 'storx-buyer:'.$what.':'.$company->getKey().':'.sha1($value);
    }
}
