<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Google Sheet sync for investors (owner request 2026-12-30): the company's
 * investor sheet is read on a schedule and its rows become (or correct)
 * investors and group deposits in the ERP.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('investor_sheet_syncs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->boolean('enabled')->default(false);
            $table->string('spreadsheet_id')->nullable();
            // [{tab: string, group_id: ?int}] — empty: every tab, group from the row's Group column.
            $table->json('tabs')->nullable();
            // The Google service account key (JSON), encrypted at rest.
            $table->text('service_account_json')->nullable();
            $table->string('payment_method')->nullable();
            // Whose name the sync's work (deposits, approved bank accounts) is recorded under.
            $table->foreignId('run_as_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_synced_at')->nullable();
            $table->string('last_status')->nullable();
            $table->json('last_summary')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamps();

            $table->unique('company_id', 'investor_sheet_syncs_company_unique');
        });

        Schema::create('investor_sheet_rows', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sheet_sync_id')->constrained('investor_sheet_syncs')->cascadeOnDelete();
            $table->string('tab');
            // Who the row is about (NID hash, else phone) plus its group, so a moved row is the same row.
            $table->string('row_key', 128);
            $table->unsignedInteger('row_number')->nullable();
            $table->string('row_hash', 64);
            $table->foreignId('investor_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 20);
            $table->json('messages')->nullable();
            $table->timestamp('seen_at')->nullable();
            $table->timestamps();

            $table->unique(['sheet_sync_id', 'tab', 'row_key'], 'investor_sheet_rows_sync_tab_key_unique');
            $table->index(['sheet_sync_id', 'status'], 'investor_sheet_rows_sync_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('investor_sheet_rows');
        Schema::dropIfExists('investor_sheet_syncs');
    }
};
