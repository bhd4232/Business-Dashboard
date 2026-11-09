<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delete = Trash for the IMS records (owner answer 2026-11-07: "Trash for
 * everything"; docs/delete-and-trash-plan.md, phase T6d).
 *
 * Projects, investments, milestones, cost items, documents, security
 * instruments, witnesses, group members, drafts and reports are kept when
 * deleted and can be restored or deleted permanently. Unique indexes are left
 * as they are, so a row in Trash keeps its project code / sequence.
 */
return new class extends Migration
{
    private const TABLES = [
        'investment_projects',
        'investments',
        'project_milestones',
        'project_cost_items',
        'investment_documents',
        'investor_security_instruments',
        'investment_witnesses',
        'investor_group_members',
        'investor_drafts',
        'project_reports',
    ];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || Schema::hasColumn($table, 'deleted_at')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->softDeletes();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasColumn($table, 'deleted_at')) {
                continue;
            }

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropSoftDeletes();
            });
        }
    }
};
