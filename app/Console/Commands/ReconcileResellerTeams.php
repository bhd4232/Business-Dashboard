<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\CompanyContext;
use App\Services\ResellerStaffAlertService;
use App\Services\ResellerTeamReconcileService;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Runs every night with --alert: tells the super admins when a team leader's ledger does not agree with the orders,
 * once for the same list of differences. By hand it prints them; --fix books again what can be booked again.
 */
class ReconcileResellerTeams extends Command
{
    protected $signature = 'reseller:team-reconcile
        {--company= : Company id (default: every company)}
        {--fix : Book the running, returned and cancelled orders again (without it nothing is changed)}
        {--alert : Tell the super admins about new differences}';

    protected $description = 'Compare the team leaders\' shares with the orders they come from (changes nothing without --fix).';

    public function handle(CompanyContext $context, ResellerTeamReconcileService $reconcile): int
    {
        $rows = [];

        foreach (Company::withoutGlobalScopes()->when($this->option('company'), fn ($query, $id) => $query->whereKey($id))->orderBy('id')->get() as $company) {
            $context->set($company);

            if ($this->option('fix') && ($fixed = $reconcile->fix($company)) > 0) {
                $this->info("{$company->name}: {$fixed} order(s) booked again.");
            }

            $problems = $reconcile->check($company);

            if ($this->option('alert')) {
                $this->alertAbout($company, $problems);
            }

            foreach ($problems as $problem) {
                $rows[] = [$company->name, $problem['order_number'], $problem['problem'], $problem['fixable'] ? 'yes' : 'no, check by hand'];
            }
        }

        $context->clear();

        if ($rows === []) {
            $this->info('Every team leader\'s share agrees with its order.');

            return self::SUCCESS;
        }

        $this->table(['Company', 'Order', 'Difference', 'Can be booked again (--fix)'], $rows);
        $this->warn(count($rows).' difference(s).');

        return self::SUCCESS;
    }

    /** @param  Collection<int, array{order_id: int, order_number: string, problem: string, fixable: bool}>  $problems */
    protected function alertAbout(Company $company, Collection $problems): void
    {
        $key = 'reseller-team-reconcile:'.$company->getKey();

        if ($problems->isEmpty()) {
            Cache::forget($key);

            return;
        }

        $list = md5($problems->toJson());

        if (Cache::get($key) === $list) {
            return;
        }

        app(ResellerStaffAlertService::class)->teamMismatch($company, $problems->count(), $problems->first()['order_number']);
        Cache::forever($key, $list);
    }
}
