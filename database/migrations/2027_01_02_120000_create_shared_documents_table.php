<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documents shared by a link (owner 2027-01-02: "upload a PDF, and one link that
 * never changes"). The file stays on the private disk; only the link opens it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shared_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->string('token', 64)->unique();
            $table->string('file_path', 512);
            $table->string('original_name')->nullable();
            $table->boolean('is_active')->default(true);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('shared_documents');
    }
};
