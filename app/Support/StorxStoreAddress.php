<?php

namespace App\Support;

use App\Models\Company;
use App\Models\Customer;
use Illuminate\Support\Str;

/**
 * A reseller's address on StorX: "<label>.storx.cc". The reseller chooses the store name and this label once
 * (owner decision 2026-12-24); after that only the company's staff can correct them. Labels are unique across all
 * companies, because every company's stores share the one StorX domain.
 */
final class StorxStoreAddress
{
    /** On top of Company::RESERVED_RESELLER_SUBDOMAINS: official-looking and payment names. */
    private const RESERVED = [
        'panel', 'account', 'img', 'stores', 'blog', 'status', 'docs', 'pay', 'payment', 'bkash', 'nagad', 'rocket', 'upay',
        'zamzam', 'zamzamint', 'storx',
    ];

    public static function domain(): string
    {
        return (string) (config('services.storx.domain') ?: 'storx.cc');
    }

    public static function host(string $label): string
    {
        return $label.'.'.self::domain();
    }

    /** Why $label cannot be used ("format", "reserved" or "taken"), or null when it is free. */
    public static function problem(string $label, ?Customer $for = null): ?string
    {
        if (! preg_match('/^(?=.{3,40}$)[a-z0-9]+(-[a-z0-9]+)*$/', $label)) {
            return 'format';
        }

        if (in_array($label, [...Company::RESERVED_RESELLER_SUBDOMAINS, ...self::RESERVED], true)) {
            return 'reserved';
        }

        // Deleted resellers keep theirs: an old link must never open somebody else's store.
        // An address a store was corrected away from still leads to that store, so it is taken too.
        $taken = Customer::withoutGlobalScopes()
            ->where(fn ($query) => $query->where('storx_label', $label)->orWhere('storx_previous_label', $label))
            ->when($for, fn ($query) => $query->whereKeyNot($for->getKey()))
            ->exists();

        return $taken ? 'taken' : null;
    }

    public static function message(string $problem): string
    {
        return match ($problem) {
            'reserved' => __('This address is reserved. Choose another one.'),
            'taken' => __('Another store already uses this address. Choose another one.'),
            default => __('Use 3 to 40 lowercase letters, numbers and single dashes between them.'),
        };
    }

    /** What the setup form starts with: the address the reseller already uses, else one made from their store name. */
    public static function suggestion(Customer $reseller): ?string
    {
        foreach ([$reseller->reseller_subdomain, $reseller->reseller_store_name, $reseller->business_name] as $source) {
            $label = trim(Str::limit(Str::slug((string) $source, '-', 'en'), 40, ''), '-');

            // Str::slug() writes Bangla letters in Latin ones badly, so only a name in Latin letters is used.
            if (preg_match('/^[\x20-\x7E]+$/', (string) $source) && self::problem($label, $reseller) === null) {
                return $label;
            }
        }

        return null;
    }
}
