<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delete = Trash for the finance records (owner request 2026-11-01, rule of
 * 2026-11-06: a record linked to other modules or to transactions is never
 * deleted, a warning says so; docs/delete-and-trash-plan.md, phase T6a).
 *
 * Accounts, expense categories, customer payments and supplier payments are kept
 * when deleted and can be restored or deleted permanently from the resource's
 * Trash page. A payment's money movement is reversed when it goes to Trash and
 * put back on Restore (as for expenses). Unique indexes are left as they are.
 */
return new class extends Migration
{
    private const TABLES = [
        'accounts',
        'expense_categories',
        'customer_payments',
        'supplier_payments',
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
