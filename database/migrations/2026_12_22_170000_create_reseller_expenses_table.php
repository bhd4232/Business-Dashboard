<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reseller_expenses')) {
            return;
        }

        Schema::create('reseller_expenses', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // The reseller (a customers row) who owns this expense.
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->string('title');
            $table->decimal('amount', 14, 2);
            $table->date('expense_date');
            $table->string('note')->nullable();
            $table->timestamps();

            $table->index(['customer_id', 'expense_date'], 'reseller_expenses_customer_date_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_expenses');
    }
};
