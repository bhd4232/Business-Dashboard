<?php

namespace App\Support;

use App\Models\Company;
use App\Models\StorefrontSetting;
use App\Services\ResellerOwnCourierService;

/**
 * The terms an applicant agrees to (owner request 2026-12-24): one set for every reseller, a second for someone who
 * joins a team leader's team. A company writes its own in Reseller Settings; while it has written none, these standard
 * ones stand in. They state what the system does and what the owner decided, so change them when either changes.
 */
class ResellerTerms
{
    /** @return list<array{title: string, body?: ?string}> */
    public static function reseller(Company $company, ?StorefrontSetting $setting): array
    {
        return $setting?->resellerRules() ?: self::standardReseller($company, $setting);
    }

    /** @return list<array{title: string, body?: ?string}> */
    public static function team(?StorefrontSetting $setting): array
    {
        return $setting?->resellerTeamMemberRules() ?: self::standardTeam();
    }

    /**
     * The return charge and the advance-paid orders are only named while the company uses them.
     *
     * @return list<array{title: string, body: string}>
     */
    public static function standardReseller(Company $company, ?StorefrontSetting $setting): array
    {
        $charged = (float) $setting?->reseller_return_charge > 0;
        $advance = app(ResellerOwnCourierService::class)->paymentMethods($company)->isNotEmpty();

        return array_values(array_filter([
            self::rule(__('Your account'), __('Apply with your real name, phone number and business name. The store checks every application and may approve it or turn it down. Keep your password to yourself: what is done from your account is your responsibility.')),
            self::rule(__('Prices and your profit'), __('Every product shows your cost in the portal. You set your own selling price, never below your cost, and the difference is your profit. The delivery charge and VAT are added to your customer\'s bill. Costs can change; an order already placed keeps the cost it had.')),
            self::rule(__('Orders and delivery'), __('You enter your customers\' orders yourself, with the correct name, phone number, address, products and prices. The store confirms and packs them and, for a cash on delivery order, sends them to your customer by courier.')),
            self::rule(__('When your profit counts'), __('Only a delivered order earns profit. A cancelled, returned or refunded order earns none, and profit already added for an order that is returned later is taken back.')),
            $charged ? self::rule(__('Returned parcels'), __('When an order is returned, the return charge set by the store is taken from your deposit, once for that order. If your deposit does not hold enough, it goes below zero and your next credits make it up first. An order cancelled before it is delivered has no return charge.')) : null,
            $advance ? self::rule(__('Zero condition and your own courier'), __('Both are paid to the store in advance, and the store checks your payment before it packs the parcel. With your own courier there is a packaging charge for each piece. If a zero-condition order is returned, what you paid comes back to your deposit except the delivery charge, and no return charge is taken.')) : null,
            self::rule(__('Withdrawing your money'), __('You may ask for your available balance to be paid to bKash, Nagad, Rocket or a bank account, from the smallest amount the store has set. The store checks each request and pays it.')),
            self::rule(__('Honest selling'), __('Describe the products truthfully, promise your customer only what is true and do not place false orders.')),
            self::rule(__('Your customers\' information'), __('Use it only for their orders and do not give it to anyone else.')),
            self::rule(__('If these terms are broken'), __('The store may turn off your reseller account.')),
            self::rule(__('Changes to these terms'), __('The store may change these terms. A change does not alter the cost of an order already placed.')),
        ]));
    }

    /** @return list<array{title: string, body: string}> */
    public static function standardTeam(): array
    {
        return [
            self::rule(__('Joining a team'), __('You join the team of the leader whose link or code you used. The leader cannot be changed later. Joining is free and you do not have to buy anything.')),
            self::rule(__('Your price in a team'), __('You buy at the team price shown on each product, which may be higher than the company\'s direct price. The difference goes to your team leader.')),
            self::rule(__('Your profit'), __('Your profit is your selling price minus your team price. The reseller terms apply to you in full.')),
            self::rule(__('What your leader sees'), __('Your name and store name, when you joined, your delivered orders, what you bought and the leader\'s share from it. Your leader never sees your customers, your phone number, your profit or your balance.')),
            self::rule(__('One level only'), __('Your leader gets nothing from resellers that you bring in, and nothing is paid just for bringing a person in.')),
            self::rule(__('Becoming a leader yourself'), __('You may apply once you have enough delivered orders of your own. Approval is not automatic; the store decides.')),
            self::rule(__('If your leader is stopped'), __('If the store stops your leader\'s share, you stay in that team and your price stays the same.')),
        ];
    }

    /** @return array{title: string, body: string} */
    protected static function rule(string $title, string $body): array
    {
        return ['title' => $title, 'body' => $body];
    }
}
