<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            // Phase 2: the reseller's own browser tracking IDs, shown only
            // inside that reseller's store. IDs only -- no CAPI token or
            // other credential is stored.
            if (! Schema::hasColumn('customers', 'reseller_ga_measurement_id')) {
                $table->string('reseller_ga_measurement_id', 20)->nullable()->after('reseller_facebook');
            }

            if (! Schema::hasColumn('customers', 'reseller_meta_pixel_id')) {
                $table->string('reseller_meta_pixel_id', 20)->nullable()->after('reseller_ga_measurement_id');
            }
        });
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            foreach (['reseller_meta_pixel_id', 'reseller_ga_measurement_id'] as $column) {
                if (Schema::hasColumn('customers', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
