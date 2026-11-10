<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('supplier_import_tokens')) {
            Schema::create('supplier_import_tokens', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('label')->nullable();
                $table->string('token_hash', 64)->nullable()->unique();
                $table->string('pairing_code_hash', 64)->nullable()->index();
                $table->timestamp('pairing_expires_at')->nullable();
                $table->timestamp('paired_at')->nullable();
                $table->timestamp('last_used_at')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'paired_at']);
            });
        }

        if (! Schema::hasTable('supplier_imports')) {
            Schema::create('supplier_imports', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('supplier_import_token_id')->nullable()->constrained('supplier_import_tokens')->nullOnDelete();
                $table->string('source', 20);
                $table->text('source_url');
                $table->string('title')->nullable();
                $table->json('payload');
                $table->string('status', 20)->default('pending');
                $table->foreignId('purchase_id')->nullable()->constrained()->nullOnDelete();
                $table->timestamps();

                $table->index(['company_id', 'status', 'created_at'], 'supplier_imports_company_status_index');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('supplier_imports');
        Schema::dropIfExists('supplier_import_tokens');
    }
};
