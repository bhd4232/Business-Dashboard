<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        foreach (['stock_movements', 'purchases', 'orders'] as $tableName) {
            if (! Schema::hasTable($tableName) || Schema::hasColumn($tableName, 'warehouse_id')) {
                continue;
            }

            Schema::table($tableName, function (Blueprint $table): void {
                $table->foreignId('warehouse_id')
                    ->nullable()
                    ->after('company_id')
                    ->constrained('warehouses')
                    ->nullOnDelete();
            });
        }

        $mainWarehouseId = function (?int $companyId): ?int {
            if (! $companyId) {
                return null;
            }

            return DB::table('warehouses')
                ->where('company_id', $companyId)
                ->orderByDesc('is_default')
                ->orderBy('id')
                ->value('id');
        };

        // Existing stock history belongs to the company's Main Warehouse; the
        // ledger is the only record of where it was, so nothing can be left
        // without a warehouse.
        if (Schema::hasTable('stock_movements') && Schema::hasColumn('stock_movements', 'warehouse_id')) {
            DB::table('stock_movements')
                ->whereNull('warehouse_id')
                ->orderBy('id')
                ->chunkById(500, function ($movements) use ($mainWarehouseId): void {
                    foreach ($movements as $movement) {
                        $companyId = $movement->company_id
                            ?? DB::table('products')->where('id', $movement->product_id)->value('company_id');

                        if ($warehouseId = $mainWarehouseId($companyId)) {
                            DB::table('stock_movements')
                                ->where('id', $movement->id)
                                ->update(['warehouse_id' => $warehouseId]);
                        }
                    }
                });
        }

        foreach (['purchases', 'orders'] as $tableName) {
            if (! Schema::hasTable($tableName) || ! Schema::hasColumn($tableName, 'warehouse_id')) {
                continue;
            }

            DB::table($tableName)
                ->whereNull('warehouse_id')
                ->orderBy('id')
                ->chunkById(500, function ($records) use ($mainWarehouseId, $tableName): void {
                    foreach ($records as $record) {
                        if ($warehouseId = $mainWarehouseId($record->company_id)) {
                            DB::table($tableName)
                                ->where('id', $record->id)
                                ->update(['warehouse_id' => $warehouseId]);
                        }
                    }
                });
        }
    }

    public function down(): void
    {
        foreach (['stock_movements', 'purchases', 'orders'] as $tableName) {
            if (Schema::hasTable($tableName) && Schema::hasColumn($tableName, 'warehouse_id')) {
                Schema::table($tableName, function (Blueprint $table): void {
                    $table->dropConstrainedForeignId('warehouse_id');
                });
            }
        }
    }
};
