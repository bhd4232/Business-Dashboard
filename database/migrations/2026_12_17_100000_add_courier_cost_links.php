<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Courier costs on the order (owner report 2026-12-17): the courier's delivery charge and its COD charge are kept as
 * order costs, so the order's profit and the sales / profit reports include them.
 * - courier_bookings.courier_charge: the delivery charge the courier itself reported (Steadfast webhook
 *   `delivery_charge`, Pathao's `delivery_fee` on booking). `delivery_cost` stays the rate from the courier settings.
 * - order_costs.courier_booking_id: the cost rows kept up to date from a booking (never typed by staff).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('courier_bookings', function (Blueprint $table): void {
            $table->decimal('courier_charge', 12, 2)->nullable()->after('delivery_cost');
        });

        Schema::table('order_costs', function (Blueprint $table): void {
            $table->foreignId('courier_booking_id')->nullable()->after('order_id')
                ->constrained('courier_bookings', indexName: 'order_costs_courier_booking_fk')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('order_costs', function (Blueprint $table): void {
            $table->dropForeign('order_costs_courier_booking_fk');
            $table->dropColumn('courier_booking_id');
        });

        Schema::table('courier_bookings', function (Blueprint $table): void {
            $table->dropColumn('courier_charge');
        });
    }
};
