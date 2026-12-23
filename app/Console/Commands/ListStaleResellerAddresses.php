<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\Order;
use App\Services\CompanyContext;
use App\Support\LocalTime;
use Illuminate\Console\Command;

/**
 * Until 2026-12-23 a returning buyer's new address on a reseller order was not kept on the customer record, which is
 * the address a courier parcel is booked with. This lists the open reseller orders whose typed address (in the order's
 * note) is not the address on record, so staff can correct them before booking. It never changes anything.
 */
class ListStaleResellerAddresses extends Command
{
    protected $signature = 'reseller:check-addresses {--company= : Company id (default: every company)}';

    protected $description = 'List open reseller orders whose delivery address differs from the address the courier would get (changes nothing).';

    public function handle(CompanyContext $context): int
    {
        $rows = [];

        foreach (Company::withoutGlobalScopes()->when($this->option('company'), fn ($query, $id) => $query->whereKey($id))->orderBy('id')->get() as $company) {
            $context->set($company);

            Order::query()
                ->where('company_id', $company->getKey())
                ->whereNotNull('reseller_customer_id')
                ->where('note', 'like', '%Delivery address: %')
                ->whereNotIn('status', [Order::STATUS_COMPLETED, Order::STATUS_CANCELLED, Order::STATUS_RETURNED, Order::STATUS_REFUNDED])
                ->with(['customer', 'latestCourierBooking'])
                ->lazyById(200)
                ->each(function (Order $order) use ($company, &$rows): void {
                    $typed = preg_match('/^Delivery address: (.*)$/m', (string) $order->note, $found) === 1 ? trim($found[1]) : '';

                    if ($typed === '' || self::same($typed, (string) $order->customer?->address)) {
                        return;
                    }

                    $rows[] = [$company->name, $order->order_number, LocalTime::date($order->order_date), $order->status,
                        $order->latestCourierBooking?->status ?? 'not booked', $typed, (string) $order->customer?->address];
                });
        }

        $context->clear();

        if ($rows === []) {
            $this->info('Every open reseller order has the address that was typed on it.');

            return self::SUCCESS;
        }

        $this->table(['Company', 'Order', 'Date', 'Status', 'Courier', 'Address on the order', 'Address the courier would get'], $rows);
        $this->warn(count($rows).' order(s) to check. Correct the customer\'s address before booking the courier.');

        return self::SUCCESS;
    }

    /** The same address, whatever the spacing and letter case. */
    private static function same(string $a, string $b): bool
    {
        $plain = fn (string $address): string => mb_strtolower(trim((string) preg_replace('/\s+/u', ' ', $address)));

        return $plain($a) === $plain($b);
    }
}
