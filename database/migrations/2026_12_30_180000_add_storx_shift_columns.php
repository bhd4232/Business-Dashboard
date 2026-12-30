<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Moving existing resellers to StorX (owner 2026-12-30, `php artisan storx:shift-resellers`):
 *  - customers.storx_shifted_at: when the command gave this reseller their StorX address, so the move can be undone
 *    for exactly those rows and no others;
 *  - companies.storx_old_store_redirect: while on, the old store addresses of a reseller with a StorX address
 *    ("name.<company domain>", "<company domain>/store/<slug>") send a visitor on to "<label>.storx.cc" (308).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'storx_shifted_at')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->timestamp('storx_shifted_at')->nullable();
            });
        }

        if (! Schema::hasColumn('companies', 'storx_old_store_redirect')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->boolean('storx_old_store_redirect')->default(false);
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('customers', 'storx_shifted_at')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->dropColumn('storx_shifted_at');
            });
        }

        if (Schema::hasColumn('companies', 'storx_old_store_redirect')) {
            Schema::table('companies', function (Blueprint $table): void {
                $table->dropColumn('storx_old_store_redirect');
            });
        }
    }
};
