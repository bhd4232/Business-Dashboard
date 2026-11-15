<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            // Both legs of one WarehouseTransferService transfer share this
            // UUID, so the transfer history page reads the pair as one row
            // without a separate transfer table.
            $table->uuid('transfer_group')->nullable()->after('reference_id');
            $table->index(['company_id', 'transfer_group'], 'stock_movements_company_transfer_group_index');
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->dropIndex('stock_movements_company_transfer_group_index');
            $table->dropColumn('transfer_group');
        });
    }
};
