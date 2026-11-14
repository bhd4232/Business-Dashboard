<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Audit SEC-02, step 2: one gateway invoice belongs to one payment. The code
 * already refuses a reused invoice; this index closes the race between two
 * requests. A live database that already holds a duplicate must not fail the
 * deploy, so the index is added only when no duplicate exists (otherwise it
 * is skipped and logged; fix the rows, then run the migration again).
 */
return new class extends Migration
{
    private const INDEX = 'storefront_payments_company_gateway_invoice_unique';

    public function up(): void
    {
        if (Schema::hasIndex('storefront_payments', self::INDEX)) {
            return;
        }

        $duplicates = DB::table('storefront_payments')
            ->select('company_id', 'gateway', 'invoice_id')
            ->whereNotNull('invoice_id')
            ->groupBy('company_id', 'gateway', 'invoice_id')
            ->havingRaw('count(*) > 1')
            ->count();

        if ($duplicates > 0) {
            Log::warning("storefront_payments: unique invoice index skipped, {$duplicates} invoice reference(s) are used by more than one payment.");

            return;
        }

        Schema::table('storefront_payments', function (Blueprint $table): void {
            $table->unique(['company_id', 'gateway', 'invoice_id'], self::INDEX);
        });
    }

    public function down(): void
    {
        if (Schema::hasIndex('storefront_payments', self::INDEX)) {
            Schema::table('storefront_payments', function (Blueprint $table): void {
                $table->dropUnique(self::INDEX);
            });
        }
    }
};
