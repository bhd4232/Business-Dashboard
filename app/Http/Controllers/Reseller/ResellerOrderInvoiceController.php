<?php

namespace App\Http\Controllers\Reseller;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Services\CompanyContext;
use App\Services\CompanySettingsService;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;

/**
 * A reseller prints the invoice of one of their own orders. It is the same page staff print for the parcel, so it
 * carries the reseller's store name and logo, their own sale prices and none of the company's details
 * (Order::showsResellerBranding()). Only the order's own reseller, in the portal's company, can open it.
 */
class ResellerOrderInvoiceController extends Controller
{
    public function __invoke(string $order): View
    {
        $reseller = Auth::guard('customer')->user();
        $company = app(CompanyContext::class)->company();

        abort_unless($reseller instanceof Customer && $company !== null, 404);
        abort_unless($reseller->isApprovedReseller(), 403);

        // Looked up here, after the portal's domain chose the company (route model binding runs before that).
        $record = Order::query()
            ->where('company_id', $company->getKey())
            ->where('reseller_customer_id', $reseller->getKey())
            ->where('status', '!=', Order::STATUS_CANCELLED)
            ->with(['company', 'customer', 'reseller', 'items.product', 'latestCourierBooking.provider'])
            ->findOrFail($order);

        return view('orders.print', [
            'order' => $record,
            'company' => app(CompanySettingsService::class)->profile($company),
            'invoice' => app(CompanySettingsService::class)->invoice($company),
        ]);
    }
}
