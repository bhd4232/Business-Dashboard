<?php

namespace Tests\Concerns;

use App\Models\Company;
use App\Services\CompanyContext;
use Illuminate\Support\Facades\Schema;

/**
 * This test acts as a signed-in admin of the default company: the company the
 * app falls back to when a record has none. It chooses that company the way a
 * real request does, so the test also passes when a query with no company
 * chosen returns nothing (`COMPANY_SCOPE_FAIL_CLOSED`, audit SEC-18).
 *
 * Use it in a test that does not care about companies. A test about several
 * companies, or about an entry point that has no signed-in user (a webhook, a
 * job, a command), chooses its companies itself.
 */
trait InDefaultCompany
{
    protected function setUpInDefaultCompany(): void
    {
        if (Schema::hasTable('companies') && ($company = Company::defaultCompany())) {
            app(CompanyContext::class)->set($company);
        }
    }
}
