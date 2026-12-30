<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Customer;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Moving the existing resellers of a company to StorX without a new application (owner 2026-12-30).
 *
 * A StorX store is the same reseller record as the old one: the same login and password, products and prices, logo,
 * banner, colour, buyers, orders and balance. All it lacks is its StorX address (customers.storx_label). This class
 * works out that address from the address the reseller already shares ("name.<company domain>", else
 * "<company domain>/store/<slug>"), and gives it only when it is valid and nobody else has it. Every other case is
 * listed for the owner and nothing is changed for it. An address a reseller already has on StorX is never touched.
 *
 * It also sends the old store addresses on to the StorX store (308) while the company has that switched on
 * (companies.storx_old_store_redirect), so links shared before the move keep working.
 */
final class StorxShift
{
    /** The address will be given. */
    public const CLEAN = 'clean';

    /** Already has a StorX address: left as it is. */
    public const ALREADY = 'already';

    /** The login is switched off: the store does not open, so it is not moved. */
    public const SWITCHED_OFF = 'switched_off';

    /** Neither a subdomain nor a store link to take the address from. */
    public const NO_ADDRESS = 'no_address';

    /** Not 3 to 40 lowercase letters, numbers and single dashes. */
    public const INVALID = 'invalid';

    /** A name StorX keeps for itself (app, admin, shop, bkash …). */
    public const RESERVED = 'reserved';

    /** Another reseller (of any company) already has it on StorX, or had it before a correction. */
    public const TAKEN = 'taken';

    /** Two or more resellers in this run would get the same address: none of them gets it. */
    public const DUPLICATE = 'duplicate';

    /**
     * What the move would do for every approved reseller of $company, oldest first.
     *
     * @return list<array{reseller: Customer, status: string, label: ?string, source: ?string, suggestion: ?string}>
     */
    public static function plan(Company $company): array
    {
        $rows = [];

        foreach (self::resellers($company) as $reseller) {
            $rows[] = self::row($reseller);
        }

        // An address two resellers would get goes to neither: the owner decides.
        $count = array_count_values(array_map(fn (array $row): string => (string) $row['label'], array_filter($rows, fn (array $row): bool => $row['status'] === self::CLEAN)));

        foreach ($rows as $i => $row) {
            if ($row['status'] === self::CLEAN && $count[$row['label']] > 1) {
                $rows[$i]['status'] = self::DUPLICATE;
            }
        }

        // A suggestion for the owner, never one that a clean row of this run is about to get.
        $given = array_flip(array_map(fn (array $row): string => (string) $row['label'], array_filter($rows, fn (array $row): bool => $row['status'] === self::CLEAN)));

        foreach ($rows as $i => $row) {
            if (! in_array($row['status'], [self::CLEAN, self::ALREADY, self::SWITCHED_OFF], true)) {
                $rows[$i]['suggestion'] = self::suggestion($row['reseller'], $row['label'], $given);
            }
        }

        return $rows;
    }

    /**
     * Gives the address of one clean row. Checked again at the moment of writing, so an address taken since the plan
     * was made, or a reseller who chose one meanwhile, is never overwritten.
     *
     * @return string self::CLEAN when it was given, else why not
     */
    public static function give(Customer $reseller, string $label): string
    {
        $problem = StorxStoreAddress::problem($label, $reseller);

        if ($problem !== null) {
            return $problem === 'taken' ? self::TAKEN : ($problem === 'reserved' ? self::RESERVED : self::INVALID);
        }

        try {
            $saved = Customer::withoutGlobalScopes()
                ->whereKey($reseller->getKey())
                ->whereNull('storx_label')
                ->update(['storx_label' => $label, 'storx_shifted_at' => now()]);
        } catch (UniqueConstraintViolationException) {
            return self::TAKEN;
        }

        return $saved === 1 ? self::CLEAN : self::ALREADY;
    }

    /**
     * The resellers the command moved (and nobody else), for undoing the move.
     *
     * @return list<Customer>
     */
    public static function shifted(Company $company): array
    {
        return Customer::withoutGlobalScopes()
            ->withoutTrashed()
            ->where('company_id', $company->getKey())
            ->whereNotNull('storx_shifted_at')
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * Undoes the move of one reseller: their StorX address is cleared, so the StorX store closes and the old store
     * no longer sends anyone there. storx_previous_label is left alone, so an address that once led somewhere is
     * never given to somebody else.
     */
    public static function undo(Customer $reseller): bool
    {
        return Customer::withoutGlobalScopes()
            ->whereKey($reseller->getKey())
            ->whereNotNull('storx_shifted_at')
            ->update(['storx_label' => null, 'storx_shifted_at' => null]) === 1;
    }

    /**
     * Where an old store address sends the visitor, or null when the old store keeps serving it. $path is the page
     * inside the store ("", "products", "product/<slug>" …). Only reading pages move: a cart, a checkout, an order or
     * an account page in progress stays on the old store, and so does every form sent with POST.
     */
    public static function oldStoreRedirect(Request $request, Company $company, Customer $reseller, string $path): ?RedirectResponse
    {
        if (! $company->storx_old_store_redirect || ! $request->isMethodCacheable() || blank($reseller->storx_label)
            || $reseller->reseller_status !== 'approved' || ! $reseller->is_active) {
            return null;
        }

        $target = self::storxPath(trim($path, '/'));

        if ($target === null) {
            return null;
        }

        $query = $request->getQueryString();
        $domain = StorxStoreAddress::domain();
        $scheme = $domain === 'localhost' || str_ends_with($domain, '.localhost') ? 'http' : 'https';

        return new RedirectResponse($scheme.'://'.StorxStoreAddress::host($reseller->storx_label).$target.($query ? '?'.$query : ''), 308);
    }

    /** The StorX page for a page of the old store; null for one StorX has no match for. */
    public static function storxPath(string $path): ?string
    {
        return match (true) {
            $path === '', $path === 'contact', str_starts_with($path, 'pages/') => '/',
            $path === 'products' => '/products',
            (bool) preg_match('#^(product|category)/[^/]+$#', $path) => '/'.$path,
            default => null,
        };
    }

    /** @return iterable<Customer> */
    private static function resellers(Company $company): iterable
    {
        return Customer::withoutGlobalScopes()
            ->withoutTrashed()
            ->where('company_id', $company->getKey())
            ->where('reseller_status', 'approved')
            ->lazyById(200);
    }

    /** @return array{reseller: Customer, status: string, label: ?string, source: ?string, suggestion: ?string} */
    private static function row(Customer $reseller): array
    {
        $row = ['reseller' => $reseller, 'status' => self::CLEAN, 'label' => null, 'source' => null, 'suggestion' => null];

        if (filled($reseller->storx_label)) {
            return ['status' => self::ALREADY, 'label' => $reseller->storx_label] + $row;
        }

        [$source, $label] = self::oldAddress($reseller);

        if (! $reseller->is_active) {
            return ['status' => self::SWITCHED_OFF, 'label' => $label, 'source' => $source] + $row;
        }

        if ($label === null) {
            return ['status' => self::NO_ADDRESS] + $row;
        }

        $status = match (StorxStoreAddress::problem($label, $reseller)) {
            null => self::CLEAN,
            'reserved' => self::RESERVED,
            'taken' => self::TAKEN,
            default => self::INVALID,
        };

        return ['status' => $status, 'label' => $label, 'source' => $source] + $row;
    }

    /**
     * The address the reseller shares today: their subdomain ("name" of name.<company domain>), else the slug of their
     * store link. Written in lowercase; nothing else about it is changed.
     *
     * @return array{0: ?string, 1: ?string} [source, label]
     */
    private static function oldAddress(Customer $reseller): array
    {
        foreach (['subdomain' => $reseller->reseller_subdomain, 'slug' => $reseller->reseller_slug] as $source => $value) {
            $value = mb_strtolower(trim((string) $value));

            if ($value !== '') {
                return [$source, $value];
            }
        }

        return [null, null];
    }

    /** @param  array<string, int>  $given */
    private static function suggestion(Customer $reseller, ?string $tried, array $given): ?string
    {
        $candidates = [mb_strtolower(trim((string) $reseller->reseller_slug)), StorxStoreAddress::suggestion($reseller)];

        foreach ($candidates as $label) {
            if (filled($label) && $label !== $tried && ! isset($given[$label]) && StorxStoreAddress::problem($label, $reseller) === null) {
                return $label;
            }
        }

        return null;
    }
}
