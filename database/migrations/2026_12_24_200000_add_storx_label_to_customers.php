<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The reseller's store address on StorX ("<label>.storx.cc"): one per reseller, unique across all companies. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('customers', 'storx_label')) {
            Schema::table('customers', function (Blueprint $table): void {
                $table->string('storx_label', 40)->nullable()->unique();
            });
        }
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropUnique(['storx_label']);
            $table->dropColumn('storx_label');
        });
    }
};
