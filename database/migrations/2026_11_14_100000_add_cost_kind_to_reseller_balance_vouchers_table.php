<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A voucher can also be for a cash-on-delivery reseller order whose store cost
 * (the reseller's price of the products plus the delivery charge) staff took
 * from the reseller's balance before the parcel was booked. That cost is
 * given back when the order is delivered, cancelled or returned.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('reseller_balance_vouchers', function (Blueprint $table): void {
            if (! Schema::hasColumn('reseller_balance_vouchers', 'is_cod')) {
                $table->boolean('is_cod')->default(false)->after('order_id');
            }

            if (! Schema::hasColumn('reseller_balance_vouchers', 'deposit_returned')) {
                $table->decimal('deposit_returned', 12, 2)->default(0)->after('from_earnings');
            }
        });
    }

    public function down(): void
    {
        Schema::table('reseller_balance_vouchers', function (Blueprint $table): void {
            $table->dropColumn(['is_cod', 'deposit_returned']);
        });
    }
};
