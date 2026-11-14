<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_import_media', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('supplier_import_token_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('supplier_import_id')->nullable()->constrained()->nullOnDelete();
            $table->string('kind', 10);
            $table->string('path');
            $table->string('original_url', 2048)->nullable();
            $table->string('original_name')->nullable();
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('size')->default(0);
            $table->unsignedInteger('sort_order')->default(0);
            $table->timestamps();

            $table->index(['company_id', 'supplier_import_id'], 'supplier_import_media_company_import_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_import_media');
    }
};
