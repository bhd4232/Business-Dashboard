<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table): void {
                if (! Schema::hasColumn('products', 'supplier_url')) {
                    $table->string('supplier_url', 2048)->nullable()->after('brand');
                }

                if (! Schema::hasColumn('products', 'awaiting_purchase_id')) {
                    $table->foreignId('awaiting_purchase_id')
                        ->nullable()
                        ->after('supplier_url')
                        ->constrained('purchases')
                        ->nullOnDelete();
                }
            });
        }

        if (! Schema::hasTable('product_videos')) {
            Schema::create('product_videos', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('product_id')->constrained()->cascadeOnDelete();
                $table->string('path');
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();

                $table->index(['company_id', 'product_id', 'sort_order'], 'product_videos_company_sort_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('product_videos');

        if (Schema::hasTable('products')) {
            Schema::table('products', function (Blueprint $table): void {
                if (Schema::hasColumn('products', 'awaiting_purchase_id')) {
                    $table->dropConstrainedForeignId('awaiting_purchase_id');
                }

                if (Schema::hasColumn('products', 'supplier_url')) {
                    $table->dropColumn('supplier_url');
                }
            });
        }
    }
};
