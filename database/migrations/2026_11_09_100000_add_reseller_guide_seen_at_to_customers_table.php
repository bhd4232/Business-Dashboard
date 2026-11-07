<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            // When the reseller answered the welcome pop-up with the one-minute portal video
            // (watched it or chose "Skip for now"). NULL = the pop-up is still to be shown.
            $table->timestamp('reseller_guide_seen_at')->nullable();
        });

        // Resellers who were already using the portal are not greeted as new: their pages simply gain the Guide button.
        DB::table('customers')->where('reseller_status', 'approved')->update(['reseller_guide_seen_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('reseller_guide_seen_at');
        });
    }
};
