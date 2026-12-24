<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The company's own terms for someone joining a leader's team; NULL shows the standard ones.
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->json('reseller_team_member_rules')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('storefront_settings', function (Blueprint $table): void {
            $table->dropColumn('reseller_team_member_rules');
        });
    }
};
