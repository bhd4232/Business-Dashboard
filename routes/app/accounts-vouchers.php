<?php

use App\Http\Controllers\Api\MobileApp\OfficeAccountsVouchersController;
use Illuminate\Support\Facades\Route;

/*
 * Accounts Center phase 3 (docs/mobile-app/ACCOUNTS-PLAN.md): the waiting vouchers and the web's
 * Verify / Approve / Reject. Loaded inside the app's office group (prefix api/v1/app/office,
 * AuthenticateMobileApp:office) by routes/api.php.
 */
Route::get('accounts/{company}/vouchers', [OfficeAccountsVouchersController::class, 'index'])->whereNumber('company');
Route::post('accounts/{company}/vouchers/{voucher}/verify', [OfficeAccountsVouchersController::class, 'verify'])->whereNumber(['company', 'voucher'])->middleware('throttle:30,1');
Route::post('accounts/{company}/vouchers/{voucher}/approve', [OfficeAccountsVouchersController::class, 'approve'])->whereNumber(['company', 'voucher'])->middleware('throttle:30,1');
Route::post('accounts/{company}/vouchers/{voucher}/reject', [OfficeAccountsVouchersController::class, 'reject'])->whereNumber(['company', 'voucher'])->middleware('throttle:30,1');

// "Money came in" (ERP audit A3): the web's credit voucher, waiting for Verify and Approve like any other.
Route::get('accounts/{company}/money-in/customers', [OfficeAccountsVouchersController::class, 'moneyInCustomers'])->whereNumber('company');
Route::get('accounts/{company}/money-in/customers/{customer}/invoices', [OfficeAccountsVouchersController::class, 'moneyInInvoices'])->whereNumber(['company', 'customer']);
Route::post('accounts/{company}/money-in', [OfficeAccountsVouchersController::class, 'moneyIn'])->whereNumber('company')->middleware('throttle:30,1');
