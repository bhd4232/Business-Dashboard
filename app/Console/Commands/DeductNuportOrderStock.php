<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\CompanyContext;
use App\Services\NuportHistoryStockService;
use Illuminate\Console\Command;

class DeductNuportOrderStock extends Command
{
    protected $signature = 'orders:deduct-nuport-stock
        {company : Company slug whose imported Nuport orders are taken out of stock}
        {--gross : Also deduct the pieces Nuport lists as cancelled, returned or damaged on delivered orders}
        {--skip= : SKUs, separated by commas, whose stock is already counted after the sales: leave them alone (replaces the list remembered from the app)}
        {--undo : Take back what this command deducted earlier (it finds its own movements, nothing else)}
        {--apply : Save the changes. Without it the command only previews and saves nothing}';

    protected $description = 'Take the pieces of orders imported from Nuport (history) out of stock, which the import itself never does';

    public function handle(NuportHistoryStockService $service, CompanyContext $context): int
    {
        $company = Company::query()->where('slug', $this->argument('company'))->first();

        if (! $company) {
            $this->error("Company '{$this->argument('company')}' not found.");

            return self::FAILURE;
        }

        $context->set($company);

        try {
            return $this->option('undo') ? $this->undo($service) : $this->deduct($service);
        } finally {
            $context->clear();
        }
    }

    private function deduct(NuportHistoryStockService $service): int
    {
        $gross = (bool) $this->option('gross');
        $dryRun = ! $this->option('apply');

        if ($this->option('skip') !== null) {
            $service->skipping((string) $this->option('skip'));
        }

        $report = $service->plan($gross);

        foreach ($service->summary($report, $dryRun) as $line) {
            $this->line($line);
        }

        if ($dryRun || $report['deduct_orders'] === 0) {
            return self::SUCCESS;
        }

        $done = $service->apply($gross);

        $this->info(__(':orders orders, :movements stock movements, :pieces pieces taken out of stock.', [
            'orders' => $done['orders'], 'movements' => $done['movements'], 'pieces' => $done['pieces'],
        ]));

        foreach ($done['failed'] as $orderId => $message) {
            $this->error(__('Order #:id was not changed: :message', ['id' => $orderId, 'message' => $message]));
        }

        return $done['failed'] === [] ? self::SUCCESS : self::FAILURE;
    }

    private function undo(NuportHistoryStockService $service): int
    {
        $plan = $service->undoPlan();

        if (! $this->option('apply')) {
            $this->line(__(':movements stock movements (:pieces pieces) made by this command would be taken back. Nothing was saved; add --apply.', [
                'movements' => $plan['movements'], 'pieces' => $plan['pieces'],
            ]));

            return self::SUCCESS;
        }

        $removed = $service->undo();
        $this->info(__(':movements stock movements (:pieces pieces) were taken back.', [
            'movements' => $removed['movements'], 'pieces' => $removed['pieces'],
        ]));

        return self::SUCCESS;
    }
}
