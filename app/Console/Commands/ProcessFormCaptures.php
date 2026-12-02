<?php

namespace App\Console\Commands;

use App\Models\Company;
use App\Services\CompanyContext;
use App\Services\Crm\FormCaptureService;
use Illuminate\Console\Command;

class ProcessFormCaptures extends Command
{
    protected $signature = 'crm:process-form-captures';

    protected $description = 'Turn website forms nobody sent into "needs follow-up", alert staff, and delete old ones that are not leads';

    public function handle(CompanyContext $context, FormCaptureService $captures): int
    {
        Company::query()->where('is_active', true)->chunkById(50, function ($companies) use ($context, $captures): void {
            foreach ($companies as $company) {
                $context->set($company);

                try {
                    $captures->process($company);
                } finally {
                    $context->clear();
                }
            }
        });

        return self::SUCCESS;
    }
}
