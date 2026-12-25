<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Where a team application came from, kept only as a keyed hash, so staff can see that a new member applied from the
 * same internet address as their leader (21_RESELLER_TEAM_REFERRAL_PLAN.md §9-10). Nothing is refused because of it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table): void {
            $table->string('referral_ip_hash', 64)->nullable()->after('referral_source');
        });

        Schema::table('reseller_team_applications', function (Blueprint $table): void {
            $table->string('ip_hash', 64)->nullable()->after('rules_text');
        });
    }

    public function down(): void
    {
        Schema::table('reseller_team_applications', function (Blueprint $table): void {
            $table->dropColumn('ip_hash');
        });

        Schema::table('customers', function (Blueprint $table): void {
            $table->dropColumn('referral_ip_hash');
        });
    }
};
