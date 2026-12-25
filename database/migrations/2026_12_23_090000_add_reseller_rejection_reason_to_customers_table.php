<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Why a reseller application was turned down, in its own column: a rejected applicant can now sign in and read it
 * (owner decision 2026-12-23). `reseller_note` also holds the applicant's own note and staff notes, so it is never
 * shown to the applicant, and nothing is copied from it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->text('reseller_rejection_reason')->nullable()->after('reseller_note');
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('reseller_rejection_reason');
        });
    }
};
