<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The bank request letter of an import (owner 2026-12-13): the choices last used for this
 * purchase (LC or TT, the bank, its branch, account, margin, HS codes …), so the letter can be
 * made again and the next import's letter to the same bank starts filled in.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table): void {
            $table->json('bank_letter')->nullable()->after('payment_method_summary');
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table): void {
            $table->dropColumn('bank_letter');
        });
    }
};
