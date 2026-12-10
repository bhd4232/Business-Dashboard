<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner request (2026-12-10): a reseller's store has its own About, Privacy policy and Contact pages, filled
        // with the reseller's own company details (never ZamZam's). The company can write the wording of the About
        // and Privacy pages once in Reseller Settings; left empty, built-in text is used.
        Schema::table('customers', function (Blueprint $table): void {
            foreach (['reseller_company_name' => 255, 'reseller_company_email' => 255, 'reseller_company_license' => 120] as $column => $length) {
                if (! Schema::hasColumn('customers', $column)) {
                    $table->string($column, $length)->nullable();
                }
            }

            if (! Schema::hasColumn('customers', 'reseller_company_address')) {
                $table->text('reseller_company_address')->nullable();
            }
        });

        Schema::table('storefront_settings', function (Blueprint $table): void {
            foreach (['reseller_page_about', 'reseller_page_privacy'] as $column) {
                if (! Schema::hasColumn('storefront_settings', $column)) {
                    $table->text($column)->nullable();
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            foreach (['reseller_company_name', 'reseller_company_email', 'reseller_company_license', 'reseller_company_address'] as $column) {
                if (Schema::hasColumn('customers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });

        Schema::table('storefront_settings', function (Blueprint $table): void {
            foreach (['reseller_page_about', 'reseller_page_privacy'] as $column) {
                if (Schema::hasColumn('storefront_settings', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
