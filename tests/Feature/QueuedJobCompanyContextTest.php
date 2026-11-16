<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Services\CompanyContext;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * A queued job chooses its own company and clears it when it ends. On a worker
 * nothing is lost; on the sync queue it runs inside the caller's request, so the
 * caller's company must be back when the job is done (audit SEC-18).
 */
class QueuedJobCompanyContextTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_job_on_the_sync_queue_leaves_the_callers_company_as_it_was(): void
    {
        $company = Company::defaultCompany();
        app(CompanyContext::class)->set($company);

        dispatch(new ClearsTheCompanyJob);

        $this->assertSame($company->getKey(), app(CompanyContext::class)->id());
    }

    public function test_it_also_puts_back_all_companies_and_a_cleared_context(): void
    {
        app(CompanyContext::class)->all();
        dispatch(new ClearsTheCompanyJob);
        $this->assertTrue(app(CompanyContext::class)->isAllCompanies());

        app(CompanyContext::class)->clear();
        dispatch(new ClearsTheCompanyJob);
        $this->assertFalse(app(CompanyContext::class)->isAllCompanies());
        $this->assertFalse(app(CompanyContext::class)->hasCompany());
    }
}

class ClearsTheCompanyJob implements ShouldQueue
{
    use Queueable;

    public function handle(CompanyContext $context): void
    {
        $context->set(Company::defaultCompany());
        $context->clear();
    }
}
