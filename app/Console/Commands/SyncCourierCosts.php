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
 * cost rows are rewritten, never added twice, and an order where staff typed the cost by hand keeps theirs.
 */
class SyncCourierCosts extends Command
{
    protected $signature = 'couriers:sync-costs
        {--apply : Write the costs (without it, only shows what would change)}
        {--from= : Only bookings made on or after this date (YYYY-MM-DD)}';

    protected $description = 'Put the courier delivery charge and COD charge of past bookings on their orders (shows only, unless --apply).';

    public function handle(CompanyContext $context, CourierCostService $costs): int
    {
        $apply = (bool) $this->option('apply');
        $previous = $context->company();
        $changed = 0;
        $same = 0;
        $missing = [];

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
                $plan = $costs->plan($booking);

                if ($plan === null) {
                    continue;
                }

                $now = OrderCost::withoutGlobalScopes()->where('courier_booking_id', $booking->getKey())->pluck('amount', 'cost_head')
                    ->map(fn ($amount): float => round((float) $amount, 2))->all();
                $want = collect($plan['rows'])->map(fn (array $row): float => $row[0])->filter(fn (float $amount): bool => $amount > 0)->all();

                if ($want === [] && $now === []) {
                    $missing[$booking->courier_provider_id] = ($missing[$booking->courier_provider_id] ?? 0) + 1;
                }

                ksort($now);
                ksort($want);

                if ($now == $want) {
                    $same++;

                    continue;
                }

                $changed++;

                if ($apply) {
                    $costs->sync($booking);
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

        if ($missing !== []) {
            $this->warn('Bookings with no courier cost known (no charge from the courier and no rates on the provider), by provider id: '
                .collect($missing)->map(fn (int $count, int|string $provider): string => "#{$provider}: {$count}")->implode(', ')
                .'. Set "Courier charge to us" and the COD percent on those couriers, then run this again.');
        }

        return self::SUCCESS;
    }
}
