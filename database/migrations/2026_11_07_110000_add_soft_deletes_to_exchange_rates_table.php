<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An exchange rate that is deleted goes to Trash first (owner answer 2026-11-07;
 * docs/delete-and-trash-plan.md, phase T8). The unique index on
 * (company, currency, rate_date) is left as it is, so a rate in Trash keeps its day.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('exchange_rates') || Schema::hasColumn('exchange_rates', 'deleted_at')) {
            return;
        }

        Schema::table('exchange_rates', function (Blueprint $table): void {
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        if (Schema::hasTable('exchange_rates') && Schema::hasColumn('exchange_rates', 'deleted_at')) {
            Schema::table('exchange_rates', function (Blueprint $table): void {
                $table->dropSoftDeletes();
            });
        }
    }
};
