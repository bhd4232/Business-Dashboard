<?php

namespace App\Filament\Reseller\Concerns;

use App\Models\Customer;
use Filament\Facades\Filament;

/**
 * A portal widget answers only an approved reseller, on every request (it polls on its own). A rejected or
 * pending applicant can be signed in (they see their status on the Dashboard), and someone rejected while the
 * page is open stops getting figures at once, like the pages that use ForApprovedResellers.
 */
trait GuardsApprovedResellerWidget
{
    public function bootGuardsApprovedResellerWidget(): void
    {
        $reseller = Filament::auth()->user();

        abort_unless($reseller instanceof Customer && $reseller->isApprovedReseller(), 403);
    }
}
