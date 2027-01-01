<?php

namespace App\Services;

use App\Jobs\SendStoreBuyerSmsJob;
use App\Models\Company;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderStatusTransition;
use App\Models\SmsLog;
use App\Services\Crm\ContactSuppressionService;
use App\Support\ResellerStorePages;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Texts the customer of a reseller's store about their order, in the store's name only (owner 2027-01-01): when it is
 * placed, confirmed, sent out, delivered and cancelled. Orders placed from the reseller panel and on the store alike.
 * Never in the company's name: the wording names the store (SmsTemplateService::GROUP_STORE_BUYER) and the sender is
 * never a name sender (StorefrontNotificationService::storeSender()). The courier's own messages are the courier's.
 *
 * Off until the company switches "Text StorX store customers about their orders" on. The reseller's own SMS about the
 * same order (OrderStatusSmsService) is a separate message and is not changed by this.
 */
class StoreBuyerSmsService
{
    public function __construct(
        protected SmsTemplateService $templates,
        protected StorefrontNotificationService $notifications,
        protected ContactSuppressionService $suppression,
        protected OrderStatusSmsService $orderSms,
        protected SmsLogService $logs,
    ) {}

    /** Waits like the other "placed" message, so the items are saved first. */
    public function dispatchForOrderPlaced(Order $order): void
    {
        if ($order->isHistoricalImport() || ! $this->applies($order)) {
            return;
        }

        $this->logs->queued((int) $order->company_id, SmsLog::KIND_STORE_BUYER, (int) $order->getKey());

        SendStoreBuyerSmsJob::dispatch($order->getKey())
            ->delay(now()->addSeconds(OrderStatusSmsService::PLACED_DELAY_SECONDS))->afterCommit();
    }

    public function dispatchForTransition(OrderStatusTransition $transition): void
    {
        $stage = $this->orderSms->stageFor($transition);

        if ($stage === null || ! $this->hasMessage($stage)) {
            return;
        }

        $order = Order::withoutGlobalScopes()->find($transition->order_id);

        if (! $order || ! $this->applies($order)) {
            return;
        }

        $this->logs->queued((int) $order->company_id, SmsLog::KIND_STORE_BUYER, (int) $order->getKey(), (string) $transition->getKey());

        SendStoreBuyerSmsJob::dispatch($order->getKey(), $transition->getKey())->afterCommit();
    }

    /** Sends the message of a new order (no transition) or of a status change. */
    public function send(int $orderId, ?int $transitionId = null): bool
    {
        $order = Order::withoutGlobalScopes()->with(['customer', 'company', 'storefrontSetting', 'latestCourierBooking', 'items.product'])->find($orderId);
        $transition = $transitionId ? OrderStatusTransition::withoutGlobalScopes()->find($transitionId) : null;

        if ($order === null || ($transitionId !== null && $transition === null)) {
            return false;
        }

        $stage = $transition ? $this->orderSms->stageFor($transition) : null;
        $companyId = (int) $order->company_id;
        $log = $this->logs->claim($companyId, SmsLog::KIND_STORE_BUYER, (int) $order->getKey(), $transition ? (string) $transition->getKey() : null);
        $skipped = function (string $reason, array $extra = []) use ($log): bool {
            $this->logs->finish($log, SmsLog::STATUS_SKIPPED, $reason, $extra);

            return false;
        };

        if (! $this->applies($order) || $order->isHistoricalImport() || ($transition && ($stage === null || ! $this->hasMessage($stage)))) {
            return $skipped('excluded');
        }

        $reseller = Customer::withoutGlobalScopes()->find($order->reseller_customer_id);

        if (! $reseller) {
            return $skipped('excluded');
        }

        $phone = trim((string) $order->customer?->phone);

        if ($phone === '') {
            return $skipped('no_phone');
        }

        if ($this->suppression->suppressed($companyId, $phone)) {
            return $skipped('opted_out', ['phone' => $phone]);
        }

        $setting = $this->templates->gatewayFor($companyId, $order->siteSetting());
        $message = $this->templates->render(
            $companyId,
            SmsTemplateService::storeBuyerKey($stage === null ? SmsTemplateService::ORDER_PLACED : SmsTemplateService::orderKey($stage)),
            $this->values($order, $reseller),
        );

        if ($setting === null) {
            return $skipped($this->templates->noGatewayReason($companyId, $order->siteSetting()), ['phone' => $phone, 'message' => $message]);
        }

        if (blank($message)) {
            return $skipped('no_wording', ['phone' => $phone]);
        }

        // A retried job must not text twice, nor a courier sending the same news twice in a row.
        $once = $transition
            ? Cache::add('store-buyer-sms:'.$transition->getKey(), true, now()->addDays(2))
                && Cache::add("store-buyer-sms:{$order->getKey()}:{$stage}", true, now()->addMinutes(5))
            : Cache::add('store-buyer-sms:placed:'.$order->getKey(), true, now()->addDays(2));

        if (! $once) {
            return $skipped('duplicate', ['phone' => $phone, 'message' => $message]);
        }

        $result = $this->notifications->sendSmsDetailed($setting, $phone, $message, asStore: true);

        $this->logs->finish($log, $result['ok'] ? SmsLog::STATUS_SENT : SmsLog::STATUS_FAILED, $result['ok'] ? null : $result['reason'], [
            'phone' => $phone,
            'message' => $message,
            'segments' => $result['segments'],
            'gateway_code' => $result['code'],
            'detail' => $result['meaning'] ?? $result['detail'],
        ]);

        return $result['ok'];
    }

    /** A reseller's order, of a company that switched these messages on. */
    public function applies(Order $order): bool
    {
        return filled($order->reseller_customer_id)
            && $order->source !== Order::SOURCE_TRADE_CHALLAN
            && (bool) Company::query()->withoutGlobalScopes()->whereKey($order->company_id)->value('storx_buyer_sms_enabled');
    }

    protected function hasMessage(string $stage): bool
    {
        return array_key_exists('order.'.$stage, SmsTemplateService::BUILT_IN_STORE_BUYER);
    }

    /**
     * Only what the store's customer may read: their own prices (never what the reseller pays), the store's name and
     * the store's phone.
     *
     * @return array<string, string>
     */
    protected function values(Order $order, Customer $reseller): array
    {
        $store = ResellerStorePages::details($reseller);
        $phone = $store['phone'] ?: $store['whatsapp'];
        // On an advance order the bill is the reseller's with the company: nothing is asked of the buyer here.
        $due = $order->isResellerPrepaid() ? 0.0 : $order->courierCodAmount();

        return [
            'store' => $store['store'],
            'name' => (string) ($order->customer_name ?: $order->customer?->name),
            'order' => (string) ($order->order_number ?: $order->getKey()),
            'items' => Str::limit($order->items->map(fn ($item): string => trim(($item->product?->name ?? __('Item')).' x'.(int) $item->quantity))->implode(', '), 100, '...'),
            'total' => $this->money($order->buyerTotal()),
            'pay' => $due > 0 ? __(SmsTemplateService::STORE_BUYER_PAY_LINE, ['amount' => $this->money($due)], 'bn') : '',
            'tracking' => (string) $order->latestCourierBooking?->tracking_id,
            'contact' => $phone !== '' ? __(SmsTemplateService::STORE_BUYER_CONTACT_LINE, ['phone' => $phone], 'bn') : '',
        ];
    }

    protected function money(float $amount): string
    {
        return rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.');
    }
}
