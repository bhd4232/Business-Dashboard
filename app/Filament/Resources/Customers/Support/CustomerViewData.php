<?php

namespace App\Filament\Resources\Customers\Support;

use App\Models\Customer;
use App\Models\CustomerRiskProfile;
use App\Services\CustomerCreditService;
use App\Services\CustomerOrderSummaryService;
use App\Support\MoneyFormatter;
use App\Support\PhoneLinks;
use Illuminate\Support\Carbon;
use App\Support\Lang;

/**
 * Everything the redesigned customer page draws (owner request 2026-11-06): the identity header, the contact card,
 * the account card and the risk card. The money cards above them stay the CustomerPurchaseSummaryWidget, so the
 * numbers still come from CustomerOrderSummaryService. Kept out of the Blade views so the figures are testable.
 */
class CustomerViewData
{
    /**
     * @return array<string, mixed>
     */
    public static function for(Customer $customer): array
    {
        $summary = app(CustomerOrderSummaryService::class)->for($customer);
        $profile = $customer->riskProfile;
        $level = $profile?->risk_level;
        $due = (float) $customer->current_balance;
        $name = trim((string) $customer->name);

        return [
            'name' => $name,
            'initials' => self::initials($name),
            'phone' => (string) $customer->phone,
            'email' => (string) $customer->email,
            'address' => (string) $customer->address,
            'telUrl' => PhoneLinks::telUrl($customer->phone),
            'whatsappUrl' => PhoneLinks::whatsappUrl($customer->phone),
            'mailUrl' => filled($customer->email) ? 'mailto:'.$customer->email : null,
            'type' => Customer::typeLabel($customer->customer_type) ?? __('Regular'),
            'source' => Customer::sourceLabel($customer->customer_source),
            'isActive' => (bool) $customer->is_active,
            'since' => $customer->created_at?->localFormat('d M Y'),
            'orders' => $summary['orders'],
            'lastOrder' => $summary['last_order_date'] ? Carbon::parse($summary['last_order_date'])->localFormat('d M Y') : null,
            'opening' => MoneyFormatter::screenCurrency($customer->opening_balance, 'BDT'),
            'due' => MoneyFormatter::screenCurrency($due, 'BDT'),
            'dueRaw' => $due,
            // Money paid above order totals and not used yet (CustomerCreditService); the balance already counts it.
            'credit' => MoneyFormatter::screenCurrency($credit = app(CustomerCreditService::class)->balance($customer), 'BDT'),
            'creditRaw' => $credit,
            'creditNet' => MoneyFormatter::screenCurrency(abs($due), 'BDT'),
            'paidPercent' => $summary['purchased'] > 0 ? (int) max(0, min(100, round($summary['paid'] / $summary['purchased'] * 100))) : null,
            'risk' => [
                'evaluated' => $profile !== null && $profile->risk_score !== null,
                'score' => $profile?->risk_score,
                'label' => Lang::map(CustomerRiskProfile::LEVELS)[$level ?? ''] ?? __('Not evaluated'),
                'tone' => self::riskTone($level),
                'blacklisted' => (bool) $profile?->is_blacklisted,
                'success' => (float) ($profile?->success_ratio ?? 0),
                'return' => (float) ($profile?->return_ratio ?? 0),
                'cancel' => (float) ($profile?->cancel_ratio ?? 0),
                'at' => $profile?->evaluated_at?->localFormat('d M Y, h:i A'),
            ],
        ];
    }

    /** Up to two letters for the round avatar: first letter of the first and last word. */
    public static function initials(string $name): string
    {
        $words = preg_split('/\s+/u', trim($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];

        if ($words === []) {
            return '?';
        }

        $first = mb_strtoupper(mb_substr($words[0], 0, 1));
        $last = count($words) > 1 ? mb_strtoupper(mb_substr($words[count($words) - 1], 0, 1)) : '';

        return $first.$last;
    }

    /** The colour of the risk chip: low risk is calm, medium is a warning, high and blacklisted are red. */
    public static function riskTone(?string $level): string
    {
        return match ($level) {
            CustomerRiskProfile::LEVEL_LOW => 'ok',
            CustomerRiskProfile::LEVEL_MEDIUM => 'warn',
            CustomerRiskProfile::LEVEL_HIGH, CustomerRiskProfile::LEVEL_BLACKLISTED => 'bad',
            default => 'none',
        };
    }
}
