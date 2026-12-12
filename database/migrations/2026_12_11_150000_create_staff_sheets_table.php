<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Staff sheets (Noor Solar move, step 1b part 2; the website's StaffSheet): a small spreadsheet staff keep together, such
 * as a price list. `data` is the grid as JSON in the website's own shape (`{columns: [{title, ...}], data: [[...], ...],
 * style?, mergeCells?}`, at most 2 MB), so the website's sheets can be imported as they are. A team sheet is open to
 * every staff member who uses sheets; a private one only to its owner. Saving checks `updated_at` against the version the
 * person opened, so nobody overwrites another person's work without knowing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('staff_sheets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->string('title', 120);
            $table->longText('data');
            $table->unsignedInteger('row_count')->default(0);
            $table->unsignedInteger('col_count')->default(0);
            $table->string('visibility', 10)->default('team');
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'visibility', 'updated_at'], 'staff_sheets_company_visibility_idx');
            $table->index(['company_id', 'owner_id'], 'staff_sheets_company_owner_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('staff_sheets');
    }
};
