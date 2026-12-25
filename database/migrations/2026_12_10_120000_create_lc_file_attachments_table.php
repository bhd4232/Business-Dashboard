<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Uploaded LC papers & scans (PDF, JPG, PNG) attached to an LC file from
 * the mobile app or Trade Portal. Files live in company-scoped private
 * storage via CompanyStorageService.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lc_file_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lc_file_id')->constrained('lc_files')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('label', 150)->nullable();
            $table->string('filename', 255);
            $table->string('mime', 100);
            $table->unsignedBigInteger('size')->default(0);
            $table->string('path', 500);
            $table->timestamps();

            $table->index(['company_id', 'lc_file_id'], 'lc_file_attachments_company_lc_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lc_file_attachments');
    }
};
