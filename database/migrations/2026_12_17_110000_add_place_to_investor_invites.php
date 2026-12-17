<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner 2026-12-17: an invite made in the app names the group or project the investor is invited to.
        // The money is added once they have joined (the app's investor page offers it); empty = not named.
        Schema::table('investor_invites', function (Blueprint $table): void {
            if (! Schema::hasColumn('investor_invites', 'group_id')) {
                $table->foreignId('group_id')->nullable()->after('name')->constrained('investor_groups', indexName: 'investor_invites_group_id_foreign')->nullOnDelete();
            }

            if (! Schema::hasColumn('investor_invites', 'project_id')) {
                $table->foreignId('project_id')->nullable()->after('group_id')->constrained('investment_projects', indexName: 'investor_invites_project_id_foreign')->nullOnDelete();
            }
        });
    }

    public function down(): void
    {
        Schema::table('investor_invites', function (Blueprint $table): void {
            if (Schema::hasColumn('investor_invites', 'project_id')) {
                $table->dropConstrainedForeignId('project_id');
            }

            if (Schema::hasColumn('investor_invites', 'group_id')) {
                $table->dropConstrainedForeignId('group_id');
            }
        });
    }
};
