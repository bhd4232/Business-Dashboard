<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('purchase_status_transitions', 'happened_on')) {
            return;
        }

        Schema::table('purchase_status_transitions', function (Blueprint $table): void {
            // The day the step really happened, as picked in the pop-up. Null on rows from before: they use created_at.
            $table->date('happened_on')->nullable()->after('to_status');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('purchase_status_transitions', 'happened_on')) {
            Schema::table('purchase_status_transitions', function (Blueprint $table): void {
                $table->dropColumn('happened_on');
            });
        }
    }
};
