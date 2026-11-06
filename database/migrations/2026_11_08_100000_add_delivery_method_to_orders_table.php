<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How an order reaches the customer (owner request 2026-11-06): a courier parcel (everything until now), an instant
 * rider (Pathao Parcel, Lalamove, Uber Parcel...) or collected from the office. Every order that already exists is a
 * courier order. `entered_at` is a backend-only log of the moment the order was really entered in the system: the
 * Sale Date can be set to any day, so it cannot tell when a record was made.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->string('delivery_method', 16)->default('courier')->after('delivery_status');
            $table->string('instant_service', 40)->nullable()->after('delivery_method');
            $table->string('delivery_reference', 191)->nullable()->after('instant_service');
            $table->timestamp('handed_over_at')->nullable()->after('delivery_reference');
            $table->timestamp('entered_at')->nullable()->after('handed_over_at');

            $table->index(['company_id', 'delivery_method'], 'orders_company_delivery_method_idx');
        });

        // Orders made before this change were entered when their row was created.
        DB::table('orders')->whereNull('entered_at')->update(['entered_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('orders', function (Blueprint $table): void {
            $table->dropIndex('orders_company_delivery_method_idx');
            $table->dropColumn(['delivery_method', 'instant_service', 'delivery_reference', 'handed_over_at', 'entered_at']);
        });
    }
};
