<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Quick sale & quotation on the app's Staff portal (owner 2026-12-27): each lithium battery carries its own QR code,
 * scanned per unit into the line it belongs to (UnitSerials). A quotation also gets its own note / terms line.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotation_items', function (Blueprint $table): void {
            $table->json('serial_numbers')->nullable()->after('subtotal');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->json('serial_numbers')->nullable()->after('subtotal');
        });

        Schema::table('quotations', function (Blueprint $table): void {
            $table->text('note')->nullable()->after('total_amount');
        });
    }

    public function down(): void
    {
        Schema::table('quotations', function (Blueprint $table): void {
            $table->dropColumn('note');
        });

        Schema::table('order_items', function (Blueprint $table): void {
            $table->dropColumn('serial_numbers');
        });

        Schema::table('quotation_items', function (Blueprint $table): void {
            $table->dropColumn('serial_numbers');
        });
    }
};
