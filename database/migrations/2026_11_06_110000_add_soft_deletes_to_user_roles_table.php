<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delete = Trash (owner request 2026-11-01, docs/delete-and-trash-plan.md, phase T7b):
 * a custom user role is kept when deleted. Its slug stays reserved, so a restore
 * can never collide with a role created in the meantime.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_roles') || Schema::hasColumn('user_roles', 'deleted_at')) {
            return;
        }

        Schema::table('user_roles', function (Blueprint $table): void {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('user_roles') || ! Schema::hasColumn('user_roles', 'deleted_at')) {
            return;
        }

        Schema::table('user_roles', function (Blueprint $table): void {
            $table->dropSoftDeletes();
        });
    }
};
