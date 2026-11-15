<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('product_variant_warehouse_stocks')) {
            Schema::create('product_variant_warehouse_stocks', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_variant_id')->constrained()->cascadeOnDelete();
                $table->foreignId('warehouse_id')->constrained()->cascadeOnDelete();
                $table->integer('stock')->default(0);
                $table->timestamps();

                $table->unique(['product_variant_id', 'warehouse_id'], 'variant_warehouse_stock_unique');
                $table->index(['company_id', 'warehouse_id'], 'variant_warehouse_company_index');
            });
        }

        // Variations are a live counter, so their current count is the only
        // truth we have; it starts in the company's Main Warehouse.
        if (Schema::hasTable('product_variants')) {
            DB::table('product_variants')
                ->select(['id', 'company_id', 'stock'])
                ->orderBy('id')
                ->chunkById(500, function ($variants): void {
                    foreach ($variants as $variant) {
                        $warehouseId = DB::table('warehouses')
                            ->where('company_id', $variant->company_id)
                            ->orderByDesc('is_default')
                            ->orderBy('id')
                            ->value('id');

                        if (! $warehouseId) {
                            continue;
                        }

                        DB::table('product_variant_warehouse_stocks')->updateOrInsert(
                            ['product_variant_id' => $variant->id, 'warehouse_id' => $warehouseId],
                            [
                                'company_id' => $variant->company_id,
                                'stock' => (int) $variant->stock,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ],
                        );
                    }
                }, 'id', 'id');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_variant_warehouse_stocks');
    }
};
