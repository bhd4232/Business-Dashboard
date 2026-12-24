<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** How many cartons a booked parcel was handed over in (owner request 2026-12-24): printed as "Lot 2/3" stickers. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('courier_bookings', 'lot_count')) {
            Schema::table('courier_bookings', fn (Blueprint $table) => $table->unsignedSmallInteger('lot_count')->default(1));
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('courier_bookings', 'lot_count')) {
            Schema::table('courier_bookings', fn (Blueprint $table) => $table->dropColumn('lot_count'));
        }
    }
};
