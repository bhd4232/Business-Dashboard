<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Owner request (2026-11-28): the investor import also reads the bank account columns of the owner's
        // INV sheets (A/C Name, Bank, Branch, A/C Number, Routing). Confirming the draft makes an approved
        // payment account for the investor.
        Schema::table('investor_drafts', function (Blueprint $table): void {
            foreach ([
                'bank_account_name' => fn () => $table->string('bank_account_name')->nullable(),
                'bank_name' => fn () => $table->string('bank_name')->nullable(),
                'bank_branch' => fn () => $table->string('bank_branch')->nullable(),
                'bank_account_number' => fn () => $table->text('bank_account_number')->nullable(),
                'bank_routing_number' => fn () => $table->string('bank_routing_number', 20)->nullable(),
            ] as $column => $add) {
                if (! Schema::hasColumn('investor_drafts', $column)) {
                    $add();
                }
            }
        });
    }

    public function down(): void
    {
        Schema::table('investor_drafts', function (Blueprint $table): void {
            foreach (['bank_account_name', 'bank_name', 'bank_branch', 'bank_account_number', 'bank_routing_number'] as $column) {
                if (Schema::hasColumn('investor_drafts', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
