<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Guarded: MySQL cannot roll back a column added by a run that stopped half way.
        if (! Schema::hasColumn('courier_bookings', 'tracking_link')) {
            Schema::table('courier_bookings', function (Blueprint $table): void {
                // The public tracking page the courier's own API handed back (Steadfast's /tl/<token> address).
                $table->string('tracking_link', 500)->nullable()->after('tracking_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_bookings', 'tracking_link')) {
            Schema::table('courier_bookings', function (Blueprint $table): void {
                $table->dropColumn('tracking_link');
            });
        }
    }
};
