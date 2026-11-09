<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Delete = Trash (owner request 2026-11-01, docs/delete-and-trash-plan.md, phase T7a):
 * documentation articles, knowledge-base documents, Meta ad accounts and draft
 * agreement templates are kept when deleted and can be restored or deleted
 * permanently from the resource's Trash page.
 *
 * Unique indexes (article slug per category, agreement version per company and
 * kind) are left as they are on purpose: a row in Trash still holds its slug /
 * version, so a restore can never collide with something created in the meantime.
 */
return new class extends Migration
{
    private const TABLES = [
        'documentation_articles',
        'knowledge_documents',
        'agreement_templates',
        'meta_ad_accounts',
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
