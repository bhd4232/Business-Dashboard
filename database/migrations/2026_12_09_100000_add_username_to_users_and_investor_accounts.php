<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An optional username for the IMS app sign-in (owner request 2026-12-09:
 * one sign-in field takes an e-mail address, a phone number or a username).
 * Stored lower-case; unique in each table, and App\Support\AppUsername keeps
 * it unique across both so a name never points to two people.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username', 30)->nullable()->after('email');
            $table->unique('username', 'users_username_unique');
        });

        Schema::table('investor_portal_accounts', function (Blueprint $table): void {
            $table->string('username', 30)->nullable()->after('phone');
            $table->unique('username', 'ipa_username_unique');
        });
    }

    public function down(): void
    {
        Schema::table('investor_portal_accounts', function (Blueprint $table): void {
            $table->dropUnique('ipa_username_unique');
            $table->dropColumn('username');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique('users_username_unique');
            $table->dropColumn('username');
        });
    }
};
