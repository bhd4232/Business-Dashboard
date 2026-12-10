<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner request (2026-11-25): the profit share report of a project. Every line is typed by hand
        // (projects do not depend on sales); profit, per-lac and each investor's share are worked out.
        Schema::create('project_profit_reports', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            $table->foreignId('project_id')->constrained('investment_projects')->cascadeOnDelete();
            $table->string('machine_name')->nullable();
            $table->json('purchase_items')->nullable();
            $table->decimal('selling_amount', 14, 2)->default(0);
            $table->json('local_items')->nullable();
            $table->timestamps();

            $table->unique('project_id', 'project_profit_reports_project_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('project_profit_reports');
    }
};
