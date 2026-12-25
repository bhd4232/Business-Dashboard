<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Services\CompanyContext;
use App\Services\ResellerReferralService;
use App\Support\ModuleGuard;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/**
 * A team leader's link (/portal/join/<code>): remembers the code for the application form and opens it. A code that is
 * not a leader's opens the same form with nothing remembered and nothing said.
 */
class ResellerJoinController extends Controller
{
    public static function routes(): void
    {
        Route::get('/join/{code}', self::class)->middleware('throttle:30,1')->name('join');
    }

    public function __invoke(Request $request, ResellerReferralService $referrals, string $code): RedirectResponse
    {
        ModuleGuard::run('reseller-portal.join', function () use ($request, $referrals, $code): void {
            $company = app(CompanyContext::class)->company();
            $leader = $referrals->leaderFor($company, $code);

            if ($company && $leader) {
                $referrals->remember($company, $leader);
                $referrals->recordVisit($request, $leader);
            }
        }, null);

        return redirect()->to((string) Filament::getPanel('reseller')->getRegistrationUrl());
    }
}
