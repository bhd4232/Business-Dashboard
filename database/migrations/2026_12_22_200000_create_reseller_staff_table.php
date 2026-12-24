<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('reseller_staff')) {
            return;
        }

        Schema::create('reseller_staff', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('company_id')->constrained()->cascadeOnDelete();
            // The approved reseller who owns this staff login.
            $table->foreignId('reseller_customer_id')->constrained('customers')->cascadeOnDelete();
            // The staff member's own login record (a customers row with a
            // hashed password, never an approved reseller themselves).
            $table->foreignId('customer_id')->unique()->constrained('customers')->cascadeOnDelete();
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->index(['reseller_customer_id', 'is_active'], 'reseller_staff_owner_active_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reseller_staff');
    }
};
