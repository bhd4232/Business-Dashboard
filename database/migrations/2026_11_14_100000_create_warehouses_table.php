<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('warehouses')) {
            Schema::create('warehouses', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('company_id')->constrained()->cascadeOnDelete();
                $table->string('name');
                $table->string('code', 30);
                $table->text('address')->nullable();
                $table->string('contact_person')->nullable();
                $table->string('phone', 30)->nullable();
                $table->boolean('is_default')->default(false);
                $table->boolean('is_active')->default(true);
                $table->unsignedInteger('sort_order')->default(0);
                $table->timestamps();
                $table->softDeletes();

                $table->unique(['company_id', 'code'], 'warehouses_company_code_unique');
                $table->index(['company_id', 'is_active'], 'warehouses_company_active_index');
            });
        }

        // Every existing company starts with one physical warehouse. The stock
        // ledger is assigned to it in the next phase; nothing can be left
        // without a destination.
        if (Schema::hasTable('companies')) {
            DB::table('companies')
                ->select(['id'])
                ->orderBy('id')
                ->chunk(100, function ($companies): void {
                    foreach ($companies as $company) {
                        $exists = DB::table('warehouses')
                            ->where('company_id', $company->id)
                            ->where('code', 'MAIN')
                            ->exists();

                        if ($exists) {
                            continue;
                        }

                        DB::table('warehouses')->insert([
                            'company_id' => $company->id,
                            'name' => 'Main Warehouse',
                            'code' => 'MAIN',
                            'is_default' => true,
                            'is_active' => true,
                            'sort_order' => 0,
                            'created_at' => now(),
                            'updated_at' => now(),
                        ]);
                    }
                });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('warehouses');
    }
};
