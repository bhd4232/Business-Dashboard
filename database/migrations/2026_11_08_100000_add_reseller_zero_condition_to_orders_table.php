<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            // A reseller order the reseller's customer already paid for: the
            // reseller pays the store's price plus the delivery charge in
            // advance and the store's courier delivers it with nothing to collect.
            $table->boolean('reseller_zero_condition')->default(false)->after('reseller_own_courier');
        });
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropColumn('reseller_zero_condition');
        });
    }
};
