<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Models\ResellerPayoutRequest;
use App\Services\CompanyContext;
use App\Services\ResellerPayoutService;
use App\Support\MoneyFormatter;
use Illuminate\Console\Command;

/**
 * Owner request 2026-11-20: a withdrawal request now makes its payout voucher the moment it is asked. The requests
 * that were made before that (still waiting, with no voucher) get theirs here. It only lists them unless --apply is
 * given; a request that has a voucher, or is already paid or rejected, is never touched.
 */
class OpenResellerPayoutVouchers extends Command
{
    protected $signature = 'reseller:open-payout-vouchers
        {--company= : Company id (default: every company)}
        {--apply : Make the vouchers (without it nothing is changed)}';

    protected $description = 'Make the payout voucher of every waiting reseller withdrawal request that has none -- lists them first, makes them only with --apply.';

    public function handle(ResellerPayoutService $payouts, CompanyContext $context): int
    {
        $apply = (bool) $this->option('apply');
        $companies = Company::withoutGlobalScopes()
            ->when($this->option('company'), fn ($query, $id) => $query->whereKey($id))
            ->orderBy('id')
            ->get();

        if ($companies->isEmpty()) {
            $this->error('No company found.');

            return self::FAILURE;
        }

        $rows = [];
        $failed = 0;

        foreach ($companies as $company) {
            $context->set($company);

            $requests = ResellerPayoutRequest::withoutGlobalScopes()
                ->with('reseller')
                ->where('company_id', $company->getKey())
                ->whereNull('voucher_id')
                ->whereIn('status', [ResellerPayoutRequest::STATUS_REQUESTED, ResellerPayoutRequest::STATUS_APPROVED])
                ->orderBy('id')
                ->get();

            if ($requests->isEmpty()) {
                continue;
            }

            $payer = $payouts->payer((int) $company->getKey());

            if (! $payer) {
                $this->warn("{$company->name}: {$requests->count()} waiting request(s) but nobody can pay them. Choose who pays the withdrawals in Reseller Settings (that person needs the voucher approval right), then run this again.");
                $failed += $requests->count();

                continue;
            }

            foreach ($requests as $request) {
                $voucher = $apply ? $payouts->openVoucher($request) : null;

                if ($apply && ! $voucher) {
                    $failed++;
                }

                $rows[] = [
                    $company->name,
                    '#'.$request->getKey(),
                    $request->reseller?->business_name ?: $request->reseller?->name,
                    MoneyFormatter::number((float) $request->amount),
                    $request->method.' '.$request->account_details,
                    $request->status,
                    $apply ? ($voucher?->voucher_number ?? 'FAILED') : 'would be made for '.$payer->name,
                ];
            }
        }

        $context->set(null);

        if ($rows === []) {
            if ($failed === 0) {
                $this->info('Every waiting withdrawal request already has its voucher.');
            }

            return $failed === 0 ? self::SUCCESS : self::FAILURE;
        }

        $this->table(['Company', 'Request', 'Reseller', 'Amount', 'Send to', 'Status', 'Voucher'], $rows);
        $this->line($apply
            ? 'Done. Each voucher waits in the payer\'s Vouchers list; approving it marks the request paid.'
            : 'Nothing was changed. Run again with --apply to make these vouchers.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
