<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A profile picture for the IMS app (owner request 2026-12-09, C10). Only the
 * path of a private file is kept; the picture is shown to its owner through an
 * authenticated app route, never from a public address.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('avatar_path', 190)->nullable()->after('username');
        });

        Schema::table('investor_portal_accounts', function (Blueprint $table): void {
            $table->string('avatar_path', 190)->nullable()->after('username');
        });
    }

    public function down(): void
    {
        Schema::table('investor_portal_accounts', function (Blueprint $table): void {
            $table->dropColumn('avatar_path');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('avatar_path');
        });
    }
};
