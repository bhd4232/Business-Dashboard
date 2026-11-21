<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Which email mailboxes of a company a staff member may open (owner request 2026-11-19: a sales admin sees the sales
 * mailbox only). The scope is per person and per company: 'all' (the default, so nobody loses access when this runs) or
 * 'selected', which means only the mailboxes in email_mailbox_user. 'selected' with no row there means no mailbox at all,
 * so deleting a mailbox can never widen what somebody sees.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('company_user') && ! Schema::hasColumn('company_user', 'email_mailbox_scope')) {
            Schema::table('company_user', function (Blueprint $table): void {
                $table->string('email_mailbox_scope', 10)->default('all');
            });
        }

        if (! Schema::hasTable('email_mailbox_user')) {
            Schema::create('email_mailbox_user', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('user_id')->constrained()->cascadeOnDelete();
                $table->foreignId('mailbox_id')->constrained('email_mailboxes')->cascadeOnDelete();
                $table->timestamps();

                $table->unique(['user_id', 'mailbox_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('email_mailbox_user');

        if (Schema::hasTable('company_user') && Schema::hasColumn('company_user', 'email_mailbox_scope')) {
            Schema::table('company_user', function (Blueprint $table): void {
                $table->dropColumn('email_mailbox_scope');
            });
        }
    }
};
