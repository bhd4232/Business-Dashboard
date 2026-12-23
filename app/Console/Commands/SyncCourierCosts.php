<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\CourierBooking;
use App\Models\OrderCost;
use App\Services\CompanyContext;
use App\Services\CourierCostService;
use Illuminate\Console\Command;

/**
 * Puts the courier's delivery charge and COD charge on orders booked before 2026-12-17 (CourierCostService), so their
 * profit and the sales / profit reports include them. Read-only unless --apply is given. Safe to run again: a booking's
 * cost rows are rewritten, never added twice, an order where staff typed the cost by hand keeps theirs, and a parcel
 * keeps the rate it was first given (--refresh-rates takes today's rates instead, after a rate was typed wrong).
 *
 * The report says what would change and the totals before anything is written, so the money can be checked first.
 */
class SyncCourierCosts extends Command
{
    protected $signature = 'couriers:sync-costs
        {--apply : Write the costs (without it, only shows what would change)}
        {--refresh-rates : Recalculate with the courier rates of today, not the rate kept on each parcel}
        {--from= : Only bookings made on or after this date (YYYY-MM-DD)}';

    protected $description = 'Put the courier delivery charge and COD charge of past bookings on their orders (shows only, unless --apply).';

    public function handle(CompanyContext $context, CourierCostService $costs): int
    {
        $apply = (bool) $this->option('apply');
        $currentRates = (bool) $this->option('refresh-rates');
        $previous = $context->company();
        $changed = 0;
        $same = 0;
        $guessed = 0;
        $missing = [];
        $totals = [OrderCost::HEAD_COURIER_DELIVERY => [0, 0.0], OrderCost::HEAD_COD => [0, 0.0]];

        try {
            $query = CourierBooking::withoutGlobalScopes()->orderBy('company_id')->orderBy('id');

            if (filled($this->option('from'))) {
                $query->whereDate('created_at', '>=', (string) $this->option('from'));
            }

            foreach ($query->cursor() as $booking) {
                $company = Company::withoutGlobalScopes()->find($booking->company_id);

                if ($company === null) {
                    continue;
                }

                $context->set($company);
                $plan = $costs->plan($booking, $currentRates);

                if ($plan === null) {
                    continue;
                }

                $now = OrderCost::withoutGlobalScopes()->where('courier_booking_id', $booking->getKey())->pluck('amount', 'cost_head')
                    ->map(fn ($amount): float => round((float) $amount, 2))->all();
                $want = collect($plan['rows'])->map(fn (array $row): float => $row[0])->filter(fn (float $amount): bool => $amount > 0)->all();

                foreach ($want as $head => $amount) {
                    $totals[$head][0]++;
                    $totals[$head][1] += $amount;
                }

                if ($plan['rateMissing']) {
                    $missing[$booking->courier_provider_id] = ($missing[$booking->courier_provider_id] ?? 0) + 1;
                }

                if ($plan['zoneGuessed']) {
                    $guessed++;
                }

                ksort($now);
                ksort($want);

                if ($now == $want) {
                    $same++;
                } else {
                    $changed++;
                }

                // Also when the amounts are already right: the rate used is then kept on the parcel.
                if ($apply) {
                    $costs->sync($booking, $currentRates);
                }
            }
        } finally {
            $context->set($previous);
        }

        $this->line(sprintf(
            '%s %d booking(s); %d already right.',
            $apply ? 'Updated the courier costs of' : 'Would update the courier costs of (run again with --apply)',
            $changed,
            $same,
        ));
        $this->line(sprintf(
            '%s: delivery charge Tk %s on %d parcel(s), COD charge Tk %s on %d parcel(s).',
            $apply ? 'Now on the orders from courier bookings' : 'Would be on the orders from courier bookings',
            number_format($totals[OrderCost::HEAD_COURIER_DELIVERY][1], 2),
            $totals[OrderCost::HEAD_COURIER_DELIVERY][0],
            number_format($totals[OrderCost::HEAD_COD][1], 2),
            $totals[OrderCost::HEAD_COD][0],
        ));

        if ($guessed > 0) {
            $this->warn("{$guessed} parcel(s) have no delivery zone and none was found in the address: the \"Outside\" rate is used.");
        }

        if ($missing !== []) {
            $this->warn('Parcels with no delivery charge known (none from the courier and no rate on the provider), by provider id: '
                .collect($missing)->map(fn (int $count, int|string $provider): string => "#{$provider}: {$count}")->implode(', ')
                .'. Set "Courier charge to us" on those couriers, then run this again.');
        }

        return self::SUCCESS;
    }
}
