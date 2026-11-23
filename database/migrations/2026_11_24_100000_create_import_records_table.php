<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What an import from another system has already brought in (Noor Solar move, step 6): one row per imported record,
 * saying which row of the other system became which row here. A second run reads this table and skips what is
 * there, so running the import again never makes a copy and never overwrites what staff changed afterwards.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // Which import ("noor-solar"), which kind of row ("testimonial") and the id the other system gave it.
            $table->string('source', 40);
            $table->string('entity', 40);
            $table->string('source_id', 120);
            // The record it became here.
            $table->string('record_type', 120);
            $table->unsignedBigInteger('record_id');
            $table->timestamps();

            $table->unique(['company_id', 'source', 'entity', 'source_id'], 'import_records_source_unique');
            $table->index(['record_type', 'record_id'], 'import_records_record_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('import_records');
    }
};
