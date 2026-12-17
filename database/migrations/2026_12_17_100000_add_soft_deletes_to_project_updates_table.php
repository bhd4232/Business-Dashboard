<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A project update can be deleted now (owner 2026-12-17, from the app and the office): it goes to
 * Trash first, like every other record (docs/rules/delete-and-trash.md). Its photos stay with it,
 * so a restored update comes back whole.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('project_updates') || Schema::hasColumn('project_updates', 'deleted_at')) {
            return;
        }

        Schema::table('project_updates', function (Blueprint $table): void {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('project_updates') && Schema::hasColumn('project_updates', 'deleted_at')) {
            Schema::table('project_updates', function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }
    }
};
