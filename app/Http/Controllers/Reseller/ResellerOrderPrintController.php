<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * A reseller prints the invoice of one of their own orders (Phase 1).
 * Only the order's own approved reseller, in the portal's company, can
 * open it; anything else is a 404 so another reseller's order cannot
 * even be probed. Reuses the admin invoice view, which is already
 * reseller-safe (own sale rate and branding, no cost/base price).
 */
class ResellerOrderPrintController extends Controller
{
    public function __invoke(Request $request, string $order): View
    {
        $reseller = Auth::guard('customer')->user();

        $company = app(CompanyContext::class)->company();

        // Phase 3: the owner, or an active staff login of that owner.
        $acting = $reseller instanceof Customer ? $reseller->actingReseller() : null;

        abort_unless($acting !== null && $company !== null, 404);

        // Looked up here, after the portal's domain chose the company:
        // route model binding runs before that (same as the voucher PDF).
        $order = Order::query()->where('company_id', $company->getKey())->findOrFail($order);

        abort_unless((int) $order->reseller_customer_id === (int) $acting->getKey(), 404);

        return view('orders.print', [
            'order' => $order->load(['company', 'customer', 'items.product', 'latestCourierBooking.provider']),
            'company' => app(CompanySettingsService::class)->profile($order->company),
            'invoice' => app(CompanySettingsService::class)->invoice($order->company),
        ]);
    }
}
