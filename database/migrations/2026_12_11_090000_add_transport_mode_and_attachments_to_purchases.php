<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Import journey (owner decisions 2026-12-10):
 * - purchases.transport_mode: "sea" (the original eight steps, default for every existing purchase) or "air"
 *   (China airport → Dhaka airport → customs cleared);
 * - purchase_attachments: the journey's papers (bank LC copy, TT / swift copy, the factory's documents),
 *   uploaded from the app or saved from an e-mail. Files live in company-scoped private storage.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchases', function (Blueprint $table): void {
            $table->string('transport_mode', 10)->default('sea')->after('status');
        });

        Schema::create('purchase_attachments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('purchase_id')->constrained('purchases')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 30);
            $table->string('label', 150)->nullable();
            $table->string('filename', 255);
            $table->string('mime', 100);
            $table->unsignedBigInteger('size')->default(0);
            $table->string('path', 500);
            $table->foreignId('email_attachment_id')->nullable()->constrained('email_attachments')->nullOnDelete();
            $table->timestamps();

            $table->index(['company_id', 'purchase_id', 'kind'], 'purchase_attachments_company_purchase_kind_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_attachments');

        Schema::table('purchases', function (Blueprint $table): void {
            $table->dropColumn('transport_mode');
        });
    }
};
