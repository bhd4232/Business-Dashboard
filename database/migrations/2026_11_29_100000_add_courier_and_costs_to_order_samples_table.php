<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A sample that goes by courier (owner request 2026-11-29): which courier, the parcel / tracking ID and link, who
        // pays the delivery charge, and the two order costs the record booked (the shop's delivery charge, and the cost
        // of the products that left stock), so editing or trashing the record can take them back.
        Schema::table('order_samples', function (Blueprint $table): void {
            $table->string('courier_name')->nullable()->after('taken_by');
            $table->string('tracking_id')->nullable()->after('courier_name');
            $table->string('tracking_link', 1000)->nullable()->after('tracking_id');
            $table->string('charge_paid_by', 20)->default('none')->after('tracking_link');
            $table->decimal('delivery_charge', 12, 2)->default(0)->after('charge_paid_by');
            $table->decimal('goods_cost', 12, 2)->default(0)->after('delivery_charge');
            $table->foreignId('delivery_cost_id')->nullable()->after('goods_cost')->constrained('order_costs', indexName: 'order_samples_delivery_cost_fk')->nullOnDelete();
            $table->foreignId('goods_cost_id')->nullable()->after('delivery_cost_id')->constrained('order_costs', indexName: 'order_samples_goods_cost_fk')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_samples', function (Blueprint $table): void {
            $table->dropConstrainedForeignId('delivery_cost_id');
            $table->dropConstrainedForeignId('goods_cost_id');
            $table->dropColumn(['courier_name', 'tracking_id', 'tracking_link', 'charge_paid_by', 'delivery_charge', 'goods_cost']);
        });
    }
};
