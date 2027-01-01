<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Buyers of a reseller's StorX store (owner 2027-01-01):
 *  - companies.storx_checkout_verification_enabled: while on, a store order needs an SMS code, one order per number per
 *    day is accepted, a buyer stays with the store they first bought from, and buyers have accounts. Off until the
 *    company has checked that its SMS really arrives;
 *  - storefront_customer_tokens.store_reseller_id: a login made on a reseller's store works on that store only;
 *  - reseller orders already placed get their own copy of the buyer's name and address (what they show today), so a
 *    later order typed with the same number cannot change them (Order::keepResellerBuyer() does new ones).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('companies', 'storx_checkout_verification_enabled')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->boolean('storx_checkout_verification_enabled')->default(false);
            });
        }

        if (! Schema::hasColumn('storefront_customer_tokens', 'store_reseller_id')) {
            Schema::table('storefront_customer_tokens', function (Blueprint $table): void {
                $table->unsignedBigInteger('store_reseller_id')->nullable();
            });
        }

        $this->keepBuyersOnResellerOrders();
    }

    private function keepBuyersOnResellerOrders(): void
    {
        DB::table('orders')
            ->whereNotNull('reseller_customer_id')
            ->whereNotNull('customer_id')
            ->where(fn ($query) => $query->whereNull('delivery_address')->orWhere('delivery_address', ''))
            ->select(['id', 'customer_id', 'customer_name'])
            ->chunkById(500, function ($orders): void {
                $buyers = DB::table('customers')->whereIn('id', $orders->pluck('customer_id')->unique())->get(['id', 'name', 'address'])->keyBy('id');

                foreach ($orders as $order) {
                    $buyer = $buyers->get($order->customer_id);

                    if (! $buyer || blank($buyer->address)) {
                        continue;
                    }

                    DB::table('orders')->where('id', $order->id)->update([
                        'delivery_address' => $buyer->address,
                        'customer_name' => filled($order->customer_name) ? $order->customer_name : $buyer->name,
                    ]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('companies', 'storx_checkout_verification_enabled')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->dropColumn('storx_checkout_verification_enabled');
            });
        }

        if (Schema::hasColumn('storefront_customer_tokens', 'store_reseller_id')) {
            // Without the column a store login would pass as a panel or website login.
            DB::table('storefront_customer_tokens')->whereNotNull('store_reseller_id')->delete();

            Schema::table('storefront_customer_tokens', function (Blueprint $table): void {
                $table->dropColumn('store_reseller_id');
            });
        }
    }
};
