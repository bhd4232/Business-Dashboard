<?php

namespace App\Services;

use App\Jobs\SendResellerNotificationJob;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\Product;
use App\Models\ResellerBalanceVoucher;
use App\Models\ResellerCommission;
use App\Models\ResellerPayoutRequest;
use App\Models\ResellerProduct;
use App\Models\ResellerTeamApplication;
use App\Models\StorefrontSetting;
use App\Services\Crm\ContactSuppressionService;
use App\Support\BulkSmsBdPolicy;
use App\Support\LocalTime;
use App\Support\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * SMS to a reseller at three moments (owner request 2026-10-16): their
 * application is approved, a profit becomes payable (the order was delivered),
 * and a withdrawal is paid; and (owner request 2026-11-15) when staff take
 * the cost of an order from their balance and when that cost is given back.
 * The wording is the owner's: each message can be
 * written in Reseller Settings. Left empty it sends the built-in text (owner
 * request 2026-11-07: resellers are supposed to receive these, and nothing
 * reached them while every box started empty). Sending goes through the
 * company's working SMS gateway (Settings → Integrations) and runs on the
 * queue, so a slow gateway never holds up an order, a courier webhook or a
 * payment. Numbers on the opt-out list are skipped, a message is never sent
 * twice for the same profit or withdrawal, and one failed send never stops
 * anything else. The messages about the orders a reseller placed are sent by
 * OrderStatusSmsService.
 *
 * The same moments also go to the bell of the reseller portal (owner request 2026-12-17: nothing
 * reached the reseller inside the app), with the same text as the SMS. The bell does not depend on an SMS
 * gateway, an opt-out or an empty wording: it is the reseller's own page, so it always gets the message.
 *
 * A turned-down application and a turned-down withdrawal are told the same way. A returned or cancelled
 * order goes to the bell only: OrderStatusSmsService already texts the reseller about those.
 */
class ResellerNotificationService
{
    public const EVENT_APPROVED = 'approved';

    public const EVENT_APPLICATION_REJECTED = 'application_rejected';

    public const EVENT_PAYOUT_REJECTED = 'payout_rejected';

    public const EVENT_ORDER_RETURNED = 'order_returned';

    public const EVENT_RETURN_CREDITED = 'return_credited';

    public const EVENT_ORDER_CANCELLED = 'order_cancelled';

    public const EVENT_PRICE_CHANGED = 'price_changed';

    /** The team leader program (21_RESELLER_TEAM_REFERRAL_PLAN.md): what staff decided, and a new member in the leader's team. */
    public const EVENT_LEADER_APPROVED = 'leader_approved';

    public const EVENT_LEADER_REJECTED = 'leader_rejected';

    public const EVENT_LEADER_BLOCKED = 'leader_blocked';

    public const EVENT_LEADER_UNBLOCKED = 'leader_unblocked';

    public const EVENT_TEAM_MEMBER = 'team_member';

    /** Told in the portal's bell only (the order ones have the order status SMS; the others are not worth a paid SMS). */
    public const BELL_ONLY = [self::EVENT_ORDER_RETURNED, self::EVENT_RETURN_CREDITED, self::EVENT_ORDER_CANCELLED, self::EVENT_PRICE_CHANGED, self::EVENT_TEAM_MEMBER];

    public const EVENT_PROFIT_PAYABLE = 'profit_payable';

    public const EVENT_PAYOUT_PAID = 'payout_paid';

    public const EVENT_BALANCE_TAKEN = 'balance_taken';

    public const EVENT_BALANCE_RETURNED = 'balance_returned';

    /** The storefront_settings column holding the wording of each message. */
    public const COLUMNS = [
        self::EVENT_APPROVED => 'reseller_message_approved',
        self::EVENT_APPLICATION_REJECTED => 'reseller_message_application_rejected',
        self::EVENT_PROFIT_PAYABLE => 'reseller_message_profit_payable',
        self::EVENT_PAYOUT_PAID => 'reseller_message_payout_paid',
        self::EVENT_PAYOUT_REJECTED => 'reseller_message_payout_rejected',
        self::EVENT_BALANCE_TAKEN => 'reseller_message_balance_taken',
        self::EVENT_BALANCE_RETURNED => 'reseller_message_balance_returned',
    ];

    public function __construct(
        protected StorefrontNotificationService $notifications,
        protected ContactSuppressionService $suppression,
        protected ResellerCommissionService $commissions,
        protected SmsTemplateService $templates,
    ) {}

    /** @return array<string, list<string>> the words a message may contain, per moment */
    public static function placeholders(): array
    {
        return [
            self::EVENT_APPROVED => [':name', ':store_link', ':portal'],
            self::EVENT_APPLICATION_REJECTED => [':name', ':reason', ':portal'],
            self::EVENT_PROFIT_PAYABLE => [':name', ':order', ':profit', ':balance'],
            self::EVENT_PAYOUT_PAID => [':name', ':amount', ':reference', ':balance'],
            self::EVENT_PAYOUT_REJECTED => [':name', ':amount', ':reason', ':balance'],
            self::EVENT_BALANCE_TAKEN => [':name', ':amount', ':order', ':voucher', ':balance'],
            self::EVENT_BALANCE_RETURNED => [':name', ':amount', ':order', ':voucher', ':balance'],
        ];
    }

    /**
     * The built-in text of a message: what is sent while the owner has written nothing, and what the settings page
     * loads as a starting point. $language is the language of the text (a masking sender ID needs Bangla).
     */
    public static function suggestedWording(string $event, ?string $language = null): string
    {
        return match ($event) {
            self::EVENT_APPROVED => __('Hello :name, your reseller application is approved. Log in here: :portal Your store: :store_link', [], $language),
            self::EVENT_APPLICATION_REJECTED => __('Hello :name, your reseller application was not approved. Reason: :reason. Sign in to apply again: :portal', [], $language),
            self::EVENT_PAYOUT_REJECTED => __('Hello :name, your withdrawal of :amount was not approved. Reason: :reason. Your available balance is :balance.', [], $language),
            self::EVENT_ORDER_RETURNED => __('Hello :name, order :order was returned. Return charge: :charge. Your deposit is now :balance.', [], $language),
            self::EVENT_RETURN_CREDITED => __('Hello :name, order :order was returned. :credit was added to your deposit; the delivery charge is not given back. Your deposit is now :balance.', [], $language),
            self::EVENT_ORDER_CANCELLED => __('Hello :name, order :order was cancelled.', [], $language),
            self::EVENT_PRICE_CHANGED => __('Hello :name, what you pay for :product has changed. Check the price you sell it at.', [], $language),
            self::EVENT_PROFIT_PAYABLE => __('Hello :name, order :order is delivered and your profit :profit is now payable. You can withdraw up to :balance.', [], $language),
            self::EVENT_PAYOUT_PAID => __('Hello :name, :amount was paid to you. Reference: :reference.', [], $language),
            self::EVENT_BALANCE_TAKEN => __('Hello :name, :amount was taken from your balance for order :order (voucher :voucher). Your balance is now :balance.', [], $language),
            self::EVENT_BALANCE_RETURNED => __('Hello :name, :amount taken for order :order was given back to your balance. Your balance is now :balance.', [], $language),
            self::EVENT_LEADER_APPROVED => __('Hello :name, you are now a team leader. Your referral link: :link', [], $language),
            self::EVENT_LEADER_REJECTED => __('Hello :name, your team leader application was not approved. Reason: :reason. You can apply again from :date.', [], $language),
            self::EVENT_LEADER_BLOCKED => __('Hello :name, your team leader role is stopped and your team share is on hold. Reason: :reason. Your own orders and profit are not affected. Contact the store to appeal.', [], $language),
            self::EVENT_LEADER_UNBLOCKED => __('Hello :name, you are a team leader again and your team share is released.', [], $language),
            self::EVENT_TEAM_MEMBER => __('Hello :name, :member joined your team.', [], $language),
            default => '',
        };
    }

    /** The wording the company wrote for a moment; an empty string means the built-in text is sent. */
    public function wording(?int $companyId, string $event): string
    {
        $column = self::COLUMNS[$event] ?? null;

        if ($column === null || $companyId === null) {
            return '';
        }

        return trim((string) StorefrontSetting::bladeFor($companyId)?->{$column});
    }

    /**
     * Queues the SMS (the company's wording, or the built-in text when it wrote none).
     * Never throws: a messaging problem must not undo the save that caused it.
     *
     * @param  string|null  $once  when given, the same key is never sent twice
     */
    public function notify(string $event, Customer $reseller, ?int $subjectId = null, ?string $once = null): void
    {
        try {
            SendResellerNotificationJob::dispatch((int) $reseller->company_id, $event, (int) $reseller->getKey(), $subjectId, $once)
                ->afterCommit();
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /** A reseller's order came back or was cancelled: once each, in their bell. */
    public function orderEnded(Order $order): void
    {
        $reseller = Customer::withoutGlobalScopes()->find($order->reseller_customer_id);

        if (! $reseller) {
            return;
        }

        $event = match (true) {
            $order->status === Order::STATUS_CANCELLED => self::EVENT_ORDER_CANCELLED,
            (bool) $order->reseller_zero_condition => self::EVENT_RETURN_CREDITED,
            default => self::EVENT_ORDER_RETURNED,
        };

        $this->notify($event, $reseller, (int) $order->getKey(), $event.'-'.$order->getKey());
    }

    /** What a reseller pays for a product changed: everyone who has it in their store hears, once a day per product. */
    public function priceChanged(Product $product): void
    {
        $resellerIds = ResellerProduct::query()->where('product_id', $product->getKey())->where('is_active', true)->pluck('customer_id');
        $resellers = Customer::withoutGlobalScopes()->whereIn('id', $resellerIds)->where('company_id', $product->company_id)
            ->where('reseller_status', 'approved')->whereNull('deleted_at')->get();

        foreach ($resellers as $reseller) {
            $this->notify(self::EVENT_PRICE_CHANGED, $reseller, (int) $product->getKey(), 'price-'.$product->getKey().'-'.$reseller->getKey().'-'.LocalTime::today());
        }
    }

    /** The heading of a message in the portal's bell. */
    public static function bellTitle(string $event, ?string $language = null): string
    {
        return match ($event) {
            self::EVENT_APPROVED => __('Your reseller application is approved', [], $language),
            self::EVENT_APPLICATION_REJECTED => __('Your reseller application was not approved', [], $language),
            self::EVENT_PAYOUT_REJECTED => __('Your withdrawal was not approved', [], $language),
            self::EVENT_ORDER_RETURNED, self::EVENT_RETURN_CREDITED => __('An order was returned', [], $language),
            self::EVENT_ORDER_CANCELLED => __('An order was cancelled', [], $language),
            self::EVENT_PRICE_CHANGED => __('A product in your store changed price', [], $language),
            self::EVENT_PROFIT_PAYABLE => __('A profit is now payable', [], $language),
            self::EVENT_PAYOUT_PAID => __('Your withdrawal was paid', [], $language),
            self::EVENT_BALANCE_TAKEN => __('Money was taken from your balance', [], $language),
            self::EVENT_BALANCE_RETURNED => __('Money was given back to your balance', [], $language),
            self::EVENT_LEADER_APPROVED => __('You are now a team leader', [], $language),
            self::EVENT_LEADER_REJECTED => __('Your team leader application was not approved', [], $language),
            self::EVENT_LEADER_BLOCKED => __('Your team leader role is stopped', [], $language),
            self::EVENT_LEADER_UNBLOCKED => __('You are a team leader again', [], $language),
            self::EVENT_TEAM_MEMBER => __('A new reseller joined your team', [], $language),
            default => '',
        };
    }

    /**
     * Puts one message in the reseller's bell in the portal (the queued job calls this with the company already
     * set). The text is the SMS text; the bell needs no gateway. Returns whether a message was added.
     *
     * @param  string|null  $once  when given, the same key is never added twice
     */
    public function sendInApp(int $companyId, string $event, int $resellerId, ?int $subjectId, ?string $once): bool
    {
        $company = Company::query()->find($companyId);
        $reseller = Customer::query()->find($resellerId);

        if (! $company || ! $reseller) {
            return false;
        }

        $language = $this->templates->languageFor($this->templates->gatewayFor($companyId));
        $wording = $this->wording($companyId, $event) ?: self::suggestedWording($event, $language);
        $variables = $this->variables($event, $company, $reseller, $subjectId, $language);

        if ($wording === '' || $variables === null) {
            return false;
        }

        $cacheKey = $once !== null ? "reseller-bell:{$event}:{$once}" : null;

        if ($cacheKey !== null && ! Cache::add($cacheKey, true, now()->addDays(30))) {
            return false;
        }

        try {
            $bad = in_array($event, [self::EVENT_APPLICATION_REJECTED, self::EVENT_PAYOUT_REJECTED, self::EVENT_ORDER_RETURNED, self::EVENT_RETURN_CREDITED, self::EVENT_ORDER_CANCELLED, self::EVENT_PRICE_CHANGED, self::EVENT_LEADER_REJECTED, self::EVENT_LEADER_BLOCKED], true);
            $notification = Notification::make()
                ->status($bad ? 'warning' : 'success')
                ->title(self::bellTitle($event, $language))
                ->body(strtr($wording, $variables))
                // The custom DatabaseNotification reads viewData.company_id, so the message stays in its own company.
                ->viewData(['company_id' => $companyId, 'event' => $event]);

            $storeUrl = $event === self::EVENT_APPROVED ? (string) $reseller->resellerStoreUrl() : '';

            if ($storeUrl !== '') {
                $notification->actions([
                    Action::make('store')
                        ->label(__('Open my store', [], $language))
                        ->url($storeUrl, shouldOpenInNewTab: true)
                        ->button()
                        ->markAsRead(),
                ]);
            }

            $notification->sendToDatabase($reseller);
        } catch (Throwable $exception) {
            if ($cacheKey !== null) {
                Cache::forget($cacheKey);
            }

            report($exception);

            return false;
        }

        return true;
    }

    /** Sends one message now (the queued job calls this with the company already set). Returns whether an SMS left. */
    public function send(int $companyId, string $event, int $resellerId, ?int $subjectId, ?string $once): bool
    {
        $company = Company::query()->find($companyId);
        $reseller = Customer::query()->find($resellerId);
        $phone = trim((string) $reseller?->phone);

        // A reseller may switch their SMS off on their Profile; the bell still tells them.
        if (! $company || ! $reseller || $phone === '' || $reseller->reseller_sms_off || in_array($event, self::BELL_ONLY, true)) {
            return false;
        }

        // The site whose gateway works (the main site's first), like every other message of the company.
        $setting = $this->templates->gatewayFor($companyId);

        if ($setting === null || ! $this->notifications->smsConfigured($setting) || $this->suppression->suppressed($companyId, $phone)) {
            return false;
        }

        $language = $this->templates->languageFor($setting);
        $wording = $this->wording($companyId, $event) ?: self::suggestedWording($event, $language);

        if ($wording === '') {
            return false;
        }

        $variables = $this->variables($event, $company, $reseller, $subjectId, $language);

        if ($variables === null) {
            return false;
        }

        $cacheKey = $once !== null ? "reseller-sms:{$event}:{$once}" : null;

        if ($cacheKey !== null && ! Cache::add($cacheKey, true, now()->addDays(30))) {
            return false;
        }

        $sent = $this->notifications->sendSms($setting, $phone, BulkSmsBdPolicy::clean(strtr($wording, $variables)));

        if (! $sent) {
            // Not sent, so a later try for the same profit or withdrawal may still go out.
            if ($cacheKey !== null) {
                Cache::forget($cacheKey);
            }

            Log::warning('Reseller SMS was not sent', ['company_id' => $companyId, 'event' => $event, 'reseller_id' => $resellerId]);
        }

        return $sent;
    }

    /**
     * The values for the words in a message, or null when what the message is
     * about is gone or no longer qualifies (a profit that was cancelled again,
     * a withdrawal that is no longer paid).
     *
     * @return array<string, string>|null
     */
    protected function variables(string $event, Company $company, Customer $reseller, ?int $subjectId, ?string $language = null): ?array
    {
        $currency = $company->currency ?: 'BDT';
        $name = (string) ($reseller->business_name ?: $reseller->name);
        $balance = MoneyFormatter::currency($this->commissions->balances($reseller)['available'], $currency);

        // A reason ends the sentence it sits in, so its own full stop is dropped; none given is said so.
        $reason = fn (?string $text): string => rtrim(trim((string) $text), " .।") ?: __('not stated', [], $language);
        $portal = ($host = $company->resellerPortalHost()) ? 'https://'.$host.'/portal' : '';

        switch ($event) {
            case self::EVENT_APPLICATION_REJECTED:
                if ($reseller->reseller_status !== 'rejected') {
                    return null;
                }

                return [
                    ':name' => $name,
                    ':reason' => $reason($reseller->reseller_rejection_reason),
                    ':portal' => $portal,
                ];

            case self::EVENT_LEADER_APPROVED:
            case self::EVENT_LEADER_UNBLOCKED:
                return $reseller->isTeamLeader() ? [':name' => $name, ':link' => (string) app(ResellerReferralService::class)->joinUrl($reseller)] : null;

            case self::EVENT_LEADER_BLOCKED:
                return $reseller->isBlockedLeader() ? [':name' => $name, ':reason' => $reason($reseller->team_leader_block_reason)] : null;

            case self::EVENT_LEADER_REJECTED:
                $application = ResellerTeamApplication::query()->find($subjectId);
                $again = app(ResellerTeamLeaderService::class)->reapplyFrom($reseller);

                return $application?->status === ResellerTeamApplication::STATUS_REJECTED && $again
                    ? [':name' => $name, ':reason' => $reason($application->reason), ':date' => (string) LocalTime::date($again)]
                    : null;

            case self::EVENT_TEAM_MEMBER:
                $member = Customer::query()->find($subjectId);

                return $member && (int) $member->referred_by_customer_id === (int) $reseller->getKey()
                    ? [':name' => $name, ':member' => (string) ($member->business_name ?: $member->name)]
                    : null;

            case self::EVENT_PAYOUT_REJECTED:
                $payout = ResellerPayoutRequest::query()->find($subjectId);

                if (! $payout || $payout->status !== ResellerPayoutRequest::STATUS_REJECTED) {
                    return null;
                }

                return [
                    ':name' => $name,
                    ':amount' => MoneyFormatter::currency($payout->amount, $currency),
                    ':reason' => $reason($payout->admin_note),
                    ':balance' => $balance,
                ];

            case self::EVENT_PRICE_CHANGED:
                $product = Product::query()->find($subjectId);

                return $product ? [':name' => $name, ':product' => (string) $product->name] : null;

            case self::EVENT_ORDER_RETURNED:
            case self::EVENT_RETURN_CREDITED:
            case self::EVENT_ORDER_CANCELLED:
                $order = Order::query()->find($subjectId);
                $expected = $event === self::EVENT_ORDER_CANCELLED ? Order::STATUS_CANCELLED : Order::STATUS_RETURNED;

                if (! $order || (int) $order->reseller_customer_id !== (int) $reseller->getKey() || $order->status !== $expected) {
                    return null;
                }

                $ownCourier = app(ResellerOwnCourierService::class);

                return [
                    ':name' => $name,
                    ':order' => (string) $order->order_number,
                    ':charge' => MoneyFormatter::currency($ownCourier->returnChargeOf($order), $currency),
                    ':credit' => MoneyFormatter::currency($ownCourier->returnCreditOf($order), $currency),
                    ':balance' => MoneyFormatter::currency($ownCourier->depositBalance($reseller), $currency),
                ];

            case self::EVENT_APPROVED:
                return [
                    ':name' => $name,
                    ':store_link' => (string) $reseller->resellerStoreUrl(),
                    ':portal' => $portal,
                ];

            case self::EVENT_PROFIT_PAYABLE:
                $commission = ResellerCommission::query()->with('order')->find($subjectId);

                if (! $commission || $commission->status !== ResellerCommission::STATUS_PAYABLE || (float) $commission->amount <= 0) {
                    return null;
                }

                return [
                    ':name' => $name,
                    ':order' => (string) $commission->order?->order_number,
                    ':profit' => MoneyFormatter::currency($commission->amount, $currency),
                    ':balance' => $balance,
                ];

            case self::EVENT_PAYOUT_PAID:
                $payout = ResellerPayoutRequest::query()->find($subjectId);

                if (! $payout || $payout->status !== ResellerPayoutRequest::STATUS_PAID) {
                    return null;
                }

                return [
                    ':name' => $name,
                    ':amount' => MoneyFormatter::currency($payout->amount, $currency),
                    ':reference' => (string) $payout->payment_reference,
                    ':balance' => $balance,
                ];

            case self::EVENT_BALANCE_TAKEN:
            case self::EVENT_BALANCE_RETURNED:
                $voucher = ResellerBalanceVoucher::query()->with('order')->find($subjectId);

                if (! $voucher) {
                    return null;
                }

                $amount = $event === self::EVENT_BALANCE_TAKEN
                    ? (float) $voucher->from_deposit + (float) $voucher->from_earnings
                    : (float) $voucher->deposit_returned + (float) $voucher->earnings_returned;

                if (round($amount, 2) <= 0) {
                    return null;
                }

                return [
                    ':name' => $name,
                    ':amount' => MoneyFormatter::currency($amount, $currency),
                    ':order' => (string) $voucher->order?->order_number,
                    ':voucher' => (string) $voucher->voucher_number,
                    // Here the balance is the deposit and the earnings together: both pay for an order.
                    ':balance' => MoneyFormatter::currency(app(ResellerOwnCourierService::class)->balanceAvailable($reseller), $currency),
                ];
        }

        return null;
    }
}
