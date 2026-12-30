<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The StorX address a reseller had before the store corrected it, so old links lead to the new one. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'storx_previous_label')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->string('storx_previous_label', 40)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropUnique(['storx_previous_label']);
            $table->dropColumn('storx_previous_label');
        });
    }
};
