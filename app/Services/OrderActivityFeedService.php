<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\CourierBooking;
use App\Models\Order;
use App\Models\OrderCost;
use App\Models\OrderPayment;
use App\Support\MoneyFormatter;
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
        $courier = $booking->provider?->name ?: 'Courier';
        $lastRaw = null;
        $entries = collect();

        foreach ($booking->statusLogs()->with('creator')->orderBy('created_at')->orderBy('id')->get() as $log) {
            $note = trim((string) $log->note);
            $raw = $this->rawCourierStatus($note);
            $isCheck = $raw !== null || $note === 'Updated by verified courier webhook.' || preg_match('/^Synced from /', $note) === 1;
            $changed = $log->from_status !== $log->to_status;
            $to = CourierBooking::STATUSES[$log->to_status] ?? $log->to_status;
            $tone = $this->courierTone($log->to_status);

            if ($changed) {
                $lastRaw = $raw ?? $lastRaw;
                $text = sprintf(
                    'Courier status changed from %s to %s%s%s.',
                    CourierBooking::STATUSES[$log->from_status] ?? ($log->from_status ?: 'Not booked'),
                    $to,
                    $raw !== null ? " ({$courier}: {$raw})" : '',
                    $log->creator ? ' by '.$log->creator->name : '',
                );
            } elseif ($isCheck) {
                // A check that found the same thing again says nothing new.
                if ($raw === null || ($lastRaw !== null && strcasecmp($lastRaw, $raw) === 0)) {
                    continue;
                }

                $lastRaw = $raw;
                $text = "{$courier} update: {$raw}.";
                $tone = 'info';
            } elseif (str_starts_with($note, 'Amount to collect changed')) {
                // The order's own audit line already says this.
                continue;
            } else {
                $text = $note !== '' ? "Courier: {$note}" : "Courier status noted: {$to}.";
                $tone = 'info';
            }

            $entries->push(['at' => $log->created_at, 'text' => $text, 'kind' => 'courier', 'tone' => $tone]);
        }

        return $entries;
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
        $actor = $log->user?->name ?? 'System';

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
            'created' => "Order created by {$actor}.",
            'viewed' => "Order viewed by {$actor}.",
            'printed' => "Order printed by {$actor}.",
            'deleted' => "Order deleted by {$actor}.",
            'courier_cod_changed' => sprintf(
                'Amount for the courier to collect changed from %s to %s by %s.',
                MoneyFormatter::number((float) ($log->old_values['cod_amount'] ?? 0)),
                MoneyFormatter::number((float) ($log->new_values['cod_amount'] ?? 0)),
                $actor,
            ),
            'short_shipment' => sprintf(
                'Order cut down to the pieces sent by %s (amount to collect now %s)%s.',
                $actor,
                MoneyFormatter::number((float) ($log->new_values['amount_to_collect'] ?? 0)),
                filled($log->new_values['note'] ?? null) ? ': '.$log->new_values['note'] : '',
            ),
            'reseller_order_paid_from_balance' => sprintf(
                'Order paid from the reseller\'s balance by %s (voucher %s: %s from the deposit, %s from earnings).',
                $actor,
                $log->new_values['voucher'] ?? '-',
                $this->money($log->new_values['from_deposit'] ?? 0),
                $this->money($log->new_values['from_earnings'] ?? 0),
            ),
            'reseller_order_cost_taken_from_balance' => sprintf(
                'Store cost taken from the reseller\'s balance by %s (voucher %s: %s from the deposit, %s from earnings).',
                $actor,
                $log->new_values['voucher'] ?? '-',
                $this->money($log->new_values['from_deposit'] ?? 0),
                $this->money($log->new_values['from_earnings'] ?? 0),
            ),
            'reseller_order_cost_changed_with_order' => sprintf(
                'The order was changed, so the store cost held from the reseller\'s balance changed too (voucher %s: deposit %s, earnings %s).',
                $log->new_values['voucher'] ?? '-',
                $this->money($log->new_values['deposit_change'] ?? 0),
                $this->money($log->new_values['earnings_change'] ?? 0),
            ),
            'updated' => match (true) {
                array_key_exists('status', $log->new_values ?? []) => sprintf(
                    'Order status changed to %s by %s.',
                    Order::STATUSES[$log->new_values['status']] ?? $log->new_values['status'],
                    $actor
                ),
                array_key_exists('delivery_status', $log->new_values ?? []) => sprintf(
                    'Delivery status changed to %s by %s.',
                    Order::DELIVERY_STATUSES[$log->new_values['delivery_status']] ?? $log->new_values['delivery_status'],
                    $actor
                ),
                default => "Order details updated by {$actor}.",
            },
            default => ucfirst($log->action)." by {$actor}.",
        };
    }

    protected function paymentSentence(AuditLog $log, string $actor): string
    {
        return match ($log->action) {
            'created' => sprintf('Payment of %s added by %s.', $this->money($log->new_values['amount'] ?? null), $actor),
            'updated' => sprintf('Payment updated to %s by %s.', $this->money($log->new_values['amount'] ?? null), $actor),
            'deleted' => sprintf('Payment of %s removed by %s.', $this->money($log->old_values['amount'] ?? null), $actor),
            default => ucfirst($log->action)." by {$actor}.",
        };
    }

    protected function costSentence(AuditLog $log, string $actor): string
    {
        $head = fn (?array $values): string => OrderCost::HEADS[$values['cost_head'] ?? ''] ?? 'Cost';

        return match ($log->action) {
            'created' => sprintf('%s of %s recorded by %s.', $head($log->new_values), $this->money($log->new_values['amount'] ?? null), $actor),
            'updated' => sprintf('%s updated to %s by %s.', $head($log->new_values), $this->money($log->new_values['amount'] ?? null), $actor),
            'deleted' => sprintf('%s of %s removed by %s.', $head($log->old_values), $this->money($log->old_values['amount'] ?? null), $actor),
            default => ucfirst($log->action)." by {$actor}.",
        };
    }

    protected function money(mixed $amount): string
    {
        return MoneyFormatter::currency((float) $amount);
    }
}
