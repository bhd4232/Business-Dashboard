<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Off by default: a person switches the weekly AI look on for each ad account.
        Schema::table('meta_ad_accounts', function (Blueprint $table) {
            $table->boolean('ai_weekly_review')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('meta_ad_accounts', function (Blueprint $table) {
            $table->dropColumn('ai_weekly_review');
        });
    }
};
