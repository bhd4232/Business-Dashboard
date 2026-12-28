<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\ResellerPayoutAccount;
use App\Models\ResellerPayoutRequest;
use App\Models\ResellerTeamApplication;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * What staff should look at before they approve a team member or a leader: another reseller of the company with the
 * same withdrawal account, the same address, or an application from the same internet address. Only a sign to check
 * (a family or a shared office looks the same); nothing is refused because of it.
 */
class ResellerTeamReviewService
{
    public const SIGN_ACCOUNT = 'account';

    public const SIGN_ADDRESS = 'address';

    public const SIGN_INTERNET = 'internet';

    /**
     * @return array<string, list<string>> sign => the names of the other resellers
     */
    public function signs(Customer $reseller): array
    {
        return array_filter([
            self::SIGN_ACCOUNT => $this->names($reseller, $this->sameAccount($reseller)),
            self::SIGN_ADDRESS => $this->names($reseller, $this->sameAddress($reseller)),
            self::SIGN_INTERNET => $this->names($reseller, $this->sameInternetAddress($reseller)),
        ]);
    }

    /**
     * The signs in words: what is the same => with whom.
     *
     * @return array<string, string>
     */
    public function described(Customer $reseller): array
    {
        return collect($this->signs($reseller))
            ->mapWithKeys(fn (array $names, string $sign): array => [match ($sign) {
                self::SIGN_ACCOUNT => __('Same withdrawal account'),
                self::SIGN_ADDRESS => __('Same address'),
                default => __('Applied from the same internet address'),
            } => implode(', ', $names)])
            ->all();
    }

    /** @return Collection<int, int> */
    protected function sameAccount(Customer $reseller): Collection
    {
        // Accounts saved for later and accounts typed on a withdrawal.
        $accounts = collect([ResellerPayoutAccount::class, ResellerPayoutRequest::class])
            ->flatMap(fn (string $model) => $model::query()
                ->where('company_id', $reseller->company_id)
                ->toBase()
                ->select(['customer_id', 'account_details'])
                ->distinct()
                ->get())
            ->map(fn (object $row): array => ['id' => (int) $row->customer_id, 'account' => self::plainAccount($row->account_details)])
            ->filter(fn (array $row): bool => $row['account'] !== '');
        $own = $accounts->where('id', (int) $reseller->getKey())->pluck('account')->unique();

        return $own->isEmpty() ? new Collection : $accounts->whereIn('account', $own->all())->pluck('id');
    }

    /** @return Collection<int, int> */
    protected function sameAddress(Customer $reseller): Collection
    {
        $own = self::plainAddress($reseller->address);

        return $own === '' ? new Collection : $this->others($reseller)
            ->whereNotNull('address')
            ->get(['id', 'address'])
            ->filter(fn (Customer $other): bool => self::plainAddress($other->address) === $own)
            ->pluck('id');
    }

    /** @return Collection<int, int> */
    protected function sameInternetAddress(Customer $reseller): Collection
    {
        $applications = fn () => ResellerTeamApplication::query()->where('company_id', $reseller->company_id)->whereNotNull('ip_hash');
        $own = $applications()->where('customer_id', $reseller->getKey())->pluck('ip_hash')->push($reseller->referral_ip_hash)->filter()->unique()->values();

        return $own->isEmpty() ? new Collection : $applications()->whereIn('ip_hash', $own)->pluck('customer_id')
            ->merge($this->others($reseller)->whereIn('referral_ip_hash', $own)->pluck('id'));
    }

    /** @return Builder<Customer> */
    protected function others(Customer $reseller)
    {
        return Customer::query()
            ->where('company_id', $reseller->company_id)
            ->where('reseller_status', '!=', 'none')
            ->whereKeyNot($reseller->getKey());
    }

    /**
     * @param  Collection<int, int>  $ids
     * @return list<string>
     */
    protected function names(Customer $reseller, Collection $ids): array
    {
        $ids = $ids->map(fn ($id): int => (int) $id)->unique()->values();

        return $ids->isEmpty() ? [] : $this->others($reseller)->whereKey($ids)->orderBy('name')->limit(5)->pluck('name')->all();
    }

    /** A mobile wallet is its number whatever is typed around it; anything else is compared as text. */
    protected static function plainAccount(?string $details): string
    {
        $digits = (string) preg_replace('/\D+/', '', (string) $details);

        if (preg_match('/^(?:88)?(01\d{9})$/', $digits, $match)) {
            return $match[1];
        }

        $text = self::plain($details);

        return mb_strlen($text) >= 8 ? $text : '';
    }

    /** Too short an address ("Dhaka") says nothing. */
    protected static function plainAddress(?string $address): string
    {
        $text = self::plain($address);

        return mb_strlen($text) >= 12 ? $text : '';
    }

    protected static function plain(?string $text): string
    {
        return mb_strtolower((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', '', (string) $text));
    }
}
