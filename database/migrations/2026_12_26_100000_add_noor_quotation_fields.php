<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Noor Solar quotations in the app's Staff portal (owner 2026-12-26,
 * docs/mobile-app/NOOR-SOLAR-PORTAL-PLAN.md §3):
 *
 * - a company switch that opens the quotation portal (nothing is switched on here);
 * - on a quotation: retail or wholesale pricing, who referred the customer, the
 *   customer details printed on the paper, required-by / payment / delivery terms,
 *   notes and when it was sent;
 * - on a line: a name, model and unit for a line that is not a catalogue product,
 *   so the product becomes optional.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('companies', function (Blueprint $table): void {
            if (! Schema::hasColumn('companies', 'quotation_portal_enabled')) {
                $table->boolean('quotation_portal_enabled')->default(false);
            }
        });

        Schema::table('quotations', function (Blueprint $table): void {
            if (! Schema::hasColumn('quotations', 'price_type')) {
                $table->string('price_type', 20)->default('retail');
                $table->string('referred_by', 190)->nullable();
                $table->string('customer_source', 40)->nullable();
                $table->string('customer_name')->nullable();
                $table->string('customer_phone', 40)->nullable();
                $table->string('customer_email')->nullable();
                $table->string('customer_company')->nullable();
                $table->text('customer_address')->nullable();
                $table->string('required_by', 120)->nullable();
                $table->string('payment_terms', 255)->nullable();
                $table->string('delivery_terms', 255)->nullable();
                $table->text('notes')->nullable();
                $table->timestamp('sent_at')->nullable();
                $table->index(['company_id', 'price_type'], 'quotations_company_price_type_index');
            }
        });

        Schema::table('quotation_items', function (Blueprint $table): void {
            if (! Schema::hasColumn('quotation_items', 'item_name')) {
                $table->string('item_name')->nullable();
                $table->string('model', 120)->nullable();
                $table->string('unit', 30)->nullable();
            }
        });

        Schema::table('quotation_items', function (Blueprint $table): void {
            $table->foreignId('product_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('quotation_items', function (Blueprint $table): void {
            if (Schema::hasColumn('quotation_items', 'item_name')) {
                $table->dropColumn(['item_name', 'model', 'unit']);
            }
        });

        Schema::table('quotations', function (Blueprint $table): void {
            if (Schema::hasColumn('quotations', 'price_type')) {
                $table->dropIndex('quotations_company_price_type_index');
                $table->dropColumn([
                    'price_type', 'referred_by', 'customer_source', 'customer_name', 'customer_phone', 'customer_email', 'customer_company',
                    'customer_address', 'required_by', 'payment_terms', 'delivery_terms', 'notes', 'sent_at',
                ]);
            }
        });

        Schema::table('companies', function (Blueprint $table): void {
            if (Schema::hasColumn('companies', 'quotation_portal_enabled')) {
                $table->dropColumn('quotation_portal_enabled');
            }
        });
    }
};
