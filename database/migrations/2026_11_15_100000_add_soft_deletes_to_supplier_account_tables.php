<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delete = Trash (owner request 2026-11-01, docs/delete-and-trash-plan.md, phase T9):
 * supplier orders, goods receipts and supplier account entries are kept when deleted
 * and can be restored or deleted permanently from the Trash.
 *
 * The unique indexes (company + order / receipt number, company + external reference)
 * are unchanged, so a row in Trash still holds its number.
 */
return new class extends Migration
{
    private const TABLES = ['supplier_orders', 'purchase_receipts', 'supplier_account_adjustments'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->softDeletes();
                });
            }
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && Schema::hasColumn($table, 'deleted_at')) {
                Schema::table($table, function (Blueprint $blueprint): void {
                    $blueprint->dropSoftDeletes();
                });
            }
        }
    }
};
