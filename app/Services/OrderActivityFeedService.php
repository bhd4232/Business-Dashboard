<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CourierBooking;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderPayment;
use App\Support\MoneyFormatter;
use App\Support\SystemText;
use Illuminate\Support\Collection;

/**
 * Turns this app's existing raw audit trail (AuditLog — attribute diffs
 * from create/update/delete, plus the 'viewed'/'printed' events
 * ViewOrder/the print routes record) and courier status history
 * (CourierStatusLog) into the kind of narrated, human-readable per-order
 * feed Nuport's "Logs" tab shows ("The sales order SO-1196 was printed by
 * X") — without adding any new storage; it's a presentation layer over
 * data that already exists.
 */
class OrderActivityFeedService
{
    /**
     * Newest first. Every entry has `at`, `text`, and for the timeline `kind` (what happened: created, viewed, printed,
     * status, money, courier, deleted, edit) and `tone` (ok, warn, bad, info, muted).
     */
    public function narrate(Order $order): Collection
    {
        $paymentIds = $order->payments()->pluck('id');
        $costIds = $order->costs()->pluck('id');

        $entries = AuditLog::query()
            ->with('user')
            ->where(fn ($query) => $query
                ->where(fn ($q) => $q->where('auditable_type', Order::class)->where('auditable_id', $order->getKey()))
                ->orWhere(fn ($q) => $q->where('auditable_type', OrderPayment::class)->whereIn('auditable_id', $paymentIds))
                ->orWhere(fn ($q) => $q->where('auditable_type', OrderCost::class)->whereIn('auditable_id', $costIds)))
            ->orderByDesc('created_at')
            ->limit(100)
            ->get()
            ->map(fn (AuditLog $log): array => [
                'at' => $log->created_at,
                'text' => $this->sentenceFor($log),
                ...$this->auditLook($log),
            ]);

        $booking = $order->latestCourierBooking;

        if ($booking) {
            $entries = $entries->concat($this->courierEntries($booking));
        }

        return $entries->sortByDesc('at')->values();
    }

    /**
     * The courier's side of the story, like the courier's own tracking page: a line when our status changes or when the
     * courier says a new word, never the same status again (owner request 2026-11-07). The 30-minute check used to write
     * "In Transit to In Transit" every time; those repeats already stored for old orders are left out here, nothing is
     * deleted, and a line that carries its own information (a changed amount, a return request, a new courier word) stays.
     *
     * @return Collection<int, array{at: mixed, text: string, kind: string, tone: string}>
     */
    protected function courierEntries(CourierBooking $booking): Collection
    {
        $booking->loadMissing('provider');
        $courier = $booking->provider?->name ?: __('Courier');
        $lastRaw = null;
        $entries = collect();

        foreach ($booking->statusLogs()->with('creator')->orderBy('created_at')->orderBy('id')->get() as $log) {
            $note = trim((string) $log->note);
            $raw = $this->rawCourierStatus($note);
            $isCheck = $raw !== null || $note === 'Updated by verified courier webhook.' || preg_match('/^Synced from /', $note) === 1;
            $changed = $log->from_status !== $log->to_status;
            $to = __(CourierBooking::STATUSES[$log->to_status] ?? $log->to_status);
            $tone = $this->courierTone($log->to_status);

            if ($changed) {
                $lastRaw = $raw ?? $lastRaw;
                $text = $this->statusChangeSentence(
                    __(CourierBooking::STATUSES[$log->from_status] ?? ($log->from_status ?: 'Not booked')),
                    $to,
                    $courier,
                    $raw,
                    $log->creator?->name,
                );
            } elseif ($isCheck) {
                // A check that found the same thing again says nothing new.
                if ($raw === null || ($lastRaw !== null && strcasecmp($lastRaw, $raw) === 0)) {
                    continue;
                }

                $lastRaw = $raw;
                $text = __(':courier update: :status.', ['courier' => $courier, 'status' => $raw]);
                $tone = 'info';
            } elseif (str_starts_with($note, 'Amount to collect changed')) {
                // The order's own audit line already says this.
                continue;
            } else {
                $text = $note !== '' ? __('Courier: :note', ['note' => SystemText::forScreen($note)]) : __('Courier status noted: :status.', ['status' => $to]);
                $tone = 'info';
            }

            $entries->push(['at' => $log->created_at, 'text' => $text, 'kind' => 'courier', 'tone' => $tone]);
        }

        return $entries;
    }

    /** "Courier status changed from Booked to In Transit (Steadfast: pending) by Rahim." in the reader's language. */
    protected function statusChangeSentence(string $from, string $to, string $courier, ?string $raw, ?string $actor): string
    {
        $values = ['from' => $from, 'to' => $to, 'courier' => $courier, 'status' => (string) $raw, 'actor' => (string) $actor];

        return match (true) {
            $raw !== null && $actor !== null => __('Courier status changed from :from to :to (:courier: :status) by :actor.', $values),
            $raw !== null => __('Courier status changed from :from to :to (:courier: :status).', $values),
            $actor !== null => __('Courier status changed from :from to :to by :actor.', $values),
            default => __('Courier status changed from :from to :to.', $values),
        };
    }

    /** The courier's own word out of a stored note ("Synced from Steadfast: hold", "Courier webhook: hold"), or null. */
    protected function rawCourierStatus(string $note): ?string
    {
        if (preg_match('/^Synced from [^:]+: (.+)$/', $note, $match) === 1 || preg_match('/^Courier webhook: (.+)$/', $note, $match) === 1) {
            return trim($match[1]);
        }

        return null;
    }

    protected function courierTone(?string $status): string
    {
        return match ($status) {
            CourierBooking::STATUS_DELIVERED => 'ok',
            CourierBooking::STATUS_RETURNED, CourierBooking::STATUS_CANCELLED, CourierBooking::STATUS_FAILED => 'bad',
            CourierBooking::STATUS_PICKED_UP, CourierBooking::STATUS_IN_TRANSIT, CourierBooking::STATUS_PARTIAL_DELIVERED => 'warn',
            default => 'info',
        };
    }

    /** @return array{kind: string, tone: string} */
    protected function auditLook(AuditLog $log): array
    {
        if ($log->auditable_type !== Order::class) {
            return ['kind' => 'money', 'tone' => $log->action === 'deleted' ? 'bad' : 'info'];
        }

        return match ($log->action) {
            'created' => ['kind' => 'created', 'tone' => 'ok'],
            'viewed' => ['kind' => 'viewed', 'tone' => 'muted'],
            'printed' => ['kind' => 'printed', 'tone' => 'muted'],
            'deleted' => ['kind' => 'deleted', 'tone' => 'bad'],
            'courier_cod_changed', 'short_shipment' => ['kind' => 'money', 'tone' => 'info'],
            'updated' => array_key_exists('status', $log->new_values ?? []) || array_key_exists('delivery_status', $log->new_values ?? [])
                ? ['kind' => 'status', 'tone' => 'warn']
                : ['kind' => 'edit', 'tone' => 'info'],
            default => ['kind' => 'edit', 'tone' => 'info'],
        };
    }

    protected function sentenceFor(AuditLog $log): string
    {
        $actor = $log->user?->name ?? __('System');

        return match (true) {
            $log->auditable_type === Order::class => $this->orderSentence($log, $actor),
            $log->auditable_type === OrderPayment::class => $this->paymentSentence($log, $actor),
            $log->auditable_type === OrderCost::class => $this->costSentence($log, $actor),
            default => ucfirst($log->action)." by {$actor}.",
        };
    }

    protected function orderSentence(AuditLog $log, string $actor): string
    {
        return match ($log->action) {
            'created' => __('Order created by :actor.', ['actor' => $actor]),
            'viewed' => __('Order viewed by :actor.', ['actor' => $actor]),
            'printed' => __('Order printed by :actor.', ['actor' => $actor]),
            'deleted' => __('Order deleted by :actor.', ['actor' => $actor]),
            'courier_cod_changed' => __('Amount for the courier to collect changed from :from to :to by :actor.', [
                'from' => MoneyFormatter::screenNumber((float) ($log->old_values['cod_amount'] ?? 0)),
                'to' => MoneyFormatter::screenNumber((float) ($log->new_values['cod_amount'] ?? 0)),
                'actor' => $actor,
            ]),
            'short_shipment' => filled($log->new_values['note'] ?? null)
                ? __('Order cut down to the pieces sent by :actor (amount to collect now :amount): :note.', [
                    'actor' => $actor,
                    'amount' => MoneyFormatter::screenNumber((float) ($log->new_values['amount_to_collect'] ?? 0)),
                    'note' => $log->new_values['note'],
                ])
                : __('Order cut down to the pieces sent by :actor (amount to collect now :amount).', [
                    'actor' => $actor,
                    'amount' => MoneyFormatter::screenNumber((float) ($log->new_values['amount_to_collect'] ?? 0)),
                ]),
            'reseller_order_paid_from_balance' => __('Order paid from the reseller\'s balance by :actor (voucher :voucher: :deposit from the deposit, :earnings from earnings).', [
                'actor' => $actor,
                'voucher' => $log->new_values['voucher'] ?? '-',
                'deposit' => $this->money($log->new_values['from_deposit'] ?? 0),
                'earnings' => $this->money($log->new_values['from_earnings'] ?? 0),
            ]),
            'reseller_order_cost_taken_from_balance' => __('Store cost taken from the reseller\'s balance by :actor (voucher :voucher: :deposit from the deposit, :earnings from earnings).', [
                'actor' => $actor,
                'voucher' => $log->new_values['voucher'] ?? '-',
                'deposit' => $this->money($log->new_values['from_deposit'] ?? 0),
                'earnings' => $this->money($log->new_values['from_earnings'] ?? 0),
            ]),
            'reseller_order_cost_changed_with_order' => __('The order was changed, so the store cost held from the reseller\'s balance changed too (voucher :voucher: deposit :deposit, earnings :earnings).', [
                'voucher' => $log->new_values['voucher'] ?? '-',
                'deposit' => $this->money($log->new_values['deposit_change'] ?? 0),
                'earnings' => $this->money($log->new_values['earnings_change'] ?? 0),
            ]),
            'updated' => match (true) {
                array_key_exists('status', $log->new_values ?? []) => __('Order status changed to :status by :actor.', [
                    'status' => __(Order::STATUSES[$log->new_values['status']] ?? $log->new_values['status']),
                    'actor' => $actor,
                ]),
                array_key_exists('delivery_status', $log->new_values ?? []) => __('Delivery status changed to :status by :actor.', [
                    'status' => __(Order::DELIVERY_STATUSES[$log->new_values['delivery_status']] ?? $log->new_values['delivery_status']),
                    'actor' => $actor,
                ]),
                default => __('Order details updated by :actor.', ['actor' => $actor]),
            },
            default => __(':action by :actor.', ['action' => ucfirst($log->action), 'actor' => $actor]),
        };
    }

    protected function paymentSentence(AuditLog $log, string $actor): string
    {
        return match ($log->action) {
            'created' => __('Payment of :amount added by :actor.', ['amount' => $this->money($log->new_values['amount'] ?? null), 'actor' => $actor]),
            'updated' => __('Payment updated to :amount by :actor.', ['amount' => $this->money($log->new_values['amount'] ?? null), 'actor' => $actor]),
            'deleted' => __('Payment of :amount removed by :actor.', ['amount' => $this->money($log->old_values['amount'] ?? null), 'actor' => $actor]),
            default => __(':action by :actor.', ['action' => ucfirst($log->action), 'actor' => $actor]),
        };
    }

    protected function costSentence(AuditLog $log, string $actor): string
    {
        $head = fn (?array $values): string => __(OrderCost::HEADS[$values['cost_head'] ?? ''] ?? 'Cost');

        return match ($log->action) {
            'created' => __(':head of :amount recorded by :actor.', ['head' => $head($log->new_values), 'amount' => $this->money($log->new_values['amount'] ?? null), 'actor' => $actor]),
            'updated' => __(':head updated to :amount by :actor.', ['head' => $head($log->new_values), 'amount' => $this->money($log->new_values['amount'] ?? null), 'actor' => $actor]),
            'deleted' => __(':head of :amount removed by :actor.', ['head' => $head($log->old_values), 'amount' => $this->money($log->old_values['amount'] ?? null), 'actor' => $actor]),
            default => __(':action by :actor.', ['action' => ucfirst($log->action), 'actor' => $actor]),
        };
    }

    protected function money(mixed $amount): string
    {
        return MoneyFormatter::screenCurrency((float) $amount);
    }
}
