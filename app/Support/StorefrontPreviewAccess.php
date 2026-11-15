<?php

namespace App\Support;

use App\Models\Company;

/**
 * The /storefront/{slug}/... preview routes are for staff looking at their
 * own company's shop before (or beside) the live domain. Outside local and
 * testing they need a signed-in staff member who can access that company;
 * everyone else gets a 404, the same answer as a slug that does not exist.
 */
class StorefrontPreviewAccess
{
    public static function authorize(Company $company): void
    {
        $user = auth('web')->user();

        if ($user === null) {
            abort_unless(app()->environment(['local', 'testing']), 404);

            return;
        }

        abort_unless($user->canAccessCompany($company->getKey()), 404);
    }
}
