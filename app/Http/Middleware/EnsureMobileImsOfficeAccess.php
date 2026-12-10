<?php

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\ImsOfficeCompanies;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Guards IMS-only mobile office routes so ERP staff without ims.office.access
 * (such as sales_staff and inventory_staff) cannot read or act on investment data.
 */
class EnsureMobileImsOfficeAccess
{
    public function __construct(
        protected ImsOfficeCompanies $officeCompanies,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->attributes->get('mobile_app_user');

        if (! $user instanceof User || $this->officeCompanies->for($user)->isEmpty()) {
            return response()->json([
                'ok' => false,
                'error' => 'no_permission',
                'message' => __('You do not have permission to open this.'),
            ], 403);
        }

        return $next($request);
    }
}
