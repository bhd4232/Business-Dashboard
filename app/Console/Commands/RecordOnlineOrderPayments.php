<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Order;
use App\Models\OrderPayment;
use App\Models\StorefrontPayment;
use App\Services\CompanyContext;
use App\Services\StorefrontOrderPlacementService;
use App\Services\StorefrontPaymentService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Repairs website orders paid online before 2026-12-16 (audit 2026-12-17). Those orders got the online advance or full
 * payment only in `orders.paid_amount`, with no row in the Payments History. The paid amount is recalculated from the
 * history whenever a payment is added, edited or removed, so the online money then vanished and the due (and what the
 * courier collects) went up by it.
 *
 * Read-only unless --apply is given. A row is added only when the order's paid amount is higher than its Payments
 * History by exactly the online amount, so nothing is counted twice and the order's paid / due amounts do not move.
 * Every other order with an online payment missing from its history is listed for a person to check, and left as it is.
 */
class RecordOnlineOrderPayments extends Command
{
    protected $signature = 'orders:record-online-payments
        {--apply : Write the missing Payments History rows (without it, only shows what would be done)}';

    protected $description = 'Add the missing Payments History row of website orders paid online before 2026-12-16 (shows only, unless --apply).';

    public function handle(CompanyContext $context): int
    {
        $apply = (bool) $this->option('apply');
        $previous = $context->company();
        $rows = [];
        $counts = ['added' => 0, 'would_add' => 0, 'check' => 0, 'already' => 0];

        try {
            $payments = StorefrontPayment::withoutGlobalScopes()
                ->whereIn('purpose', [StorefrontPayment::PURPOSE_CHECKOUT_ADVANCE, StorefrontPayment::PURPOSE_NEW_CUSTOMER_DELIVERY])
                ->where('status', StorefrontPayment::STATUS_COMPLETED)
                ->whereNotNull('order_id')
                ->orderBy('company_id')
                ->orderBy('id')
                ->get();

            foreach ($payments as $payment) {
                $company = Company::withoutGlobalScopes()->find($payment->company_id);

                if ($company === null) {
                    continue;
                }

                // One company at a time, as every other command does.
                $context->set($company);

                [$result, $row] = $this->repair($payment, $apply);
                $counts[$result]++;

                if ($row !== null) {
                    $rows[] = $row;
                }
            }
            // Manual website payments (Send Money, merchant QR, bank) that staff verified before 2026-12-17: the Verify
            // button only marked them, nothing went into the order. Whether staff typed them in by hand is not known,
            // so they are only listed, never added.
            $manual = StorefrontPayment::withoutGlobalScopes()
                ->whereIn('gateway', StorefrontPaymentService::MANUAL_GATEWAYS)
                ->where('purpose', '!=', StorefrontPayment::PURPOSE_RESELLER_ADVANCE)
                ->where('status', StorefrontPayment::STATUS_COMPLETED)
                ->whereNotNull('order_id')
                ->orderBy('id')
                ->get();

            foreach ($manual as $payment) {
                $marker = StorefrontOrderPlacementService::paymentMarker($payment);
                $order = Order::withoutGlobalScopes()->withTrashed()->find($payment->order_id);

                if ($order === null || OrderPayment::withoutGlobalScopes()->where('order_id', $order->getKey())->where('note', 'like', '%'.$marker.'%')->exists()) {
                    continue;
                }

                $counts['check']++;
                $history = round((float) OrderPayment::withoutGlobalScopes()->where('order_id', $order->getKey())->sum('amount'), 2);
                $rows[] = $this->row('Manual payment verified before the fix: check by hand', $payment, $order, $history);
            }
        } finally {
            $context->set($previous);
        }

        if ($rows !== []) {
            $this->table(['Result', 'Company', 'Order', 'Online payment', 'Paid amount', 'Payments History', 'Due'], $rows);
        }

        $this->line(sprintf(
            '%s %d, already in the history %d, to check by hand %d.',
            $apply ? 'Added' : 'Would add (run again with --apply)',
            $apply ? $counts['added'] : $counts['would_add'],
            $counts['already'],
            $counts['check'],
        ));

        return self::SUCCESS;
    }

    /**
     * @return array{0: 'added'|'would_add'|'check'|'already', 1: list<string>|null}
     */
    protected function repair(StorefrontPayment $payment, bool $apply): array
    {
        return DB::transaction(function () use ($payment, $apply): array {
            $order = Order::withoutGlobalScopes()->withTrashed()->lockForUpdate()->find($payment->order_id);

            if ($order === null) {
                return ['check', $this->row('Order not found', $payment, null)];
            }

            $marker = StorefrontOrderPlacementService::paymentMarker($payment);

            if (OrderPayment::withoutGlobalScopes()->where('order_id', $order->getKey())->where('note', 'like', '%'.$marker.'%')->exists()) {
                return ['already', null];
            }

            if ($order->trashed()) {
                return ['check', $this->row('Order is in Trash', $payment, $order)];
            }

            $expected = StorefrontOrderPlacementService::onlinePaymentRow($order, $payment);
            $history = round((float) OrderPayment::withoutGlobalScopes()->where('order_id', $order->getKey())->sum('amount'), 2);
            $gap = round((float) $order->paid_amount - $history, 2);

            // Only the exact case is repaired: the paid amount still holds the online money and the history does not.
            // Anything else (staff already typed it in, a later payment already dropped it, a different amount) is a
            // question for a person, never a guess.
            if ($expected['amount'] <= 0 || abs($gap - (float) $expected['amount']) > 0.01) {
                return ['check', $this->row('Check by hand', $payment, $order, $history)];
            }

            if (! $apply) {
                return ['would_add', $this->row('Would add', $payment, $order, $history)];
            }

            OrderPayment::query()->create($expected + [
                'paid_at' => $order->order_date?->toDateString() ?? $payment->created_at?->toDateString(),
            ]);

            return ['added', $this->row('Added', $payment, $order->fresh(), $history + (float) $expected['amount'])];
        });
    }

    /** @return list<string> */
    protected function row(string $result, StorefrontPayment $payment, ?Order $order, ?float $history = null): array
    {
        return [
            $result,
            (string) $payment->company_id,
            $order ? (string) ($order->order_number ?: $order->getKey()) : '#'.$payment->order_id,
            number_format((float) $payment->amount, 2, '.', ''),
            $order ? number_format((float) $order->paid_amount, 2, '.', '') : '-',
            $history !== null ? number_format($history, 2, '.', '') : '-',
            $order ? number_format((float) $order->due_amount, 2, '.', '') : '-',
        ];
    }
}
